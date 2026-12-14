@extends('layouts.app')

@section('title', $site->name)
@section('custom-heading', 'true')

@section('content')
    <a href="{{ route('dashboard') }}" class="ui-link mb-4"><span aria-hidden="true">←</span> Pilih website lain</a>

    <section class="ui-hero">
        <div class="flex flex-wrap items-center gap-4">
            <span class="ui-monogram !h-14 !w-14 !bg-white/80 !text-xl !text-sky-900" aria-hidden="true">{{ mb_substr($site->name, 0, 1) }}</span>
            <div class="min-w-0 flex-1">
                <h1 class="break-words text-2xl font-extrabold tracking-tight sm:text-4xl">{{ $site->name }}</h1>
                <p class="mt-2 break-words text-sm text-sky-900">{{ $site->domain }}</p>
            </div>
            <span class="ui-pill {{ $site->is_active ? 'ui-pill-active' : '' }}"><span class="ui-dot" aria-hidden="true"></span>{{ $site->is_active ? 'Aktif' : 'Nonaktif' }}</span>
        </div>
    </section>

    <div class="mt-5 grid gap-3 md:grid-cols-3" aria-label="Aksi website">
        @if($site->is_active)
            <a href="{{ route('products.index', ['website' => $site->id]) }}" class="ui-site-action ui-site-action-primary">
                <span class="ui-monogram" aria-hidden="true">◫</span>
                <span class="flex-1">
                    <span class="block font-extrabold text-slate-900">Kelola Katalog Produk</span>
                    <span class="mt-1.5 block text-sm leading-5 text-slate-600">Tambah produk atau ubah harga, deskripsi, dan foto.</span>
                </span>
                <span class="font-bold text-sky-700" aria-hidden="true">→</span>
            </a>
            <a href="{{ route('articles.index', ['website' => $site->id]) }}" class="ui-site-action ui-site-action-primary">
                <span class="ui-monogram" aria-hidden="true">▤</span>
                <span class="flex-1">
                    <span class="block font-extrabold text-slate-900">Kelola Artikel</span>
                    <span class="mt-1.5 block text-sm leading-5 text-slate-600">Tulis artikel, simpan draft, atau atur jadwal terbit.</span>
                </span>
                <span class="font-bold text-sky-700" aria-hidden="true">→</span>
            </a>
            @if($site->servicePage() && auth()->user()->hasWebsitePermission($site, 'read_service'))
                <a href="{{ route('sites.services.index', ['site' => $site]) }}" class="ui-site-action ui-site-action-primary">
                    <span class="ui-monogram" aria-hidden="true">▦</span>
                    <span class="flex-1">
                        <span class="block font-extrabold text-slate-900">Kelola Layanan</span>
                        <span class="mt-1.5 block text-sm leading-5 text-slate-600">Tambah layanan untuk halaman Layanan.</span>
                    </span>
                    <span class="font-bold text-sky-700" aria-hidden="true">→</span>
                </a>
            @endif
        @endif
        @if($publicUrl)
            <a href="{{ $publicUrl }}" target="_blank" rel="noopener noreferrer" class="ui-site-action">
                <span class="ui-monogram !bg-slate-100 !text-slate-700" aria-hidden="true">↗</span>
                <span class="flex-1">
                    <span class="block font-extrabold text-slate-900">Lihat Website Publik</span>
                    <span class="mt-1.5 block text-sm leading-5 text-slate-600">Buka situs publik di tab baru.</span>
                </span>
            </a>
        @endif
    </div>

    @if($site->hasLocalPreview())
        <div class="mt-5 flex flex-wrap items-center gap-3">
            <a href="{{ route('sites.preview', ['site' => $site->slug]) }}" class="btn-primary">Pratinjau lokal <span aria-hidden="true">↗</span></a>
            <p class="text-sm text-slate-600">Lihat produk dan artikel yang sudah dipublikasikan dari dashboard ini.</p>
        </div>
    @endif

    @unless($site->is_active)
        <p class="mt-4 text-sm text-slate-600">Pengelolaan produk dan artikel tersedia saat website aktif.</p>
    @endunless
@endsection
