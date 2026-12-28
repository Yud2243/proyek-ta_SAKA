@extends('layouts.app')

@section('title', $article->exists ? 'Edit artikel' : 'Tambah artikel')

@section('content')
    @php($websiteParams = $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
    @php($layout = $article->editableLayout())
    @php($template = $layout['template'] ?? [])
    @php($templateEnabled = !$article->exists || isset($layout['template']))
    @php($blocks = old('structured_article') ? old('article_blocks', []) : $layout['blocks'])
    @php($withTable = (string) old('article_with_table', collect($blocks)->contains(fn ($block) => ($block['type'] ?? null) === 'table') ? '1' : '0'))
    @php($savedPhotos = array_column($layout['blocks'], 'image'))
    @php($schedule = $schedule ?? null)
    @php($publicationStatus = old('status', $schedule ? 'scheduled' : ($article->status ?: 'draft')))
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('articles.index', $websiteParams) }}" class="ui-link"><span aria-hidden="true">←</span> Daftar artikel</a>
        @include('partials.original-page', ['sourceUrl' => $article->source_url])
    </div>
    @include('partials.no-active-websites')
    @if($schedule)
        <div class="ui-panel mb-4 flex flex-wrap items-center justify-between gap-3 p-4">
            <div class="space-y-1 text-sm">
                <p class="font-bold text-sky-950">Dijadwalkan {{ $schedule->publish_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
                @if($schedule->hide_until_publish)
                    <p class="text-slate-600">{{ $schedule->hide_requested_at ? 'Permintaan sembunyikan artikel sudah dikirim ke GitHub.' : 'Menunggu pengiriman permintaan sembunyikan artikel.' }}</p>
                @endif
                @if($schedule->last_error)
                    <p class="text-rose-700" role="status">{{ $schedule->last_error }}</p>
                @endif
            </div>
            <form method="POST" action="{{ route('articles.schedule.destroy', ['article' => $article] + $websiteParams) }}">
                @csrf
                @method('DELETE')
                <button class="btn-secondary" type="submit">Batalkan jadwal</button>
            </form>
        </div>
    @endif
    @if($article->exists && $article->source_url && $article->websites->contains('domain', 'souvenirpernikahan.web.id'))
        <p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">Mengubah teks artikel akan menerbitkan teks dari SAKA sebagai teks biasa; format, tautan, dan gambar di dalam isi artikel lama tidak ikut terbawa. Foto sampul tetap dapat diubah terpisah.</p>
    @endif

    <form method="POST" enctype="multipart/form-data" action="{{ $article->exists ? route('articles.update', ['article' => $article] + $websiteParams) : route('articles.store', $websiteParams) }}" class="ui-form-grid" data-article-editor data-internal-links-url="{{ route('articles.internal-links') }}" data-article-id="{{ $article->id }}" data-published-at="{{ $article->published_at?->toIso8601String() }}" data-fixed-websites="{{ $selectedWebsite ? ($article->exists ? implode(',', $article->websites->modelKeys()) : $selectedWebsite->id) : '' }}">
        @csrf
        @if($article->exists) @method('PUT') @endif
        <input type="hidden" name="structured_article" value="1">
        @if($templateEnabled)<input type="hidden" name="article_template" value="1">@endif

        <section class="ui-panel" aria-labelledby="article-content-heading">
            <div class="ui-panel-header">
                <h2 class="ui-panel-title" id="article-content-heading">Isi artikel</h2>
                <button type="button" class="btn-secondary" data-open-article-preview aria-controls="article-preview" hidden>Pratinjau</button>
            </div>
            <div class="ui-form-card">
                <x-content-field name="title" label="Judul artikel" required>
                    <input class="form-input ui-editor-title ui-article-title" id="title" name="title" value="{{ old('title', $article->title) }}" maxlength="180" required @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
                </x-content-field>
                @if($templateEnabled)
                    @include('articles.template-fields')
                @endif
                <x-content-field name="cover_image" label="Foto sampul" hint="JPG, PNG, atau WebP maksimal 2 MB.">
                    <div class="ui-article-cover-frame mt-2" data-article-photo>
                        <span data-photo-placeholder @if($article->cover_image) hidden @endif>Foto sampul tampil di bawah judul.</span>
                        <img data-photo-image @if($article->cover_image) src="{{ asset('storage/'.$article->cover_image) }}" @else hidden @endif alt="Foto sampul artikel">
                    </div>
                    <input class="form-input" type="file" id="cover_image" name="cover_image" accept="image/jpeg,image/png,image/webp" aria-describedby="cover_image-hint @error('cover_image') cover_image-error @enderror" data-photo-input data-saved-src="{{ $article->cover_image ? asset('storage/'.$article->cover_image) : '' }}">
                </x-content-field>
                @if($templateEnabled)
                    <x-content-field name="article_cover_caption" label="Keterangan foto sampul">
                        <input class="form-input" id="article_cover_caption" name="article_cover_caption" maxlength="300" value="{{ old('article_cover_caption', $template['cover_caption'] ?? '') }}">
                    </x-content-field>
                @endif
                <x-content-field name="excerpt" label="Ringkasan" hint="Cuplikan singkat yang tampil di daftar artikel.">
                    <textarea class="form-input" rows="3" id="excerpt" name="excerpt" maxlength="600" aria-describedby="excerpt-hint @error('excerpt') excerpt-error @enderror">{{ old('excerpt', $article->excerpt) }}</textarea>
                </x-content-field>
                <x-content-field name="content" label="Paragraf pembuka" required>
                    <textarea class="form-input ui-editor-text" rows="5" id="content" name="content" required @error('content') aria-invalid="true" aria-describedby="content-error" @enderror>{{ old('content', $layout['intro']) }}</textarea>
                </x-content-field>
                @if($templateEnabled)
                    <x-content-field name="article_highlights" label="Poin ringkasan" hint="Tulis satu poin per baris.">
                        <textarea class="form-input" id="article_highlights" name="article_highlights" rows="3" maxlength="2200">{{ old('article_highlights', implode("\n", $template['highlights'] ?? [])) }}</textarea>
                    </x-content-field>
                    <x-content-field name="article_with_table" label="Tabel di dalam artikel">
                        <select class="form-input" id="article_with_table" name="article_with_table">
                            <option value="0" @selected($withTable === '0')>Tanpa tabel</option>
                            <option value="1" @selected($withTable === '1')>Pakai tabel</option>
                        </select>
                    </x-content-field>
                @endif

                <div class="ui-article-sections" aria-labelledby="article-sections-heading">
                    <h3 class="ui-panel-title" id="article-sections-heading">Bagian artikel</h3>
                    <p class="mt-1 text-sm text-slate-600">Judul bagian otomatis masuk ke daftar isi.</p>
                    @error('article_blocks')<p role="alert" class="mt-2 text-sm text-rose-800">{{ $message }}</p>@enderror
                    <div class="ui-article-blocks" data-article-blocks>
                        @foreach((array) $blocks as $index => $block)
                            @continue(!is_array($block) || !in_array($block['type'] ?? '', ['heading', 'subheading', 'paragraph', 'image', 'table', 'faq'], true))
                            @php($photo = $block['image'] ?? $block['existing'] ?? null)
                            @include('articles.layout-block', ['block' => $block, 'index' => $index, 'photo' => in_array($photo, $savedPhotos, true) ? $photo : null])
                        @endforeach
                    </div>
                    <div class="ui-article-add-row" data-article-tools hidden>
                        @foreach(['heading' => 'Judul bagian', 'paragraph' => 'Paragraf', 'image' => 'Foto'] + ($templateEnabled ? ['subheading' => 'Subjudul', 'table' => 'Tabel', 'faq' => 'Pertanyaan FAQ'] : []) as $type => $label)
                            <button type="button" class="btn-secondary" data-article-add="{{ $type }}"><span aria-hidden="true">+</span> {{ $label }}</button>
                            <template data-article-template="{{ $type }}">
                                @include('articles.layout-block', ['block' => ['type' => $type], 'index' => '__BLOCK__', 'photo' => null])
                            </template>
                        @endforeach
                    </div>
                </div>
                @if($templateEnabled)
                    <x-content-field name="article_conclusion" label="Kesimpulan">
                        <textarea class="form-input" id="article_conclusion" name="article_conclusion" rows="4" maxlength="6000">{{ old('article_conclusion', $template['conclusion'] ?? '') }}</textarea>
                    </x-content-field>
                    <details class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3" @if($errors->hasAny(['article_cta_title', 'article_cta_description', 'article_cta_label', 'article_cta_url'])) open @endif>
                        <summary class="ui-disclosure">Ajakan bertindak</summary>
                        <div class="mt-3 space-y-3">
                            @foreach(['title' => ['Judul ajakan', 120], 'description' => ['Keterangan', 400], 'label' => ['Teks tombol', 100], 'url' => ['Alamat tujuan', 500]] as $field => [$label, $limit])
                                @php($name = 'article_cta_'.$field)
                                <x-content-field :name="$name" :label="$label">
                                    <input class="form-input" id="{{ $name }}" name="{{ $name }}" type="{{ $field === 'url' ? 'url' : 'text' }}" maxlength="{{ $limit }}" value="{{ old($name, $template['cta'][$field] ?? '') }}">
                                </x-content-field>
                            @endforeach
                        </div>
                    </details>
                @endif

                <label class="ui-article-link-setting">
                    <input type="hidden" name="auto_internal_links" value="0">
                    <input type="checkbox" class="mt-0.5 h-4 w-4 shrink-0 accent-sky-700" name="auto_internal_links" value="1" data-auto-internal-links @checked((bool) old('auto_internal_links', $layout['auto_links'] ?? true))>
                    <span>
                        <span class="block text-sm font-extrabold text-sky-950">Internal link otomatis</span>
                        <span class="mt-1 block text-sm leading-5 text-slate-700">SAKA memilih tautan dari isi artikel dan website yang dipilih.</span>
                    </span>
                </label>

                <details id="article-preview" class="ui-article-preview" data-article-preview hidden>
                    <summary class="ui-disclosure">Pratinjau artikel</summary>
                    <p class="mt-2 text-xs font-semibold text-sky-900" role="status" data-internal-links-status hidden></p>
                    <article class="ui-article-preview-page ui-article-template">
                        <nav class="ui-article-crumbs" aria-label="Navigasi artikel">Beranda <span aria-hidden="true">/</span> Blog <span aria-hidden="true">/</span> <span data-preview-crumb></span></nav>
                        <header>
                            <h2 data-preview-title>Judul artikel</h2>
                            <div class="ui-article-byline">
                                <img data-preview-avatar alt="" hidden>
                                <span data-preview-author hidden></span>
                                <time data-preview-date hidden></time>
                                <span data-preview-reading hidden></span>
                            </div>
                        </header>
                        <figure class="ui-article-figure" data-preview-figure hidden>
                            <img class="ui-article-preview-cover" data-preview-cover alt="Foto sampul artikel" hidden>
                            <figcaption data-preview-cover-caption hidden></figcaption>
                        </figure>
                        <p class="ui-article-preview-lead" data-preview-excerpt hidden></p>
                        <p class="ui-article-copy" data-preview-intro hidden></p>
                        <aside class="ui-article-highlights" data-preview-highlights hidden>
                            <p>Ringkasan</p>
                            <ul></ul>
                        </aside>
                        <nav class="ui-article-contents" data-preview-toc aria-label="Daftar isi" hidden>
                            <p>Daftar Isi Artikel</p>
                            <ol></ol>
                        </nav>
                        <div class="ui-article-preview-body" data-preview-body></div>
                        <div data-preview-footer class="ui-article-preview-body"></div>
                        <nav class="ui-article-contents" data-preview-related aria-label="Baca juga" hidden>
                            <p>Artikel terkait</p>
                            <ul></ul>
                        </nav>
                    </article>
                </details>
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
            <section class="ui-panel ui-form-card ui-editor-publish">
                <h2 class="ui-panel-title">Publikasi</h2>
                <x-content-field name="status" label="Status">
                    <select class="form-input" id="status" name="status">
                        <option value="draft" @selected($publicationStatus === 'draft')>Draft</option>
                        <option value="published" @selected($publicationStatus === 'published')>Publikasi sekarang</option>
                        <option value="scheduled" @selected($publicationStatus === 'scheduled')>Terjadwal</option>
                    </select>
                </x-content-field>
                <x-content-field name="scheduled_at" label="Jadwal terbit (WIB)" hint="Isi tanggal dan jam saat memilih status Terjadwal.">
                    <input class="form-input" id="scheduled_at" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at', $schedule?->publish_at->copy()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" aria-describedby="scheduled_at-hint @error('scheduled_at') scheduled_at-error @enderror">
                </x-content-field>
                <p class="text-xs leading-5 text-slate-600">Artikel yang terbit dengan template lengkap menyertakan metadata JSON-LD dan URL canonical di website tujuan.</p>
            </section>
            @include('partials.content-websites', ['content' => $article])
            <button class="btn-primary w-full" type="submit" @disabled($websites->isEmpty())>{{ $article->exists ? 'Simpan perubahan' : 'Simpan artikel' }}</button>
        </aside>
    </form>
@endsection
