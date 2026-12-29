<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\PublicationCheck;
use App\Models\ActivityLog;
use App\Support\SitePublication;
use App\Models\Article;
use App\Models\Website;
use App\Models\WebsiteRepository;
use App\Support\GitHubContentClient;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ArticleController extends Controller
{
    public function index(Request $request, Website $website)
    {
        $this->authorizePermission($request, $website, 'read_article');
        $articles = $website->articles()
            ->when($request->filled('search'), fn ($query) => $query->where('title', 'like', '%'.$request->input('search').'%'))
            ->when($request->filled('category'), fn ($query) => $query->where('category', $request->input('category')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->latest()
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return response()->json([
            'website' => $website->only('id', 'name', 'slug', 'domain'),
            'data' => $articles->getCollection()->map(fn (Article $article) => $this->articleData($article)),
            'meta' => [
                'current_page' => $articles->currentPage(),
                'last_page' => $articles->lastPage(),
                'per_page' => $articles->perPage(),
                'total' => $articles->total(),
            ],
        ]);
    }

    public function store(Request $request, Website $website)
    {
        $this->authorizePermission($request, $website, 'create_article');
        $this->authorizeImageUpload($request, $website);
        $validated = $this->validateArticle($request, $website);
        $data = $this->articleAttributes($validated);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?? $data['title']);
        $data['published_at'] = $data['status'] === 'published' ? ($data['published_at'] ?? now()) : null;

        $publication = app(SitePublication::class)->save($request, $website, $data, new Article);
        DB::transaction(function () use ($request, $website, &$article, $data) {
            $data['cover_image'] = $this->storeCover($request);
            $article = Article::create($data);
            $website->articles()->attach($article);
            $this->recordActivity('create', $article, "Menambahkan artikel {$article->title} pada {$website->name}.");
        });

        PublicationCheck::track($article, $publication['commit_sha'] ?? null);

        return response()->json(['publication' => $publication, 'data' => $this->articleData($article)], 201);
    }

    public function show(Website $website, Article $article)
    {
        $this->authorizePermission(request(), $website, 'read_article');

        return response()->json(['data' => $this->articleData($this->findArticle($website, $article))]);
    }

    public function update(Request $request, Website $website, Article $article)
    {
        $this->authorizePermission($request, $website, 'update_article');
        $this->authorizeImageUpload($request, $website);
        $article = $this->findArticle($website, $article);
        $validated = $this->validateArticle($request, $website, $article);
        $data = $this->articleAttributes($validated);

        if (! $request->user()->hasWebsitePermission($website, 'publish_article')) {
            $data['status'] = 'draft';
            $data['published_at'] = null;
        }

        if (array_key_exists('status', $data)) {
            $data['published_at'] = $data['status'] === 'published'
                ? ($data['published_at'] ?? $article->published_at ?? now())
                : null;
        }

        if (array_key_exists('slug', $data) || array_key_exists('title', $data)) {
            $data['slug'] = $this->uniqueSlug($data['slug'] ?? ($article->source_url ? $article->slug : ($data['title'] ?? $article->slug)), $article->id);
        }

        $publication = app(SitePublication::class)->save($request, $website, $data, $article);
        DB::transaction(function () use ($request, $website, $article, $data) {
            if ($request->hasFile('cover_image')) {
                $oldPath = $article->cover_image;
                $data['cover_image'] = $this->storeCover($request);
                $article->update($data);
                if ($oldPath) {
                    Storage::disk('public')->delete($oldPath);
                }
            } else {
                $article->update($data);
            }

            $this->recordActivity('update', $article, "Memperbarui artikel {$article->title} pada {$website->name}.");
        });

        PublicationCheck::track($article, $publication['commit_sha'] ?? null);

        return response()->json(['publication' => $publication, 'data' => $this->articleData($article->fresh())]);
    }

    public function destroy(Website $website, Article $article)
    {
        $this->authorizePermission(request(), $website, 'delete_article');
        $article = $this->findArticle($website, $article);

        $publication = app(SitePublication::class)->remove(request(), $website, $article);
        DB::transaction(function () use ($article, $website) {
            $this->recordActivity('delete', $article, "Menghapus artikel {$article->title} dari {$website->name}.");
            $article->websites()->detach($website);
            if ($article->websites()->exists()) {
                return;
            }

            $cover = $article->cover_image;
            $article->delete();
            if ($cover) {
                Storage::disk('public')->delete($cover);
            }
        });

        PublicationCheck::track($article, $publication['commit_sha'] ?? null, true);

        return response()->json(['message' => 'Konten dihapus dari SAKA.', 'publication' => $publication]);
    }

    public function importMarkdown(Request $request, Website $website)
    {
        $this->authorizePermission($request, $website, 'import_markdown');
        $validated = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', 'file', 'mimes:md,markdown,txt', 'max:5120'],
        ]);

        $items = [];
        $slugs = [];
        foreach ($validated['files'] as $file) {
            [$attributes, $slug] = $this->parseMarkdown($file->get());
            if (Article::where('slug', $slug)->exists() || in_array($slug, $slugs, true)) {
                abort(422, "Slug artikel '{$slug}' sudah digunakan.");
            }

            $slugs[] = $slug;
            $items[] = [$attributes, $slug];
        }

        $articles = DB::transaction(function () use ($items, $website) {
            $created = [];
            foreach ($items as [$attributes, $slug]) {
                $article = Article::create($attributes + [
                    'slug' => $slug,
                    'status' => 'draft',
                ]);
                $website->articles()->attach($article);
                $this->recordActivity('import', $article, "Mengimpor artikel Markdown {$article->title} pada {$website->name}.");
                $created[] = $article;
            }

            return $created;
        });

        return response()->json([
            'data' => collect($articles)->map(fn (Article $article) => $this->articleData($article)),
        ], 201);
    }

    public function publish(Request $request, Website $website, Article $article, GitHubContentClient $github)
    {
        $this->authorizePermission($request, $website, 'publish_article');
        $validated = $request->validate(['sha' => ['nullable', 'string', 'max:64']]);
        $article = $this->findArticle($website, $article);
        $repository = $website->repository;
        abort_unless($repository, 422, 'Repository GitHub belum dikonfigurasi.');

        if (SitePublication::supports($website)) {
            $changes = ['status' => 'published', 'published_at' => $article->published_at ?? now()];
            $result = app(SitePublication::class)->save($request, $website, $changes, $article);
            $article->update($changes);
            PublicationCheck::track($article, $result['commit_sha'] ?? null);
            $this->recordActivity('publish', $article, "Mengirim artikel {$article->slug} ke website.");
            return response()->json(['data' => ['article' => $this->articleData($article->fresh())] + $result], 202);
        }

        $path = $this->articlePath($repository, $article);
        $content = $this->toMarkdown($article);
        try {
            $current = $github->readFile($repository, $path);
            if (($current && (! isset($validated['sha']) || ! hash_equals($current['sha'], $validated['sha'])))
                || (! $current && ! empty($validated['sha']))) {
                abort(409, 'Konflik SHA: muat ulang artikel sebelum memublikasikan.');
            }

            $result = $github->writeFile(
                $repository,
                $path,
                $content,
                $current['sha'] ?? null,
                "Publish article {$article->slug} from SAKA Hub"
            );
        } catch (DomainException $error) {
            $status = str_starts_with($error->getMessage(), 'Konflik SHA') ? 409 : 502;
            abort($status, $error->getMessage());
        }

        $article->update([
            'status' => 'published',
            'published_at' => $article->published_at ?? now(),
        ]);
        $this->recordActivity(
            'publish',
            $article,
            "Commit artikel {$article->slug}: {$result['commit_sha']}; deployment belum diverifikasi."
        );

        return response()->json([
            'data' => [
                'article' => $this->articleData($article->fresh()),
                'path' => $path,
                'sha' => $result['file_sha'],
                'commit_sha' => $result['commit_sha'],
                'publication_status' => 'commit_succeeded',
                'live_status' => 'unverified',
            ],
        ], 202);
    }

    private function validateArticle(Request $request, Website $website, ?Article $article = null): array
    {
        $canPublish = $request->user()->hasWebsitePermission($website, 'publish_article');

        return $request->validate([
            'title' => [$article ? 'sometimes' : 'required', 'string', 'max:180'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:180', Rule::unique('articles', 'slug')->ignore($article)],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'excerpt' => ['sometimes', 'nullable', 'string', 'max:600'],
            'content' => [$article ? 'sometimes' : 'required', 'string'],
            'cover_image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:180'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:300'],
            'status' => [$article ? 'sometimes' : 'required', Rule::in($canPublish ? ['draft', 'published'] : ['draft'])],
            'published_at' => ['sometimes', 'nullable', 'date'],
        ]);
    }

    private function articleAttributes(array $validated): array
    {
        return collect($validated)->except('cover_image')->all();
    }

    private function findArticle(Website $website, Article $article): Article
    {
        return $website->articles()->whereKey($article->getKey())->firstOrFail();
    }

    private function parseMarkdown(string $markdown): array
    {
        $metadata = [];
        $content = $markdown;

        if (preg_match('/\A---\s*\R(.*?)\R---\s*\R(.*)\z/s', $markdown, $matches)) {
            foreach (preg_split('/\R/', $matches[1]) as $line) {
                if (preg_match('/^([a-z_]+):\s*(.*?)\s*$/i', $line, $field)) {
                    $metadata[strtolower($field[1])] = trim($field[2], " \t\n\r\0\x0B\"'");
                }
            }
            $content = $matches[2];
        }

        $title = $metadata['title'] ?? null;
        if (! $title) {
            $title = trim((string) preg_replace('/\A#\s+/', '', strtok($content, "\r\n")));
        }
        abort_if($title === '', 422, 'Judul artikel tidak ditemukan pada Markdown.');

        $slug = Str::slug($metadata['slug'] ?? $title) ?: 'artikel';

        return [[
            'title' => $title,
            'category' => $metadata['category'] ?? null,
            'excerpt' => $metadata['excerpt'] ?? null,
            'content' => trim($content),
            'meta_title' => $metadata['meta_title'] ?? null,
            'meta_description' => $metadata['meta_description'] ?? null,
        ], $slug];
    }

    private function uniqueSlug(string $value, ?int $ignore = null): string
    {
        $root = Str::slug($value) ?: 'artikel';
        $slug = $root;
        $number = 2;

        while (Article::where('slug', $slug)->when($ignore, fn ($query) => $query->where('id', '!=', $ignore))->exists()) {
            $slug = "{$root}-{$number}";
            $number++;
        }

        return $slug;
    }

    private function storeCover(Request $request): ?string
    {
        return $request->hasFile('cover_image')
            ? $request->file('cover_image')->store('articles', 'public')
            : null;
    }

    private function articleData(Article $article): array
    {
        return [
            'id' => $article->id,
            'title' => $article->title,
            'slug' => $article->slug,
            'category' => $article->category,
            'excerpt' => $article->excerpt,
            'content' => $article->content,
            'cover_image_url' => $article->cover_image ? Storage::disk('public')->url($article->cover_image) : null,
            'meta_title' => $article->meta_title,
            'meta_description' => $article->meta_description,
            'status' => $article->status,
            'published_at' => $article->published_at?->toIso8601String(),
            'created_at' => $article->created_at?->toIso8601String(),
            'updated_at' => $article->updated_at?->toIso8601String(),
        ];
    }

    private function recordActivity(string $action, Article $article, string $description): void
    {
        ActivityLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $article::class,
            'subject_id' => $article->getKey(),
            'description' => $description,
            'ip_address' => request()->ip(),
        ]);
    }

    private function authorizePermission(Request $request, Website $website, string $permission): void
    {
        abort_unless($request->user()->hasWebsitePermission($website, $permission), 403);
    }

    private function authorizeImageUpload(Request $request, Website $website): void
    {
        if ($request->hasFile('cover_image')) {
            $this->authorizePermission($request, $website, 'upload_article_image');
        }
    }

    private function articlePath(WebsiteRepository $repository, Article $article): string
    {
        $directory = trim($repository->article_directory, './');
        $path = ($directory === '' ? '' : $directory.'/').$article->slug.'.md';
        abort_if(str_contains($path, '..') || str_contains($path, '\\'), 422, 'Path artikel tidak valid.');

        return $path;
    }

    private function toMarkdown(Article $article): string
    {
        $frontmatter = [
            'title' => $article->title,
            'slug' => $article->slug,
            'category' => $article->category,
            'excerpt' => $article->excerpt,
            'meta_title' => $article->meta_title,
            'meta_description' => $article->meta_description,
        ];
        $yaml = collect($frontmatter)
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->map(fn ($value, $key) => $key.": '".str_replace("'", "''", (string) $value)."'")
            ->implode("\n");

        return "---\n".$yaml."\n---\n\n".$article->content."\n";
    }
}
