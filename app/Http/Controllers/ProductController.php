<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Http\Controllers\Concerns\StoresCoverImages;
use App\Http\Controllers\Concerns\UsesWebsiteContext;
use App\Models\Product;
use App\Models\Website;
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
        $websites = $this->websitesWithPermission($websites, 'read_catalog');
        abort_if($selectedWebsite && ! $websites->contains('id', $selectedWebsite->id), 403);
        $canViewInternalPrice = $request->user()->isSuperAdmin()
            || ($selectedWebsite && $request->user()->hasWebsitePermission($selectedWebsite, 'view_internal_price'));

        $products = Product::query()
            ->with('websites')
            ->when($selectedWebsite, fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereKey($selectedWebsite->id)))
            ->when(! $selectedWebsite && ! $request->user()->isSuperAdmin(), fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereKey($websites->modelKeys())))
            ->when(! $request->user()->isSuperAdmin(), fn ($query) => $query->whereDoesntHave(
                'websites',
                fn ($sites) => $sites->whereNotIn('websites.id', $websites->modelKeys())
            ))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $canCreateProduct = $request->user()->isSuperAdmin()
            || $websites->contains(fn (Website $website) => $request->user()->hasWebsitePermission($website, 'create_product'));

        return view('products.index', compact('products', 'websites', 'selectedWebsite', 'canViewInternalPrice', 'canCreateProduct'));
    }

    public function create(Request $request)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $websites = $this->websitesWithPermission($websites, 'create_product');
        abort_if($selectedWebsite && ! $websites->contains('id', $selectedWebsite->id), 403);
        abort_if($websites->isEmpty(), 403);

        return view('products.form', [
            'product' => new Product,
            'websites' => $websites,
            'selectedWebsite' => $selectedWebsite,
            'canUpdatePrice' => $this->canUpdatePrice($request, $websites, $selectedWebsite),
            'canViewInternalPrice' => $request->user()->isSuperAdmin()
                || ($selectedWebsite && $request->user()->hasWebsitePermission($selectedWebsite, 'view_internal_price')),
        ]);
    }

    public function store(Request $request)
    {
        $selectedWebsite = $this->selectedWebsite($request, $this->availableWebsites());
        if ($selectedWebsite) {
            $request->merge(['website_ids' => [$selectedWebsite->id]]);
        }

        [$data, $websiteIds] = $this->data($request);
        $this->ensureWebsiteAccess($websiteIds);
        $this->authorizeWebsitePermission('create_product', $websiteIds);
        $this->authorizeImagePermission($request, $websiteIds);
        if ($data['status'] === 'published') {
            $this->authorizeWebsitePermission('publish_catalog', $websiteIds);
        }
        $data += $this->coverAttributes($request, 'products');
        DB::transaction(function () use ($data, $websiteIds, $selectedWebsite) {
            $product = Product::create($data);
            $product->websites()->sync($websiteIds);
            $this->recordActivity('create', $product, "Menambahkan produk {$product->name}.", website: $selectedWebsite);
        });

        return redirect()->route('products.index', $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
            ->with('success', 'Produk berhasil ditambahkan.');
    }

    public function edit(Request $request, Product $product)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($product, $websites, $selectedWebsite);
        $this->authorizeWebsitePermission('update_product', $product->websites->modelKeys());

        return view('products.form', [
            'product' => $product,
            'websites' => $websites,
            'selectedWebsite' => $selectedWebsite,
            'canUpdatePrice' => $this->canUpdatePrice($request, $websites, $selectedWebsite, $product),
            'canViewInternalPrice' => $request->user()->isSuperAdmin()
                || $product->websites->isNotEmpty()
                    && $product->websites->every(fn ($website) => $request->user()->hasWebsitePermission($website, 'view_internal_price')),
        ]);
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
        $this->authorizeWebsitePermission('update_product', $product->websites->modelKeys());
        $this->authorizeWebsitePermission('update_product', $websiteIds);
        $this->authorizeImagePermission($request, $websiteIds);
        if (($data['status'] ?? $product->status) === 'published') {
            $this->authorizeWebsitePermission('publish_catalog', $websiteIds);
        }
        $data += $this->coverAttributes($request, 'products');
        DB::transaction(function () use ($product, $data, $websiteIds, $selectedWebsite) {
            $before = $this->activitySnapshot($product);
            $product->update($data);
            if (! $selectedWebsite) {
                $product->websites()->sync($websiteIds);
            }
            $this->recordActivity('update', $product, "Memperbarui produk {$product->name}.", $before, $selectedWebsite);
        });

        return redirect()->route('products.index', $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
            ->with('success', 'Produk berhasil diperbarui.');
    }

    public function destroy(Request $request, Product $product)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($product, $websites, $selectedWebsite);
        $this->authorizeWebsitePermission('delete_product', $product->websites->modelKeys());
        DB::transaction(function () use ($product, $selectedWebsite) {
            $this->recordActivity('delete', $product, "Menghapus produk {$product->name}.", $this->activitySnapshot($product), $selectedWebsite);
            $product->delete();
        });

        $response = $selectedWebsite ? redirect()->route('products.index', ['website' => $selectedWebsite->id]) : back();

        return $response->with('success', 'Produk berhasil dihapus.');
    }

    private function data(Request $request, ?Product $product = null): array
    {
        $websiteIds = $product
            ? $product->websites()->pluck('websites.id')->all()
            : (array) $request->input('website_ids', []);
        $canUpdatePrice = auth()->user()->isSuperAdmin()
            || (count($websiteIds) > 0
                && Website::whereIn('id', $websiteIds)->get()
                    ->every(fn ($website) => auth()->user()->hasWebsitePermission($website, 'update_price')));
        $canViewInternalPrice = auth()->user()->isSuperAdmin()
            || (count($websiteIds) > 0
                && Website::whereIn('id', $websiteIds)->get()
                    ->every(fn ($website) => auth()->user()->hasWebsitePermission($website, 'view_internal_price')));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'slug' => ['nullable', 'string', 'max:180'],
            'sku' => ['nullable', 'string', 'max:80', Rule::unique('products', 'sku')->ignore($product)],
            'category' => ['nullable', 'string', 'max:100'],
            'price' => $canUpdatePrice ? [$product ? 'sometimes' : 'required', 'nullable', 'numeric', 'min:0', 'max:9999999999999.99'] : ['missing'],
            'price_max' => $canUpdatePrice ? ['nullable', 'numeric', 'max:9999999999999.99', 'gte:price'] : ['missing'],
            'public_price' => $canUpdatePrice ? ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'] : ['missing'],
            'public_price_max' => $canUpdatePrice ? ['nullable', 'numeric', 'min:0', 'max:9999999999999.99', 'gte:public_price'] : ['missing'],
            'description' => ['nullable', 'string'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'website_ids' => ['required', 'array', 'min:1'],
            'website_ids.*' => ['integer', 'exists:websites,id'],
        ]);

        $data = collect($validated)->except(['website_ids', 'cover_image'])->all();
        if ($product && ! $canViewInternalPrice) {
            foreach (['price', 'price_max'] as $field) {
                if (array_key_exists($field, $data) && $data[$field] === null) {
                    unset($data[$field]);
                }
            }
        }
        $data['slug'] = $this->uniqueSlug($validated['slug'] ?? $product?->slug ?? $validated['name'], $product?->id);

        return [$data, $validated['website_ids']];
    }

    private function canUpdatePrice(Request $request, $websites, $selectedWebsite, ?Product $product = null): bool
    {
        if ($request->user()->isSuperAdmin()) {
            return true;
        }

        $scope = $product
            ? $product->websites
            : ($selectedWebsite ? collect([$selectedWebsite]) : $websites);

        return $scope->isNotEmpty()
            && $scope->every(fn ($website) => $request->user()->hasWebsitePermission($website, 'update_price'));
    }

    private function ensureWebsiteAccess(array $websiteIds): void
    {
        if (! auth()->user()->isSuperAdmin()) {
            abort_unless(count($websiteIds) === count(array_intersect($websiteIds, $this->availableWebsites()->pluck('id')->all())), 403);
        }
    }

    private function authorizeImagePermission(Request $request, array $websiteIds): void
    {
        if ($request->hasFile('cover_image') || $request->hasFile('images')) {
            $this->authorizeWebsitePermission('upload_product_image', $websiteIds);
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
