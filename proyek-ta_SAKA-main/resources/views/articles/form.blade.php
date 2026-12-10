@extends('layouts.app')

@section('title', $article->exists ? 'Edit artikel' : 'Tambah artikel')

@section('content')
    @php($websiteParams = $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('articles.index', $websiteParams) }}" class="ui-link"><span aria-hidden="true">←</span> Daftar artikel</a>
        @include('partials.original-page', ['sourceUrl' => $article->source_url])
    </div>
    @include('partials.no-active-websites')
    @if($article->exists && $article->source_url && $article->websites->contains('domain', 'souvenirpernikahan.web.id'))
        <p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">Mengubah teks artikel akan menerbitkan teks dari SAKA sebagai teks biasa; format, tautan, dan gambar di dalam isi artikel lama tidak ikut terbawa. Foto sampul tetap dapat diubah terpisah.</p>
    @endif

    <form method="POST" enctype="multipart/form-data" action="{{ $article->exists ? route('articles.update', ['article' => $article] + $websiteParams) : route('articles.store', $websiteParams) }}" class="ui-form-grid">
        @csrf
        @if($article->exists) @method('PUT') @endif

        <section class="ui-panel" aria-labelledby="article-content-heading">
            <div class="ui-panel-header"><h2 class="ui-panel-title" id="article-content-heading">Isi artikel</h2></div>
            <div class="ui-form-card">
                <x-content-field name="title" label="Judul artikel" required>
                    <input class="form-input" id="title" name="title" value="{{ old('title', $article->title) }}" maxlength="180" required @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
                </x-content-field>
                <x-content-field name="excerpt" label="Ringkasan" hint="Cuplikan singkat yang tampil di daftar artikel.">
                    <textarea class="form-input" rows="3" id="excerpt" name="excerpt" maxlength="600" aria-describedby="excerpt-hint @error('excerpt') excerpt-error @enderror">{{ old('excerpt', $article->excerpt) }}</textarea>
                </x-content-field>
                <x-content-field name="content" label="Teks artikel" required>
                    <textarea class="form-input" rows="10" id="content" name="content" required @error('content') aria-invalid="true" aria-describedby="content-error" @enderror>{{ old('content', $article->content) }}</textarea>
                </x-content-field>
                <x-content-field name="cover_image" label="Foto sampul" hint="JPG, PNG, atau WebP maksimal 2 MB.">
                    <input class="form-input" type="file" id="cover_image" name="cover_image" accept="image/jpeg,image/png,image/webp" aria-describedby="cover_image-hint @error('cover_image') cover_image-error @enderror">
                    @if($article->cover_image)<img src="{{ asset('storage/'.$article->cover_image) }}" alt="Foto sampul saat ini" class="mt-3 h-24 w-24 rounded-lg object-cover">@endif
                </x-content-field>
                <details class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3" @if($errors->hasAny(['category', 'slug', 'meta_title', 'meta_description'])) open @endif>
                    <summary class="ui-disclosure">Kategori, URL, dan SEO</summary>
                    <div class="mt-4 space-y-4">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-content-field name="category" label="Kategori">
                                <input class="form-input" id="category" name="category" value="{{ old('category', $article->category) }}" maxlength="100">
                            </x-content-field>
                            <x-content-field name="slug" label="Nama di URL" hint="Otomatis diisi saat artikel dibuat.">
                                <input class="form-input" id="slug" name="slug" value="{{ old('slug', $article->slug) }}" maxlength="180" aria-describedby="slug-hint @error('slug') slug-error @enderror">
                            </x-content-field>
                        </div>
                        <x-content-field name="meta_title" label="Judul SEO">
                            <input class="form-input" id="meta_title" name="meta_title" value="{{ old('meta_title', $article->meta_title) }}" maxlength="180">
                        </x-content-field>
                        <x-content-field name="meta_description" label="Deskripsi SEO">
                            <textarea class="form-input" rows="3" id="meta_description" name="meta_description" maxlength="300">{{ old('meta_description', $article->meta_description) }}</textarea>
                        </x-content-field>
                    </div>
                </details>
            </div>
        </section>

        <aside class="min-w-0 space-y-4">
            <section class="ui-panel ui-form-card">
                <h2 class="ui-panel-title">Publikasi</h2>
                <x-content-field name="status" label="Status">
                    <select class="form-input" id="status" name="status">
                        <option value="draft" @selected(old('status', $article->status ?: 'draft') === 'draft')>Draft</option>
                        <option value="published" @selected(old('status', $article->status) === 'published')>Publikasi</option>
                    </select>
                </x-content-field>
                <x-content-field name="published_at" label="Jadwal terbit" hint="Jika statusnya Publikasi, kosongkan untuk terbit sekarang.">
                    <input class="form-input" id="published_at" type="datetime-local" name="published_at" value="{{ old('published_at', $article->published_at?->format('Y-m-d\TH:i')) }}" aria-describedby="published_at-hint @error('published_at') published_at-error @enderror">
                </x-content-field>
            </section>
            @include('partials.content-websites', ['content' => $article])
            <button class="btn-primary w-full" type="submit" @disabled($websites->isEmpty())>{{ $article->exists ? 'Simpan perubahan' : 'Simpan artikel' }}</button>
        </aside>
    </form>
@endsection
