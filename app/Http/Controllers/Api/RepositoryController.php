<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Website;
use App\Models\WebsiteRepository;
use App\Support\GitHubContentClient;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
            'image_directory' => ['sometimes', 'string', 'max:255', 'regex:/^(?:\.|[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*)$/iD'],
            'field_mapping' => ['sometimes', 'nullable', 'array'],
            'field_mapping.*' => ['string', 'max:255', 'regex:/^[a-z0-9_-]+(?:\.[a-z0-9_-]+)*$/iD'],
        ]);
        if (isset($validated['field_mapping'])) {
            abort_if(
                array_diff(array_keys($validated['field_mapping']), WebsiteRepository::MAPPABLE_FIELDS) !== [],
                422,
                'Field mapping berisi field produk yang tidak didukung.'
            );
        }

        $repository = $website->repository()->updateOrCreate([], $validated);
        $this->recordActivity($request, 'update_repository', $website, 'Memperbarui konfigurasi repository GitHub.');

        return response()->json(['data' => $repository]);
    }

    public function uploadImage(Request $request, Website $website, GitHubContentClient $github)
    {
        $validated = $request->validate([
            'purpose' => ['required', 'string', 'in:products,articles'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $permission = $validated['purpose'] === 'products' ? 'upload_product_image' : 'upload_article_image';
        $this->authorizePermission($request, $website, $permission);

        $repository = $website->repository;
        abort_unless($repository, 422, 'Repository GitHub belum dikonfigurasi.');

        $directory = trim($repository->image_directory, './');
        $path = implode('/', array_filter([
            $directory,
            $validated['purpose'],
            Str::uuid().'.'.$request->file('image')->guessExtension(),
        ]));

        try {
            $result = $github->writeFile(
                $repository,
                $path,
                $request->file('image')->getContent(),
                null,
                "Upload {$validated['purpose']} image from SAKA Hub"
            );
        } catch (DomainException $error) {
            abort(502, $error->getMessage());
        }

        $this->recordActivity(
            $request,
            'upload_repository_image',
            $website,
            "Commit gambar {$path}: {$result['commit_sha']}."
        );

        return response()->json([
            'data' => [
                'path' => $path,
                'sha' => $result['file_sha'],
                'commit_sha' => $result['commit_sha'],
                'url' => $result['download_url'],
                'publication_status' => 'commit_succeeded',
                'live_status' => 'unverified',
            ],
        ], 202);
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

        $mapping = $repository->field_mapping ?? [];
        $canViewPrices = $request->user()->hasWebsitePermission($website, 'view_internal_price');
        $visibleData = $canViewPrices
            ? $data
            : $this->removeMappedPriceFields($this->removePriceFields($data), $mapping);

        $structure = $this->detectStructure($data, $mapping);
        $records = $this->extractProductRecords($data, $mapping);
        $mappedProducts = array_map(fn (array $record) => $this->mapProduct($record, $mapping), $records);
        $emptyCollection = ($structure === 'array' && $data === [])
            || (in_array($structure, ['products', 'items'], true) && ($data[$structure] ?? null) === []);
        $mappingRequired = $structure === 'unknown'
            || ($records === [] && ! $emptyCollection)
            || ($records !== [] && ! collect($mappedProducts)->contains(fn (array $product) => ! empty($product['name'])));

        if (! $canViewPrices) {
            $mappedProducts = array_map(function (array $product) {
                unset($product['price'], $product['price_max']);

                return $product;
            }, $mappedProducts);
        }

        return response()->json([
            'data' => [
                'path' => $path,
                'sha' => $file['sha'],
                'structure' => $structure,
                'mapping_required' => $mappingRequired,
                'field_mapping' => $mapping,
                'mapped_products' => $mappedProducts,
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
            && ($this->containsInternalPriceFields($decoded) || $this->containsMappedPriceValues($decoded, $repository->field_mapping ?? []))) {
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

    private function detectStructure(mixed $data, array $mapping = []): string
    {
        if (is_array($data) && array_is_list($data)) {
            return $data === [] || $this->isProductRecordList($data, $mapping) ? 'array' : 'unknown';
        }
        if (is_array($data) && isset($data['products']) && is_array($data['products'])) {
            return 'products';
        }
        if (is_array($data) && isset($data['items']) && is_array($data['items'])) {
            return 'items';
        }
        if ($this->extractProductRecords($data, $mapping) !== []) {
            return $mapping === [] ? 'categories' : 'custom';
        }

        return 'unknown';
    }

    private function extractProductRecords(mixed $data, array $mapping = []): array
    {
        if (! is_array($data)) {
            return [];
        }

        if (array_is_list($data) && $this->isProductRecordList($data, $mapping)) {
            return $data;
        }

        foreach (['products', 'items'] as $key) {
            if (isset($data[$key]) && is_array($data[$key]) && array_is_list($data[$key])) {
                return array_values(array_filter($data[$key], 'is_array'));
            }
        }

        $records = [];
        foreach ($data as $value) {
            if (is_array($value)) {
                $records = array_merge($records, $this->extractProductRecords($value, $mapping));
            }
        }

        return $records;
    }

    private function isProductRecordList(array $records, array $mapping): bool
    {
        if ($records === []) {
            return false;
        }

        foreach ($records as $record) {
            if (! is_array($record) || array_is_list($record)) {
                return false;
            }

            if (isset($mapping['name'])) {
                [$hasName] = $this->valueAtPath($record, $mapping['name']);
                if (! $hasName) {
                    return false;
                }
            } elseif (! array_intersect(['name', 'title', 'product_name', 'slug'], array_keys($record))) {
                return false;
            }
        }

        return true;
    }

    private function mapProduct(array $record, array $mapping): array
    {
        $aliases = [
            'name' => ['name', 'title', 'product_name'],
            'price' => ['price'],
            'price_max' => ['price_max'],
            'description' => ['description'],
            'image' => ['image', 'cover_image', 'photo'],
            'images' => ['images', 'gallery'],
            'category' => ['category'],
            'sku' => ['sku'],
            'slug' => ['slug'],
            'variants' => ['variants'],
        ];
        $product = [];

        foreach (WebsiteRepository::MAPPABLE_FIELDS as $field) {
            $paths = isset($mapping[$field]) ? [$mapping[$field]] : ($aliases[$field] ?? []);
            foreach ($paths as $path) {
                [$found, $value] = $this->valueAtPath($record, $path);
                if ($found) {
                    $product[$field] = $value;
                    break;
                }
            }
        }

        return $product;
    }

    private function valueAtPath(array $record, string $path): array
    {
        $value = $record;
        foreach (explode('.', $path) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return [false, null];
            }
            $value = $value[$segment];
        }

        return [true, $value];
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

    private function removeMappedPriceFields(mixed $value, array $mapping): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        foreach (['price', 'price_max'] as $field) {
            if (isset($mapping[$field])) {
                $value = $this->removePath($value, explode('.', $mapping[$field]));
            }
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->removeMappedPriceFields($item, $mapping);
            }
        }

        return $value;
    }

    private function removePath(array $value, array $segments): array
    {
        $key = array_shift($segments);
        if ($key === null || ! array_key_exists($key, $value)) {
            return $value;
        }

        if ($segments === []) {
            unset($value[$key]);
        } elseif (is_array($value[$key])) {
            $value[$key] = $this->removePath($value[$key], $segments);
        }

        return $value;
    }

    private function containsMappedPriceValues(mixed $value, array $mapping): bool
    {
        if (! is_array($value)) {
            return false;
        }

        foreach (['price', 'price_max'] as $field) {
            if (isset($mapping[$field]) && $this->containsPath($value, explode('.', $mapping[$field]))) {
                return true;
            }
        }
        foreach ($value as $item) {
            if ($this->containsMappedPriceValues($item, $mapping)) {
                return true;
            }
        }

        return false;
    }

    private function containsPath(array $value, array $segments): bool
    {
        $cursor = $value;
        $lastIndex = count($segments) - 1;
        foreach ($segments as $index => $segment) {
            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                break;
            }
            if ($index === $lastIndex) {
                return true;
            }
            $cursor = $cursor[$segment];
        }

        foreach ($value as $item) {
            if (is_array($item) && $this->containsPath($item, $segments)) {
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
