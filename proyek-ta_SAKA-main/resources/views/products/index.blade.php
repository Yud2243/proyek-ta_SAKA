@extends('layouts.app')

@section('title', 'Katalog produk')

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

    <section class="ui-panel ui-list-panel ui-catalog-panel" aria-label="Daftar produk">
        @if($products->isEmpty())
            <div class="px-5 py-12 text-center">
                @if($sourceCatalogUrl)
                    <p class="text-base font-extrabold text-slate-900">Katalog website belum dimuat ke SAKA.</p>
                @else
                    <p class="text-base font-extrabold text-slate-900">Belum ada produk</p>
                    <p class="mt-2 text-sm text-slate-600">Klik Tambah produk untuk mengisi katalog.</p>
                @endif
            </div>
        @else
            <div class="ui-catalog-layout">
                <table @class(['ui-table ui-catalog-table', 'ui-catalog-table-scoped' => $selectedWebsite]) role="table">
                    <colgroup>
                        <col>
                        <col class="ui-catalog-col-price">
                        @unless($selectedWebsite)<col class="ui-catalog-col-website">@endunless
                        <col class="ui-catalog-col-status">
                        <col class="ui-catalog-col-actions">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">Produk</th>
                            <th scope="col">Harga</th>
                            @unless($selectedWebsite)<th scope="col">Website</th>@endunless
                            <th scope="col">Status</th>
                            <th scope="col" class="ui-catalog-actions">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($products as $product)
                            <tr>
                                <th scope="row" class="ui-catalog-product-cell">
                                    <div class="ui-catalog-product">
                                        <x-content-photo :path="$product->cover_image" placeholder="◫" class="ui-content-photo-list" />
                                        <div class="min-w-0">
                                            <p class="ui-catalog-product-name">{{ $product->name }}</p>
                                            <p class="ui-catalog-product-meta">{{ $product->category ?: 'Tanpa kategori' }} @if($product->sku) · {{ $product->sku }} @endif</p>
                                            @if($sourceCatalogUrl)
                                                @include('partials.original-page', ['sourceUrl' => $product->source_url])
                                            @endif
                                            @if($selectedWebsite?->hasLocalPreview() && $product->status === 'published')
                                                <a href="{{ route('sites.preview', ['site' => $selectedWebsite->slug, 'type' => 'produk', 'slug' => $product->slug]) }}" class="ui-link mt-1">Lihat pratinjau <span aria-hidden="true">↗</span></a>
                                            @endif
                                        </div>
                                    </div>
                                </th>
                                <td data-label="Harga" class="ui-catalog-price">
                                    @php($showInternalPrice = !$sourceCatalogUrl && $canViewInternalPrice && $product->public_price === null && !$product->public_price_label && $product->price !== null)
                                    @php($hasNumericPrice = $showInternalPrice || $product->public_price !== null)
                                    <span @class(['ui-catalog-price-value', 'ui-catalog-price-note' => !$hasNumericPrice])>
                                        @include('partials.preview-price', ['product' => $product, 'useInternalPrice' => $showInternalPrice])
                                    </span>
                                    @if($showInternalPrice)<small class="ui-catalog-product-meta">Harga internal</small>@endif
                                </td>
                                @unless($selectedWebsite)
                                    <td data-label="Website" class="ui-catalog-website">{{ $product->websites->pluck('name')->join(', ') ?: '—' }}</td>
                                @endunless
                                <td class="ui-catalog-status">
                                    <span class="ui-pill {{ $product->status === 'published' ? 'ui-pill-active' : 'ui-pill-draft' }}"><span class="ui-dot" aria-hidden="true"></span>{{ $product->status === 'published' ? 'Publikasi' : 'Draft' }}</span>
                                </td>
                                <td class="ui-catalog-actions">@include('partials.content-actions', ['item' => $product, 'resource' => 'products', 'parameter' => 'product', 'label' => 'produk'])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="ui-catalog-scroll-blur" data-catalog-scroll-blur></div>
            </div>
            {{ $products->onEachSide(1)->links('partials.content-pagination') }}
        @endif
    </section>
@endsection
