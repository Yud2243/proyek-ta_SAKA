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
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-content-field name="price" label="Harga (Rp)" required>
                        <input class="form-input" type="number" min="0" step="0.01" id="price" name="price" value="{{ old('price', $product->price) }}" required @error('price') aria-invalid="true" aria-describedby="price-error" @enderror>
                    </x-content-field>
                    <x-content-field name="price_max" label="Harga tertinggi (opsional)" hint="Isi jika produk punya rentang harga.">
                        <input class="form-input" type="number" min="0" step="0.01" id="price_max" name="price_max" value="{{ old('price_max', $product->price_max) }}" aria-describedby="price_max-hint @error('price_max') price_max-error @enderror" @error('price_max') aria-invalid="true" @enderror>
                    </x-content-field>
                </div>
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
@endsection
