<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\WebsiteRepositoryRequest;
use App\Models\ActivityLog;
use App\Models\Website;
use App\Models\WebsiteRepository;
use App\Support\CatalogJsonMapping;
use App\Support\GitHubContentClient;
use App\Support\GitHubRepositoryReader;
use App\Support\RepositoryPublication;
use DomainException;
use Illuminate\Http\Request;
use JsonException;
use stdClass;

class RepositoryController extends Controller
{
    public function show(Website $website)
    {
        return response()->json(['data' => $website->repository]);
    }

    public function update(WebsiteRepositoryRequest $request, Website $website)
    {
        $repository = WebsiteRepository::saveForWebsite($website, $request->validated());
        $this->recordActivity($request, 'update_repository', $website, 'Memperbarui konfigurasi repository GitHub.');

        return response()->json(['data' => $repository]);
    }

    public function check(Website $website, GitHubRepositoryReader $reader)
    {
        $repository = $website->repository;
        abort_unless($repository, 422, 'Repository GitHub belum dikonfigurasi.');

        return response()->json(['data' => $reader->check($repository)]);
    }

    public function readJson(Request $request, Website $website, GitHubContentClient $github, CatalogJsonMapping $mapper)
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
        $structure = $this->detectStructure($data);
        $mappedRecords = null;
        $mappingError = null;
        if ($mapping = $repository->catalog_mapping) {
            $fields = array_filter($mapping['fields'], fn (string $path) => $canViewPrices || ! $this->isPricePath($path));
            try {
                if ($canViewPrices || ! $this->isPricePath($mapping['collection'] ?? '')) {
                    $mappedRecords = $mapper->project(json_decode($file['content']), $mapping, $fields);
                }
            } catch (DomainException $error) {
                $mappingError = $error->getMessage();
            }
        }

