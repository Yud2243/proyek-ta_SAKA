@extends('layouts.app')

@section('title', 'Dashboard')
@section('custom-heading', 'true')

@push('page-scripts')
    @vite('resources/js/dashboard-photos.jsx')
@endpush

@section('content')
    @php($featuredWebsite = $websites->first(fn ($website) => isset($coverUrls[$website->id])))
    <section class="ui-dashboard-hero">
        <div class="min-w-0">
            <h1>Kelola website</h1>
            <p>Pilih website untuk membuka katalog produk, menulis artikel, dan melihat aktivitas terbaru.</p>
            <a href="#website-list-title" class="ui-dashboard-jump">Pilih website <span aria-hidden="true">↓</span></a>
        </div>
        <div class="ui-dashboard-visual" aria-hidden="true">
            <span class="ui-dashboard-orbit"></span>
            <span class="ui-dashboard-visual-frame">
                @if($featuredWebsite)
                    <img src="{{ $coverUrls[$featuredWebsite->id] }}" alt="" width="336" height="168" data-dashboard-cover>
                @endif
            </span>
            <span class="ui-dashboard-visual-badge">▦</span>
            <span class="ui-dashboard-visual-spark">✦</span>
        </div>
    </section>

    <dl class="ui-dashboard-summary" aria-label="Ringkasan konten">
        @foreach([['Website', $websites->count(), '▦'], ['Produk', $products, '◫'], ['Artikel', $articles, '▤']] as [$label, $total, $icon])
            <div class="ui-dashboard-stat">
                <dt><span aria-hidden="true" class="ui-stat-icon">{{ $icon }}</span>{{ $label }}</dt>
                <dd>{{ number_format($total, 0, ',', '.') }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="ui-dashboard-columns">
        <section class="min-w-0" aria-labelledby="website-list-title" data-site-directory>
            <div class="ui-dashboard-directory-header">
                <h2 class="ui-panel-title" id="website-list-title">Daftar website</h2>
                <div class="flex flex-wrap items-center gap-3">
                    @if(auth()->user()->isSuperAdmin())
                        <a class="ui-link" href="{{ route('websites.index') }}">Kelola daftar <span aria-hidden="true">↗</span></a>
                    @endif
                    @if($websites->count() > 1)
                        <div class="ui-dashboard-site-controls" data-site-controls hidden>
                            <button type="button" aria-label="Website sebelumnya" aria-controls="website-cards" data-site-previous><span aria-hidden="true">←</span></button>
                            <button type="button" aria-label="Website berikutnya" aria-controls="website-cards" data-site-next><span aria-hidden="true">→</span></button>
                        </div>
                    @endif
                </div>
            </div>
                @if($websites->count() > 4)
                    <div class="ui-dashboard-search" data-site-search hidden>
                        <label class="sr-only" for="site-search">Cari website</label>
                        <span aria-hidden="true">⌕</span>
                        <input class="form-input" type="search" id="site-search" placeholder="Cari nama atau domain website">
                    </div>
                    <p role="status" class="mb-3 text-sm text-slate-600" data-site-no-results hidden>Website tidak ditemukan.</p>
                @endif
                <ul class="ui-dashboard-sites" id="website-cards" data-site-track>
                    @forelse($websites as $website)
                        <li data-site-entry>
                            <a href="{{ route('sites.show', ['site' => $website->slug]) }}" class="ui-dashboard-site">
                                <div class="ui-site-cover" aria-hidden="true">
                                    @if(isset($coverUrls[$website->id]))
                                        <img src="{{ $coverUrls[$website->id] }}" alt="" loading="lazy" width="420" height="150" data-dashboard-cover>
                                        <div data-dashboard-cover-blur></div>
                                    @endif
                                    <span class="ui-site-symbol">{{ mb_substr($website->name, 0, 1) }}</span>
                                    <span class="ui-site-open">↗</span>
                                </div>
                                <span class="ui-site-content">
                                    <span class="ui-site-name">{{ $website->name }}</span>
                                    <span class="ui-site-domain" data-site-domain>{{ $website->domain }}</span>
                                    <span class="ui-pill {{ $website->is_active ? 'ui-pill-active' : '' }}"><span class="ui-dot" aria-hidden="true"></span>{{ $website->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                </span>
                                <span class="ui-site-metrics">
                                    <span><strong>{{ number_format($website->products_count, 0, ',', '.') }}</strong> produk</span>
                                    <span><strong>{{ number_format($website->articles_count, 0, ',', '.') }}</strong> artikel</span>
                                </span>
                            </a>
                        </li>
                    @empty
                        <li class="rounded-xl border border-dashed border-slate-300 p-6 text-center">
                            <p class="text-sm font-bold text-slate-900">Belum ada website yang dapat diakses.</p>
                            @if(auth()->user()->isSuperAdmin())
                                <a class="ui-link mt-3" href="{{ route('websites.create') }}">Tambah website</a>
                            @else
                                <p class="mt-2 text-sm text-slate-600">Minta Super Admin memberikan akses website.</p>
                            @endif
                        </li>
                    @endforelse
                </ul>
        </section>

        <section class="ui-panel ui-dashboard-activity" aria-labelledby="activity-title">
            <div class="ui-panel-header"><h2 class="ui-panel-title" id="activity-title">Aktivitas terbaru</h2></div>
            <ul class="px-5 py-2">
                @forelse($activities as $activity)
                    <li class="ui-dashboard-event">
                        <span class="ui-event-dot" aria-hidden="true">{{ match ($activity->action) { 'create' => '+', 'delete' => '−', 'update' => '↗', default => '·' } }}</span>
                        <div class="min-w-0">
                            <p class="break-words text-sm font-semibold text-slate-800">{{ $activity->description }}</p>
                            <p class="mt-1 break-words text-xs text-slate-600">
                                {{ $activity->user?->name ?? 'Sistem' }} <span aria-hidden="true">·</span>
                                <time datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->locale('id')->diffForHumans() }}</time>
                            </p>
                        </div>
                    </li>
                @empty
                    <li class="py-6 text-sm text-slate-600">Belum ada aktivitas.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
