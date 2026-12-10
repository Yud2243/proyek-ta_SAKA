<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Http\Controllers\Concerns\StoresCoverImages;
use App\Http\Controllers\Concerns\UsesWebsiteContext;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    use RecordsActivity, StoresCoverImages, UsesWebsiteContext;

    public function index(Request $request)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);

        $products = Product::query()
            ->with('websites')
            ->when($selectedWebsite, fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereKey($selectedWebsite->id)))
            ->when(! $selectedWebsite && ! $request->user()->isSuperAdmin(), fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereKey($websites->modelKeys())))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('products.index', compact('products', 'websites', 'selectedWebsite'));
    }

    public function create(Request $request)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);

        return view('products.form', ['product' => new Product, 'websites' => $websites, 'selectedWebsite' => $selectedWebsite]);
    }

    public function store(Request $request)
    {
        $selectedWebsite = $this->selectedWebsite($request, $this->availableWebsites());
        if ($selectedWebsite) {
            $request->merge(['website_ids' => [$selectedWebsite->id]]);
        }

        [$data, $websiteIds] = $this->data($request);
        $this->ensureWebsiteAccess($websiteIds);
        $data += $this->coverAttributes($request, 'products');
        DB::transaction(function () use ($data, $websiteIds) {
            $product = Product::create($data);
            $product->websites()->sync($websiteIds);
            $this->recordActivity('create', $product, "Menambahkan produk {$product->name}.");
        });

        return redirect()->route('products.index', $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
            ->with('success', 'Produk berhasil ditambahkan.');
    }

    public function edit(Request $request, Product $product)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($product, $websites, $selectedWebsite);

        return view('products.form', compact('product', 'websites', 'selectedWebsite'));
    }

    public function update(Request $request, Product $product)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($product, $websites, $selectedWebsite);
        if ($selectedWebsite) {
            $request->merge(['website_ids' => $product->websites->modelKeys()]);
        }

        [$data, $websiteIds] = $this->data($request, $product);
        $this->ensureWebsiteAccess($websiteIds);
        $data += $this->coverAttributes($request, 'products');
        DB::transaction(function () use ($product, $data, $websiteIds, $selectedWebsite) {
            $product->update($data);
            if (! $selectedWebsite) {
                $product->websites()->sync($websiteIds);
            }
            $this->recordActivity('update', $product, "Memperbarui produk {$product->name}.");
        });

        return redirect()->route('products.index', $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
            ->with('success', 'Produk berhasil diperbarui.');
    }

    public function destroy(Request $request, Product $product)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($product, $websites, $selectedWebsite);
        DB::transaction(function () use ($product) {
            $this->recordActivity('delete', $product, "Menghapus produk {$product->name}.");
            $product->delete();
        });

        $response = $selectedWebsite ? redirect()->route('products.index', ['website' => $selectedWebsite->id]) : back();

        return $response->with('success', 'Produk berhasil dihapus.');
    }

    private function data(Request $request, ?Product $product = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'slug' => ['nullable', 'string', 'max:180'],
            'sku' => ['nullable', 'string', 'max:80', Rule::unique('products', 'sku')->ignore($product)],
            'category' => ['nullable', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'min:0'],
            'price_max' => ['nullable', 'numeric', 'max:9999999999999.99', 'gte:price'],
            'description' => ['nullable', 'string'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'website_ids' => ['required', 'array', 'min:1'],
            'website_ids.*' => ['integer', 'exists:websites,id'],
        ]);

        $data = collect($validated)->except(['website_ids', 'cover_image'])->all();
        $data['slug'] = $this->uniqueSlug($validated['slug'] ?? $product?->slug ?? $validated['name'], $product?->id);
        return [$data, $validated['website_ids']];
    }

    private function ensureWebsiteAccess(array $websiteIds): void
    {
        if (! auth()->user()->isSuperAdmin()) {
            abort_unless(count($websiteIds) === count(array_intersect($websiteIds, $this->availableWebsites()->pluck('id')->all())), 403);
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
}
