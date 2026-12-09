@extends('layouts.app')

@section('title', 'Dashboard')   
@section('custom-heading', 'true')

@section('content') 
    <section class="ui-hero md:flex md:items-end md:justify-between md:gap-8">
        <div class="min-w-0">
            <h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">Pilih website</h1>
            <p class="mt-3 max-w-lg text-sm leading-6 text-indigo-100 sm:text-base">Buka situs atau kelola produk dan artikel dari website yang kamu pilih.</p>
        </div>
        <dl class="ui-hero-stats md:mt-0 md:shrink-0 md:border-l md:border-t-0 md:pl-6 md:pt-0">
            <div><dd>{{ $websites->count() }}</dd><dt>Website</dt></div>
            <div><dd>{{ $products }}</dd><dt>Produk</dt></div>
            <div><dd>{{ $articles }}</dd><dt>Artikel</dt></div>
        </dl>
    </section>

    <div class="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_19rem]">
        <section class="ui-panel" aria-labelledby="website-list-title" data-site-directory>
            <div class="ui-panel-header">
                <h2 class="ui-panel-title" id="website-list-title">Daftar website</h2>
                @if(auth()->user()->isSuperAdmin())
                    <a class="ui-link" href="{{ route('websites.index') }}">Kelola daftar <span aria-hidden="true">↗</span></a>
                @endif
            </div>
            <div class="p-4 sm:p-5">
                @if($websites->isNotEmpty())
                    <div class="mb-4" data-site-search hidden>
                        <label class="form-label" for="site-search">Cari website</label>
                        <input class="form-input" type="search" id="site-search" placeholder="Nama atau domain website">
                    </div>
                    <p role="status" class="mb-3 text-sm text-slate-600" data-site-no-results hidden>Website tidak ditemukan.</p>
                @endif
                <ul class="space-y-3">
                    @forelse($websites as $website)
                        <li data-site-entry>
                            <a href="{{ route('sites.show', ['site' => $website->slug]) }}" class="ui-site-row">
                                <span class="ui-monogram" aria-hidden="true">{{ mb_substr($website->name, 0, 1) }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block break-words text-sm font-extrabold text-slate-900 sm:text-base">{{ $website->name }}</span>
                                    <span class="mt-0.5 block break-words text-xs text-slate-600" data-site-domain>{{ $website->domain }}</span>
                                </span>
                                <span class="ui-pill {{ $website->is_active ? 'ui-pill-active' : '' }}"><span class="ui-dot" aria-hidden="true"></span>{{ $website->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                <span class="hidden shrink-0 font-bold text-indigo-700 sm:inline" aria-hidden="true">→</span>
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
            </div>
        </section>

        <section class="ui-panel" aria-labelledby="activity-title">
            <div class="ui-panel-header">
                <h2 class="ui-panel-title" id="activity-title">Aktivitas terbaru</h2>
                @if($canViewActivity)
                    <a class="ui-link" href="{{ route('activity.index') }}">Lihat riwayat</a>
                @endif
            </div>
            <ul class="divide-y divide-slate-100 px-5">
                @forelse($activities as $activity)
                    <li class="flex gap-3 py-3.5">
                        <span class="ui-dot mt-2 shrink-0 text-indigo-500" aria-hidden="true"></span>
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
