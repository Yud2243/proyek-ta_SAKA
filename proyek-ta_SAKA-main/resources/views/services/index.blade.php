@extends('layouts.app')

@section('title', 'Layanan '.$site->name)

@section('content')
    <div class="ui-content-toolbar">
        <div class="flex flex-wrap items-center gap-4">
            <a href="{{ route('sites.show', ['site' => $site]) }}" class="ui-link">← {{ $site->name }}</a>
            <a href="https://{{ $site->domain }}/layanan" target="_blank" rel="noopener noreferrer" class="ui-link">Lihat halaman Layanan ↗</a>
        </div>
        @if($canCreate)
            <a href="{{ route('sites.services.create', ['site' => $site]) }}" class="btn-primary ui-content-add">Tambah layanan</a>
        @endif
    </div>

    <section class="ui-panel ui-list-panel" aria-label="Daftar layanan SAKA">
        <ul class="divide-y divide-sky-100">
            @forelse($services as $service)
                <li class="flex flex-wrap items-start justify-between gap-4 p-5">
                    <div class="min-w-0 flex-1">
                        <h2 class="break-words font-extrabold text-slate-900">{{ $service->name }}</h2>
                        <p class="mt-1 break-words text-sm text-slate-600">{{ \Illuminate\Support\Str::limit($service->description, 180) }}</p>
                        @if($service->status === 'published')
                            <a href="https://{{ $site->domain }}/layanan#layanan-saka-{{ $service->slug }}" target="_blank" rel="noopener noreferrer" class="ui-link mt-2">Buka layanan ↗</a>
                        @endif
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="ui-pill {{ $service->status === 'published' ? 'ui-pill-active' : 'ui-pill-draft' }}">{{ $service->status === 'published' ? 'Publikasi' : 'Draft' }}</span>
                        @if($canEdit && ($service->status === 'draft' || $canPublish))
                            <a href="{{ route('sites.services.edit', ['site' => $site, 'service' => $service]) }}" class="btn-secondary">Edit</a>
                        @endif
                    </div>
                </li>
            @empty
                <li class="p-8 text-center text-sm text-slate-600">Belum ada layanan yang dibuat dari SAKA.</li>
            @endforelse
        </ul>
        {{ $services->onEachSide(1)->links('partials.content-pagination') }}
    </section>
@endsection
