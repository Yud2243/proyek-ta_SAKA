<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Website;
use App\Models\WebsiteRepository;
use App\Support\GitHubContentClient;
use DomainException;
use Illuminate\Http\Request;
use JsonException;

class RepositoryController extends Controller
{
    public function show(Website $website)
    {
        return response()->json(['data' => $website->repository]);
    }

    public function update(Request $request, Website $website)
    {
        $validated = $request->validate([
            'owner' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9-]*$/iD'],
            'repository' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_-][a-z0-9_.-]*$/iD'],
            'branch' => ['required', 'string', 'max:191', 'regex:/^(?!.*\.\.)[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*$/iD'],
            'product_directory' => ['required', 'string', 'max:255', 'regex:/^(?:\.|[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*)$/iD'],
            'article_directory' => ['required', 'string', 'max:255', 'regex:/^(?:\.|[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*)$/iD'],
        ]);

        $repository = $website->repository()->updateOrCreate([], $validated);
        $this->recordActivity($request, 'update_repository', $website, 'Memperbarui konfigurasi repository GitHub.');

        return response()->json(['data' => $repository]);
    }

    public function readJson(Request $request, Website $website, GitHubContentClient $github)
    {
        $this->authorizePermission($request, $website, 'read_json');
        $validated = $request->validate([
            'path' => ['required', 'string', 'max:500'],
        ]);
        $repository = $website->repository;
        abort_unless($repository, 422, 'Repository GitHub belum dikonfigurasi.');
        $path = $this->catalogPath($repository, $validated['path']);

        try {
            $file = $github->readFile($repository, $path);
        } catch (DomainException $error) {
            abort(502, $error->getMessage());
        }

        abort_if($file === null, 404, 'File JSON tidak ditemukan pada branch yang dipilih.');

        try {
            $data = json_decode($file['content'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(422, 'File repository bukan JSON yang valid.');
        }

        $canViewPrices = $request->user()->hasWebsitePermission($website, 'view_internal_price');
        $visibleData = $canViewPrices ? $data : $this->removePriceFields($data);

        return response()->json([
            'data' => [
                'path' => $path,
                'sha' => $file['sha'],
                'structure' => $this->detectStructure($data),
                'mapping_required' => $this->detectStructure($data) === 'unknown',
                'content' => $visibleData,
                'raw_json' => $canViewPrices ? $file['content'] : null,
            ],
        ]);
    }

    public function publishJson(Request $request, Website $website, GitHubContentClient $github)
    {
        $this->authorizePermission($request, $website, 'publish_catalog');
        $validated = $request->validate([
            'path' => ['required', 'string', 'max:500'],
            'sha' => ['nullable', 'string', 'max:64'],
            'content' => ['required'],
        ]);
        $repository = $website->repository;
        abort_unless($repository, 422, 'Repository GitHub belum dikonfigurasi.');
        $path = $this->catalogPath($repository, $validated['path']);

        try {
            $content = is_string($validated['content'])
                ? $validated['content']
                : json_encode($validated['content'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(422, 'Konten yang dikirim bukan JSON yang valid.');
        }

        if (! $request->user()->hasWebsitePermission($website, 'view_internal_price')
            && $this->containsInternalPriceFields($decoded)) {
            abort(403, 'Payload tidak boleh memuat field harga internal.');
        }

        try {
            $current = $github->readFile($repository, $path);
            if (($current && (! isset($validated['sha']) || ! hash_equals($current['sha'], $validated['sha'])))
                || (! $current && ! empty($validated['sha']))) {
                abort(409, 'Konflik SHA: muat ulang file sebelum memublikasikan.');
            }

            $result = $github->writeFile(
                $repository,
                $path,
                $content,
                $current['sha'] ?? null,
                'Update catalog JSON from SAKA Hub'
            );
        } catch (DomainException $error) {
            $status = str_starts_with($error->getMessage(), 'Konflik SHA') ? 409 : 502;
            abort($status, $error->getMessage());
        }

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => 'publish_json',
            'subject_type' => Website::class,
            'subject_id' => $website->id,
            'description' => "Commit JSON katalog {$path}: {$result['commit_sha']}.",
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'data' => [
                'path' => $path,
                'sha' => $result['file_sha'],
                'commit_sha' => $result['commit_sha'],
                'publication_status' => 'commit_succeeded',
                'live_status' => 'unverified',
            ],
        ], 202);
    }

    private function catalogPath(WebsiteRepository $repository, string $path): string
    {
        abort_if(
            str_contains($path, '\\') || str_contains($path, '..') || str_starts_with($path, '/')
                || ! preg_match('/^[a-z0-9_.-]+(?:\/[a-z0-9_.-]+)*\.json$/iD', $path),
            422,
            'Path harus berupa file JSON tanpa traversal.'
        );

        $directory = trim($repository->product_directory, './');
        $prefix = $directory === '' ? '' : $directory.'/';
        abort_unless(str_starts_with($path, $prefix), 403, 'File berada di luar folder katalog yang diizinkan.');

        return $path;
    }

    private function detectStructure(mixed $data): string
    {
        if (is_array($data) && array_is_list($data)) {
            return 'array';
        }
        if (is_array($data) && isset($data['products']) && is_array($data['products'])) {
            return 'products';
        }
        if (is_array($data) && isset($data['items']) && is_array($data['items'])) {
            return 'items';
        }

        return 'unknown';
    }

    private function removePriceFields(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $sensitive = $this->priceFields();
        foreach ($value as $key => $item) {
            if (is_string($key) && in_array(strtolower($key), $sensitive, true)) {
                unset($value[$key]);
            } else {
                $value[$key] = $this->removePriceFields($item);
            }
        }

        return $value;
    }

    private function containsInternalPriceFields(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $key => $item) {
            if (is_string($key) && in_array(strtolower($key), $this->priceFields(), true)) {
                return true;
            }
            if ($this->containsInternalPriceFields($item)) {
                return true;
            }
        }

        return false;
    }

    private function priceFields(): array
    {
        return ['price', 'price_max', 'internal_price', 'price_internal', 'cost_price', 'purchase_price'];
    }

    private function authorizePermission(Request $request, Website $website, string $permission): void
    {
        abort_unless($request->user()->hasWebsitePermission($website, $permission), 403);
    }

    private function recordActivity(Request $request, string $action, Website $website, string $description): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => Website::class,
            'subject_id' => $website->id,
            'description' => $description,
            'ip_address' => $request->ip(),
        ]);
    }
}
