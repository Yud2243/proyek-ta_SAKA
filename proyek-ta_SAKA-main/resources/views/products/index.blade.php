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

    <section class="ui-panel ui-list-panel" aria-label="Daftar produk">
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
            <div class="overflow-x-auto">
                <table class="ui-table ui-content-table" role="table">
                    <thead><tr><th scope="col">Produk</th><th scope="col">Harga</th>@unless($selectedWebsite)<th scope="col">Website</th>@endunless<th scope="col">Status</th><th scope="col" class="text-right">Aksi</th></tr></thead>
                    <tbody>
                        @foreach($products as $product)
                            <tr>
                                <td>
                                    <div class="ui-content-photo-row">
                                        <x-content-photo :path="$product->cover_image" placeholder="◫" class="ui-content-photo-list" />
                                        <div class="min-w-0">
                                            <p class="break-words font-bold text-slate-900">{{ $product->name }}</p>
                                            <p class="mt-0.5 text-xs text-slate-600">{{ $product->category ?: 'Tanpa kategori' }} @if($product->sku) · {{ $product->sku }} @endif</p>
                                            @if($sourceCatalogUrl)
                                                @include('partials.original-page', ['sourceUrl' => $product->source_url])
                                            @endif
                                            @if($selectedWebsite?->hasLocalPreview() && $product->status === 'published')
                                                <a href="{{ route('sites.preview', ['site' => $selectedWebsite->slug, 'type' => 'produk', 'slug' => $product->slug]) }}" class="ui-link mt-1">Lihat pratinjau <span aria-hidden="true">↗</span></a>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Harga" class="whitespace-nowrap font-semibold tabular-nums text-slate-800">
                                    @php($showInternalPrice = !$sourceCatalogUrl && $canViewInternalPrice && $product->public_price === null && !$product->public_price_label && $product->price !== null)
                                    <span>
                                        @include('partials.preview-price', ['product' => $product, 'useInternalPrice' => $showInternalPrice])
                                        @if($showInternalPrice)<small class="block text-xs font-medium text-slate-500">Harga internal</small>@endif
                                    </span>
                                </td>
                                @unless($selectedWebsite)
                                    <td data-label="Website" class="text-slate-700"><span>{{ $product->websites->pluck('name')->join(', ') ?: '—' }}</span></td>
                                @endunless
                                <td data-label="Status">
                                    <span class="ui-pill {{ $product->status === 'published' ? 'ui-pill-active' : 'ui-pill-draft' }}"><span class="ui-dot" aria-hidden="true"></span>{{ $product->status === 'published' ? 'Publikasi' : 'Draft' }}</span>
                                </td>
                                <td data-label="Aksi" class="text-right">@include('partials.content-actions', ['item' => $product, 'resource' => 'products', 'parameter' => 'product', 'label' => 'produk'])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $products->onEachSide(1)->links('partials.content-pagination') }}
        @endif
    </section>
@endsection
