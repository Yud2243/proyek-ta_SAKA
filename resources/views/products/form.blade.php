@extends('layouts.app')

@section('title', $product->exists ? 'Edit produk' : 'Tambah produk')

@section('content')
    @php($websiteParams = $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('products.index', $websiteParams) }}" class="ui-link"><span aria-hidden="true">←</span> Katalog produk</a>
        @include('partials.original-page', ['sourceUrl' => $product->source_url])
    </div>
    @include('partials.no-active-websites')

    <form method="POST" enctype="multipart/form-data" action="{{ $product->exists ? route('products.update', ['product' => $product] + $websiteParams) : route('products.store', $websiteParams) }}" class="ui-form-grid">
        @csrf
        @if($product->exists) @method('PUT') @endif

        <section class="ui-panel" aria-labelledby="product-detail-heading">
            <div class="ui-panel-header"><h2 class="ui-panel-title" id="product-detail-heading">Detail produk</h2></div>
            <div class="ui-form-card">
                <x-content-field name="name" label="Nama produk" required>
                    <input class="form-input" id="name" name="name" value="{{ old('name', $product->name) }}" maxlength="180" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                </x-content-field>
                @if($canUpdatePrice)
                    <fieldset class="space-y-4 rounded-xl border border-slate-200 p-4">
                        <legend class="px-1 text-sm font-bold text-slate-900">Harga internal</legend>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-content-field name="price" label="Harga pokok / internal (Rp)" :required="!$product->exists">
                                <input class="form-input" type="number" min="0" step="0.01" id="price" name="price" value="{{ old('price', $canViewInternalPrice ? $product->price : '') }}" @required(!$product->exists) @error('price') aria-invalid="true" aria-describedby="price-error" @enderror>
                            </x-content-field>
                            <x-content-field name="price_max" label="Batas internal tertinggi (opsional)">
                                <input class="form-input" type="number" min="0" step="0.01" id="price_max" name="price_max" value="{{ old('price_max', $canViewInternalPrice ? $product->price_max : '') }}" @error('price_max') aria-invalid="true" aria-describedby="price_max-error" @enderror>
                            </x-content-field>
                        </div>
                    </fieldset>
                    <fieldset class="space-y-4 rounded-xl border border-indigo-200 bg-indigo-50/40 p-4">
                        <legend class="px-1 text-sm font-bold text-slate-900">Harga publik website</legend>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-content-field name="public_price" label="Harga publik (Rp)">
                                <input class="form-input" type="number" min="0" step="0.01" id="public_price" name="public_price" value="{{ old('public_price', $product->public_price) }}" @error('public_price') aria-invalid="true" aria-describedby="public_price-error" @enderror>
                            </x-content-field>
                            <x-content-field name="public_price_max" label="Harga publik tertinggi (opsional)">
                                <input class="form-input" type="number" min="0" step="0.01" id="public_price_max" name="public_price_max" value="{{ old('public_price_max', $product->public_price_max) }}" @error('public_price_max') aria-invalid="true" aria-describedby="public_price_max-error" @enderror>
                            </x-content-field>
                        </div>
                        <p class="text-xs text-slate-600">Hanya harga publik yang dapat dikirim ke website; harga internal tidak ikut dipublikasikan.</p>
                    </fieldset>
                @else
                    <p class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700">Akses untuk melihat atau mengubah harga belum diberikan.</p>
                @endif
                <x-content-field name="category" label="Kategori">
                    <input class="form-input" id="category" name="category" value="{{ old('category', $product->category) }}" maxlength="100">
                </x-content-field>
                <x-content-field name="description" label="Deskripsi">
                    <textarea class="form-input" rows="5" id="description" name="description">{{ old('description', $product->description) }}</textarea>
                </x-content-field>
                <x-content-field name="cover_image" label="Foto utama" hint="JPG, PNG, atau WebP maksimal 2 MB.">
                    <input class="form-input" type="file" id="cover_image" name="cover_image" accept="image/jpeg,image/png,image/webp" aria-describedby="cover_image-hint @error('cover_image') cover_image-error @enderror">
                    @if($product->cover_image)<img src="{{ asset('storage/'.$product->cover_image) }}" alt="Foto utama saat ini" class="mt-3 h-24 w-24 rounded-lg object-cover">@endif
                </x-content-field>
                <details class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3" @if($errors->hasAny(['sku', 'slug'])) open @endif>
                    <summary class="ui-disclosure">SKU dan URL</summary>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <x-content-field name="sku" label="SKU">
                            <input class="form-input" id="sku" name="sku" value="{{ old('sku', $product->sku) }}" maxlength="80" @error('sku') aria-invalid="true" aria-describedby="sku-error" @enderror>
                        </x-content-field>
                        <x-content-field name="slug" label="Nama di URL" hint="Otomatis diisi saat produk dibuat.">
                            <input class="form-input" id="slug" name="slug" value="{{ old('slug', $product->slug) }}" maxlength="180" aria-describedby="slug-hint @error('slug') slug-error @enderror">
                        </x-content-field>
                    </div>
                </details>
            </div>
        </section>

        <aside class="min-w-0 space-y-4">
            <section class="ui-panel ui-form-card">
                <h2 class="ui-panel-title">Publikasi</h2>
                <x-content-field name="status" label="Status" hint="Draft hanya terlihat di dashboard.">
                    <select class="form-input" id="status" name="status" aria-describedby="status-hint @error('status') status-error @enderror">
                        <option value="draft" @selected(old('status', $product->status ?: 'draft') === 'draft')>Draft</option>
                        <option value="published" @selected(old('status', $product->status) === 'published')>Publikasi</option>
                    </select>
                </x-content-field>
            </section>
            @include('partials.content-websites', ['content' => $product])
            <button class="btn-primary w-full" type="submit" @disabled($websites->isEmpty())>{{ $product->exists ? 'Simpan perubahan' : 'Simpan produk' }}</button>
        </aside>
    </form>

    @if($product->exists && $selectedWebsite && auth()->user()->hasWebsitePermission($selectedWebsite, 'update_price')
        && ($product->status !== 'published' || auth()->user()->hasWebsitePermission($selectedWebsite, 'publish_catalog')))
        @php($sitePrice = $product->websites->find($selectedWebsite->id)->pivot)
        <form method="POST" action="{{ route('sites.products.public-price.update', ['website' => $selectedWebsite->slug, 'product' => $product]) }}" class="ui-panel mt-5 max-w-3xl">
            @csrf
            @method('PUT')
            <div class="ui-panel-header">
                <h2 class="ui-panel-title">Harga publik untuk {{ $selectedWebsite->name }}</h2>
            </div>
            <div class="ui-form-card">
                <label class="form-label" for="site_price_mode">Aturan harga</label>
                <select class="form-input" id="site_price_mode" name="site_price_mode">
                    @foreach(\App\Models\Product::PUBLIC_PRICE_MODES as $mode => $label)
                        <option value="{{ $mode }}" @selected(old('site_price_mode', $sitePrice->public_price_mode) === $mode)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="text-sm text-slate-600">Isi nilai berikut saat memilih harga khusus website.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="form-label" for="site_price">Harga khusus (Rp)</label>
                        <input class="form-input" id="site_price" name="site_price" type="number" step="0.01" min="0" value="{{ old('site_price', $sitePrice->public_price_override) }}">
                    </div>
                    <div>
                        <label class="form-label" for="site_price_max">Harga khusus tertinggi (Rp)</label>
                        <input class="form-input" id="site_price_max" name="site_price_max" type="number" step="0.01" min="0" value="{{ old('site_price_max', $sitePrice->public_price_max_override) }}">
                    </div>
                </div>
                @if($errors->sitePrice->any())
                    <ul class="text-sm text-rose-700" role="alert">
                        @foreach($errors->sitePrice->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
                <button class="btn-primary w-fit" type="submit">Simpan harga website</button>
            </div>
        </form>
    @endif
@endsection
