<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\PublicationCheck;
use App\Models\ActivityLog;
use App\Support\SitePublication;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request, Website $website)
    {
        $this->authorizePermission($request, $website, 'read_catalog');
        $products = $website->products()
            ->with('images')
            ->when($request->filled('search'), fn ($query) => $query->where('name', 'like', '%'.$request->input('search').'%'))
            ->when($request->filled('category'), fn ($query) => $query->where('category', $request->input('category')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->latest()
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return response()->json([
            'website' => $website->only('id', 'name', 'slug', 'domain'),
            'data' => $products->getCollection()->map(fn (Product $product) => $this->productData($product, $request)),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
        ]);
    }

    public function store(Request $request, Website $website)
    {
        $this->authorizePermission($request, $website, 'create_product');
        $this->authorizeImageUpload($request, $website);
        $validated = $this->validateProduct($request, $website);
        $data = $this->productAttributes($validated);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?? $data['name']);
        if (isset($data['price_max'])) {
            abort_if((float) $data['price_max'] < (float) $data['price'], 422, 'Harga maksimum harus sama dengan atau lebih besar dari harga.');
        }
        if (isset($data['public_price_max'])) {
            abort_if(
                ! isset($data['public_price']) || (float) $data['public_price_max'] < (float) $data['public_price'],
                422,
                'Harga publik maksimum harus sama dengan atau lebih besar dari harga publik.'
            );
        }

        $publication = app(SitePublication::class)->save($request, $website, $data, new Product);
        DB::transaction(function () use ($request, $website, &$product, $data) {
            $data['cover_image'] = $this->storeImage($request, 'cover_image');
            $product = Product::create($data);
            $website->products()->attach($product);
            $this->storeGallery($product, $request);
            $this->recordActivity('create', $product, "Menambahkan produk {$product->name} pada {$website->name}.");
        });

        PublicationCheck::track($product, $publication['commit_sha'] ?? null);

        return response()->json(['publication' => $publication, 'data' => $this->productData($product->load('images'), $request)], 201);
    }

    public function show(Request $request, Website $website, Product $product)
    {
        $this->authorizePermission($request, $website, 'read_catalog');
        $product = $this->findProduct($website, $product)->load('images');

        return response()->json(['data' => $this->productData($product, $request)]);
    }

    public function update(Request $request, Website $website, Product $product)
    {
        $this->authorizePermission($request, $website, 'update_product');
        $this->authorizeImageUpload($request, $website);
        $product = $this->findProduct($website, $product);
        $validated = $this->validateProduct($request, $website, $product);
        $data = $this->productAttributes($validated);

        if (! $request->user()->hasWebsitePermission($website, 'publish_catalog')) {
            $data['status'] = 'draft';
        }

        if (array_key_exists('slug', $data) || array_key_exists('name', $data)) {
            $data['slug'] = $this->uniqueSlug($data['slug'] ?? ($product->source_url ? $product->slug : ($data['name'] ?? $product->slug)), $product->id);
        }

        if (isset($validated['price_max'])) {
            $price = $data['price'] ?? $product->price;
            abort_if((float) $validated['price_max'] < (float) $price, 422, 'Harga maksimum harus sama dengan atau lebih besar dari harga.');
        }
        if (isset($validated['public_price_max'])) {
            $publicPrice = $data['public_price'] ?? $product->public_price;
            abort_if(
                $publicPrice === null || (float) $validated['public_price_max'] < (float) $publicPrice,
                422,
                'Harga publik maksimum harus sama dengan atau lebih besar dari harga publik.'
            );
        }

        $publication = app(SitePublication::class)->save($request, $website, $data, $product);
        DB::transaction(function () use ($request, $website, $product, $data) {
            if ($request->hasFile('cover_image')) {
                $newPath = $this->storeImage($request, 'cover_image');
                $oldPath = $product->cover_image;
                $data['cover_image'] = $newPath;
                $product->update($data);
                if ($oldPath) {
                    Storage::disk('public')->delete($oldPath);
                }
            } else {
                $product->update($data);
            }

            if ($request->hasFile('images')) {
                $this->storeGallery($product, $request);
            }

            $this->recordActivity('update', $product, "Memperbarui produk {$product->name} pada {$website->name}.");
        });

        PublicationCheck::track($product, $publication['commit_sha'] ?? null);

        return response()->json(['publication' => $publication, 'data' => $this->productData($product->fresh()->load('images'), $request)]);
    }

    public function destroy(Website $website, Product $product)
    {
        $this->authorizePermission(request(), $website, 'delete_product');
        $product = $this->findProduct($website, $product);

        $publication = app(SitePublication::class)->remove(request(), $website, $product);
        DB::transaction(function () use ($product, $website) {
            $this->recordActivity('delete', $product, "Menghapus produk {$product->name} dari {$website->name}.");
            $product->websites()->detach($website);
            if ($product->websites()->exists()) {
                return;
            }

            $paths = $product->images()->pluck('path')->push($product->cover_image)->filter()->all();
            $product->delete();
            Storage::disk('public')->delete($paths);
        });

        PublicationCheck::track($product, $publication['commit_sha'] ?? null, true);

        return response()->json(['message' => 'Konten dihapus dari SAKA.', 'publication' => $publication]);
    }

    private function validateProduct(Request $request, Website $website, ?Product $product = null): array
    {
        $canPublish = $request->user()->hasWebsitePermission($website, 'publish_catalog');
        $canUpdatePrice = $request->user()->hasWebsitePermission($website, 'update_price');
        $rules = [
            'name' => [$product ? 'sometimes' : 'required', 'string', 'max:180'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:180', Rule::unique('products', 'slug')->ignore($product)],
            'sku' => ['sometimes', 'nullable', 'string', 'max:80', Rule::unique('products', 'sku')->ignore($product)],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string'],
            'status' => [$product ? 'sometimes' : 'required', Rule::in($canPublish ? ['draft', 'published'] : ['draft'])],
            'cover_image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'images' => ['sometimes', 'array', 'max:10'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'images_alt_text' => ['sometimes', 'array'],
            'images_alt_text.*' => ['nullable', 'string', 'max:180'],
        ];

        if ($canUpdatePrice) {
            $rules['price'] = [$product ? 'sometimes' : 'required', 'numeric', 'min:0', 'max:9999999999999.99'];
            $rules['price_max'] = ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999999.99'];
            $rules['public_price'] = ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999999.99'];
            $rules['public_price_max'] = ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999999.99'];
        } else {
            $rules['price'] = ['prohibited'];
            $rules['price_max'] = ['prohibited'];
            $rules['public_price'] = ['prohibited'];
            $rules['public_price_max'] = ['prohibited'];
        }

        return $request->validate($rules);
    }

    private function productAttributes(array $validated): array
    {
        return collect($validated)->except(['cover_image', 'images', 'images_alt_text'])->all();
    }

    private function findProduct(Website $website, Product $product): Product
    {
        return $website->products()->whereKey($product->getKey())->firstOrFail();
    }

    private function productData(Product $product, Request $request): array
    {
        $data = [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'sku' => $product->sku,
            'category' => $product->category,
            'description' => $product->description,
            'public_price' => $product->public_price !== null ? (float) $product->public_price : null,
            'public_price_max' => $product->public_price_max !== null ? (float) $product->public_price_max : null,
            'status' => $product->status,
            'cover_image_url' => $this->imageUrl($product->cover_image),
            'images' => $product->images->map(fn (ProductImage $image) => [
                'id' => $image->id,
                'url' => $this->imageUrl($image->path),
                'alt_text' => $image->alt_text,
            ]),
            'created_at' => $product->created_at?->toIso8601String(),
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];

        if ($request->user()->hasWebsitePermission($request->route('website'), 'view_internal_price')) {
            $data['price'] = (float) $product->price;
            $data['price_max'] = $product->price_max !== null ? (float) $product->price_max : null;
        }

        return $data;
    }

    private function storeImage(Request $request, string $key): ?string
    {
        if (! $request->hasFile($key)) {
            return null;
        }

        return $request->file($key)->store('products', 'public');
    }

    private function storeGallery(Product $product, Request $request): void
    {
        $sortOrder = $product->images()->count();
        foreach ($request->file('images', []) as $index => $image) {
            $product->images()->create([
                'path' => $image->store('products', 'public'),
                'alt_text' => $request->input("images_alt_text.{$index}"),
                'sort_order' => $sortOrder + $index,
            ]);
        }
    }

    private function uniqueSlug(string $value, ?int $ignore = null): string
    {
        $root = Str::slug($value) ?: 'produk';
        $slug = $root;
        $number = 2;

        while (Product::where('slug', $slug)->when($ignore, fn ($query) => $query->where('id', '!=', $ignore))->exists()) {
            $slug = "{$root}-{$number}";
            $number++;
        }

        return $slug;
    }

    private function imageUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    private function recordActivity(string $action, Product $product, string $description): void
    {
        ActivityLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $product::class,
            'subject_id' => $product->getKey(),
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
        if ($request->hasFile('cover_image') || $request->hasFile('images')) {
            $this->authorizePermission($request, $website, 'upload_product_image');
        }
    }
}
