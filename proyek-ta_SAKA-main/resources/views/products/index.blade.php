@extends('layouts.app')

@section('title', 'Katalog produk')
@section('heading-image', asset('images/catalog-background.webp'))

@push('page-scripts')
    @vite('resources/js/content-photos.jsx')
@endpush

@section('content')
    @php($websiteParams = $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
    @include('partials.content-toolbar', ['resource' => 'products', 'addLabel' => 'Tambah produk', 'canCreate' => $canCreateProduct])

    @if($sourceCatalogUrl)
        <nav class="mb-4 flex flex-wrap items-center gap-4" aria-label="Tautan katalog">
            <a href="{{ $sourceCatalogUrl }}" target="_blank" rel="noopener noreferrer" class="ui-link">Lihat katalog website ↗</a>
            @if($selectedWebsite->servicePage() && auth()->user()->hasWebsitePermission($selectedWebsite, 'read_service'))
                <a href="{{ route('sites.services.index', ['site' => $selectedWebsite]) }}" class="ui-link">Kelola layanan ↗</a>
            @endif
        </nav>
    @endif

    <section aria-label="Daftar produk">
        @if($products->isEmpty())
            <div class="ui-panel px-5 py-12 text-center">
                @if($sourceCatalogUrl)
                    <p class="text-base font-extrabold text-slate-900">Katalog website belum dimuat ke SAKA.</p>
                @else
                    <p class="text-base font-extrabold text-slate-900">Belum ada produk</p>
                    <p class="mt-2 text-sm text-slate-600">Klik Tambah produk untuk mengisi katalog.</p>
                @endif
            </div>
        @else
            <div class="ui-catalog-layout">
                <ul class="ui-catalog-gallery" role="list">
                    @foreach($products as $product)
                        <li class="ui-catalog-card">
                            <x-content-photo :path="$product->cover_image" placeholder="◫" class="ui-catalog-card-cover" />
                            <div class="flex-1 space-y-2 px-4 pb-3 pt-4">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-600">
                                    <span class="ui-pill {{ $product->status === 'published' ? 'ui-pill-active' : 'ui-pill-draft' }}"><span class="ui-dot" aria-hidden="true"></span>{{ $product->status === 'published' ? 'Publikasi' : 'Draft' }}</span>
                                    <span class="min-w-0 break-words">{{ $product->category ?: 'Tanpa kategori' }} @if($product->sku) · {{ $product->sku }} @endif</span>
                                </div>
                                <h2 class="break-words text-lg font-extrabold leading-snug text-slate-950">{{ $product->name }}</h2>
                                @php($showInternalPrice = !$sourceCatalogUrl && $canViewInternalPrice && $product->public_price === null && !$product->public_price_label && $product->price !== null)
                                @php($hasNumericPrice = $showInternalPrice || $product->public_price !== null)
                                <div class="break-words">
                                    <p @class(['font-bold tabular-nums text-slate-900' => $hasNumericPrice, 'text-sm font-medium text-slate-600' => !$hasNumericPrice])>
                                        @include('partials.preview-price', ['product' => $product, 'useInternalPrice' => $showInternalPrice])
                                    </p>
                                    @if($showInternalPrice)<p class="text-xs text-slate-600">Harga internal</p>@endif
                                </div>
                                @unless($selectedWebsite)
                                    <p class="break-words text-xs text-slate-600">{{ $product->websites->pluck('name')->join(', ') ?: '—' }}</p>
                                @endunless
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-sky-100 px-4 py-2.5">
                                @if($sourceCatalogUrl)
                                    @include('partials.original-page', ['sourceUrl' => $product->source_url])
                                @endif
                                @if($selectedWebsite?->hasLocalPreview() && $product->status === 'published')
                                    <a href="{{ route('sites.preview', ['site' => $selectedWebsite->slug, 'type' => 'produk', 'slug' => $product->slug]) }}" class="ui-link">Lihat pratinjau <span aria-hidden="true">↗</span></a>
                                @endif
                                @include('partials.content-actions', ['item' => $product, 'resource' => 'products', 'parameter' => 'product', 'label' => 'produk'])
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="ui-catalog-scroll-blur" data-catalog-scroll-blur></div>
            </div>
            {{ $products->onEachSide(1)->links('partials.content-pagination') }}
        @endif
    </section>
@endsection