        return response()->json([
            'data' => [
                'path' => $path,
                'sha' => $file['sha'],
                'structure' => $structure,
                'mapping_required' => $structure === 'unknown' && $mappedRecords === null,
                'mapped_records' => $mappedRecords,
                'mapping_error' => $mappingError,
                'content' => $visibleData,
                'raw_json' => $canViewPrices ? $file['content'] : null,
            ],
        ]);
    }

    public function publishJson(Request $request, Website $website, GitHubContentClient $github, RepositoryPublication $publication)
    {
        $this->authorizePermission($request, $website, 'publish_catalog');
        $validated = $request->validate([
            'path' => ['required', 'string', 'max:500'],
            'sha' => ['nullable', 'string', 'max:64'],
            'content' => ['required'],
        ] + RepositoryPublication::rules());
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

        $current = $this->readMatchingFile($github, $repository, $path, $validated['sha'] ?? null, $validated['preview'] ?? false);

        return $this->commitJson($request, $website, $publication, $repository, $path, $content, $current['sha'] ?? null, $validated);
    }

    public function updateMappedRecord(
        Request $request,
        Website $website,
        int $index,
        GitHubContentClient $github,
        CatalogJsonMapping $mapper,
        RepositoryPublication $publication
    ) {
        $this->authorizePermission($request, $website, 'read_json');
        $this->authorizePermission($request, $website, 'publish_catalog');
        $repository = $website->repository;
        abort_unless($repository?->catalog_mapping, 422, 'Simpan pemetaan JSON sebelum mengedit produk.');

        $mapping = $repository->catalog_mapping;
        $fields = $mapping['fields'];
        $rules = [
            'path' => ['required', 'string', 'max:500'],
            'sha' => ['required', 'string', 'max:64'],
            'fields' => ['required', 'array:'.implode(',', array_keys($fields)), 'min:1'],
        ];
        foreach (array_keys($fields) as $field) {
            $rules['fields.'.$field] = in_array($field, ['public_price', 'public_price_max'], true)
                ? ['nullable', 'numeric', 'min:0', 'max:9999999999999.99']
                : ['nullable', 'string', 'max:10000'];
        }
        $validated = $request->validate($rules + RepositoryPublication::rules());
        $path = $this->catalogPath($repository, $validated['path']);
        $user = $request->user();
        abort_if($this->isPricePath($mapping['collection'] ?? '') && ! $user->hasWebsitePermission($website, 'view_internal_price'), 403);
        foreach ($validated['fields'] as $key => $value) {
            $sensitive = $this->isPricePath($fields[$key]);
            if ($sensitive) {
                $this->authorizePermission($request, $website, 'view_internal_price');
            }
            if ($sensitive || in_array($key, ['public_price', 'public_price_max'], true)) {
                $this->authorizePermission($request, $website, 'update_price');
            }
        }

        $file = $this->readMatchingFile($github, $repository, $path, $validated['sha']);
        try {
            $document = json_decode($file['content'], false, 512, JSON_THROW_ON_ERROR);
            $bigIntegersAsStrings = json_decode($file['content'], false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            abort_if(json_encode($document) !== json_encode($bigIntegersAsStrings),
                422, 'File memuat bilangan bulat yang terlalu besar untuk diedit sambil mempertahankan presisi.');
            $records = $mapper->records($document, $mapping);
            abort_unless(($records[$index] ?? null) instanceof stdClass, 404, 'Produk JSON tidak ditemukan.');
            foreach ($validated['fields'] as $key => $value) {
                if ($value !== null && in_array($key, ['public_price', 'public_price_max'], true)) {
                    $value = (float) $value;
                }
                $mapper->set($records[$index], $fields[$key], $value);
            }
            $content = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)."\n";
        } catch (JsonException) {
            abort(422, 'File repository bukan JSON yang valid.');
        } catch (DomainException $error) {
            abort(422, $error->getMessage());
        }

        return $this->commitJson($request, $website, $publication, $repository, $path, $content, $file['sha'], $validated);
    }

    private function readMatchingFile(GitHubContentClient $github, WebsiteRepository $repository, string $path, ?string $sha, bool $preview = false): ?array
    {
        try {
            $current = $github->readFile($repository, $path);
        } catch (DomainException $error) {
            abort(502, $error->getMessage());
        }
        if (! $preview && ($current['sha'] ?? null) !== $sha) {
            abort(409, 'Konflik SHA: muat ulang file sebelum memublikasikan.');
        }

        return $current;
    }

    private function commitJson(Request $request, Website $website, RepositoryPublication $publication, WebsiteRepository $repository, string $path, string $content, ?string $sha, array $options)
    {
        $result = $publication->run($request, $website, $repository, [
            'path' => $path, 'content' => $content, 'sha' => $sha,
            'message' => 'Update catalog JSON from SAKA Hub', 'kind' => 'catalog',
        ], $options);
        if ($result['publication_status'] === 'preview') {
            return response()->json(['data' => $result]);
        }

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'website_id' => $website->id,
            'action' => 'publish_json',
            'subject_type' => Website::class,
            'subject_id' => $website->id,
            'description' => "Publikasi JSON katalog {$path}: {$result['publication_status']}.",
            'ip_address' => $request->ip(),
        ]);

        $status = $result['publication_status'] === 'pull_request_failed' ? 502 : 202;

        return response()->json(['data' => $result], $status);
    }

    private function catalogPath(WebsiteRepository $repository, string $path): string
    {
        abort_if(
            str_contains($path, '\\') || str_contains($path, '..') || str_starts_with($path, '/')
                || ! preg_match('/^[a-z0-9_.-]+(?:\/[a-z0-9_.-]+)*\.json$/iD', $path),
            422,
            'Path harus berupa file JSON tanpa traversal.'
        );

        $directory = $repository->product_directory;
        $prefix = $directory === '.' ? '' : $directory.'/';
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

    private function isPricePath(string $path): bool
    {
        return array_intersect(explode('.', strtolower($path)), $this->priceFields()) !== [];
    }

    private function authorizePermission(Request $request, Website $website, string $permission): void
    {
        abort_unless($request->user()->hasWebsitePermission($website, $permission), 403);
    }

    private function recordActivity(Request $request, string $action, Website $website, string $description): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id,
            'website_id' => $website->id,
            'action' => $action,
            'subject_type' => Website::class,
            'subject_id' => $website->id,
            'description' => $description,
            'ip_address' => $request->ip(),
        ]);
    }
}
