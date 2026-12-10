@extends('layouts.app')

@section('title', $website->exists ? 'Edit website' : 'Tambah website')

@section('content')
    @php($repositoryValues = old('repository', $website->repository?->toArray() ?? []))
    @php($repositoryEnabled = old('repository_enabled', $website->repository !== null))
    @php($mappingFields = ['name' => 'Nama produk', 'price' => 'Harga sumber', 'price_max' => 'Harga tertinggi sumber', 'description' => 'Deskripsi', 'image' => 'Foto utama', 'images' => 'Galeri foto', 'category' => 'Kategori', 'sku' => 'SKU', 'slug' => 'Slug', 'variants' => 'Variasi'])
    <a href="{{ route('websites.index') }}" class="ui-link mb-5"><span aria-hidden="true">←</span> Daftar website</a>
    <form method="POST" action="{{ $website->exists ? route('websites.update', $website) : route('websites.store') }}" class="ui-panel ui-form-card max-w-4xl">
        @csrf
        @if($website->exists) @method('PUT') @endif

        <x-content-field name="name" label="Nama website" required>
            <input class="form-input" id="name" name="name" value="{{ old('name', $website->name) }}" placeholder="Souvenir Pernikahan" maxlength="120" required>
        </x-content-field>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-content-field name="domain" label="Domain" required>
                <input class="form-input" id="domain" name="domain" value="{{ old('domain', $website->domain) }}" placeholder="souvenirpernikahan.web.id" maxlength="150" required>
            </x-content-field>
            <x-content-field name="slug" label="Nama di URL" hint="Gunakan huruf, angka, garis bawah, atau tanda hubung." required>
                <input class="form-input" id="slug" name="slug" value="{{ old('slug', $website->slug) }}" placeholder="souvenir-pernikahan" maxlength="100" aria-describedby="slug-hint @error('slug') slug-error @enderror" required>
            </x-content-field>
        </div>
        <input type="hidden" name="is_active" value="0">
        <label class="flex w-fit items-center gap-2 text-sm font-semibold text-slate-700">
            <input class="h-4 w-4 accent-indigo-700" type="checkbox" name="is_active" value="1" @checked(old('is_active', $website->exists ? $website->is_active : true))> Website aktif
        </label>
        <details class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3" @if($website->repository || old('repository_enabled')) open @endif>
            <summary class="ui-disclosure">Repository GitHub dan mapping katalog</summary>
            <div class="mt-4 space-y-4">
                <input type="hidden" name="repository_enabled" value="0">
                <label class="flex w-fit items-start gap-2 text-sm font-semibold text-slate-700">
                    <input class="mt-0.5 h-4 w-4 accent-indigo-700" type="checkbox" name="repository_enabled" value="1" @checked($repositoryEnabled)>
                    Simpan konfigurasi repository GitHub
                </label>
                <p class="text-xs leading-5 text-slate-500">Token GitHub tetap disimpan di environment server dan tidak dimasukkan di sini. Jika konfigurasi sudah ada, menonaktifkan centang ini tidak menghapus konfigurasi tersimpan.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-content-field name="repository[owner]" label="GitHub owner">
                        <input class="form-input" id="repository_owner" name="repository[owner]" value="{{ old('repository.owner', $repositoryValues['owner'] ?? '') }}" maxlength="100">
                    </x-content-field>
                    <x-content-field name="repository[repository]" label="Nama repository">
                        <input class="form-input" id="repository_name" name="repository[repository]" value="{{ old('repository.repository', $repositoryValues['repository'] ?? '') }}" maxlength="100">
                    </x-content-field>
                    <x-content-field name="repository[branch]" label="Branch">
                        <input class="form-input" id="repository_branch" name="repository[branch]" value="{{ old('repository.branch', $repositoryValues['branch'] ?? 'main') }}" maxlength="191">
                    </x-content-field>
                    <x-content-field name="repository[product_directory]" label="Folder katalog JSON">
                        <input class="form-input" id="repository_product_directory" name="repository[product_directory]" value="{{ old('repository.product_directory', $repositoryValues['product_directory'] ?? 'products') }}" maxlength="255">
                    </x-content-field>
                    <x-content-field name="repository[article_directory]" label="Folder artikel">
                        <input class="form-input" id="repository_article_directory" name="repository[article_directory]" value="{{ old('repository.article_directory', $repositoryValues['article_directory'] ?? 'articles') }}" maxlength="255">
                    </x-content-field>
                    <x-content-field name="repository[image_directory]" label="Folder media">
                        <input class="form-input" id="repository_image_directory" name="repository[image_directory]" value="{{ old('repository.image_directory', $repositoryValues['image_directory'] ?? 'images') }}" maxlength="255">
                    </x-content-field>
                </div>
                <fieldset class="rounded-xl border border-slate-200 bg-white p-4">
                    <legend class="px-1 text-sm font-bold text-slate-800">Mapping field JSON</legend>
                    <p class="mb-3 text-xs leading-5 text-slate-500">Isi dengan nama field atau path bertitik pada JSON sumber. Field kosong memakai mapping otomatis standar jika tersedia.</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach($mappingFields as $field => $label)
                            <x-content-field name="repository[field_mapping][{{ $field }}]" :label="$label">
                                <input class="form-input" id="mapping_{{ $field }}" name="repository[field_mapping][{{ $field }}]" value="{{ old('repository.field_mapping.'.$field, $repositoryValues['field_mapping'][$field] ?? '') }}" maxlength="255" placeholder="{{ $field }}">
                            </x-content-field>
                        @endforeach
                    </div>
                </fieldset>
            </div>
        </details>
        @if($website->exists)
            <details class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                <summary class="ui-disclosure">Pengaturan integrasi</summary>
                <div class="mt-4 space-y-3">
                    <div><p class="form-label">API key</p><code class="mt-1 block break-all text-xs text-slate-700">{{ $website->api_key }}</code></div>
                    <div><p class="form-label">Endpoint API</p><code class="mt-1 block break-all text-xs text-slate-700">/api/v1/sites/{{ $website->slug }}/products</code><code class="mt-1 block break-all text-xs text-slate-700">/api/v1/sites/{{ $website->slug }}/articles</code></div>
                    <label class="flex w-fit items-center gap-2 text-sm font-semibold text-rose-800"><input class="h-4 w-4 accent-rose-700" type="checkbox" name="regenerate_api_key" value="1"> Buat API key baru</label>
                </div>
            </details>
        @endif
        <button class="btn-primary" type="submit">{{ $website->exists ? 'Simpan perubahan' : 'Simpan website' }}</button>
    </form>
@endsection
