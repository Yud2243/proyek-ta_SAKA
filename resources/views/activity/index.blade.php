@extends('layouts.app')

@section('title', 'Riwayat aktivitas')

@section('content')
    <form method="GET" class="ui-panel ui-form-card mb-5">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="form-label" for="activity-website">Website</label>
                <select class="form-input" name="website_id" id="activity-website">
                    <option value="">Semua website</option>
                    @foreach($websites as $website)
                        <option value="{{ $website->id }}" @selected(($filters['website_id'] ?? null) == $website->id)>{{ $website->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="activity-action">Aksi</label>
                <input class="form-input" name="action" id="activity-action" value="{{ $filters['action'] ?? '' }}" placeholder="update">
            </div>
            <div>
                <label class="form-label" for="activity-from">Dari tanggal</label>
                <input class="form-input" name="from" id="activity-from" type="date" value="{{ $filters['from'] ?? '' }}">
            </div>
            <div>
                <label class="form-label" for="activity-until">Sampai tanggal</label>
                <input class="form-input" name="until" id="activity-until" type="date" value="{{ $filters['until'] ?? '' }}">
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button class="btn-primary">Terapkan filter</button>
            <a class="btn-secondary" href="{{ route('activity.export', array_filter($filters)) }}">Unduh CSV</a>
        </div>
    </form>
    <section class="ui-panel divide-y divide-slate-100" aria-label="Aktivitas">
        @forelse($activity as $event)
            <article class="p-4 sm:p-5">
                <p class="break-words font-bold">{{ $event->description }}</p>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $event->user?->name ?? 'Sistem' }} · {{ $event->website?->name ?? 'Umum' }} ·
                    <time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->format('d/m/Y H:i') }}</time>
                </p>
                @if($event->before_values || $event->after_values)
                    <details class="mt-2">
                        <summary class="ui-disclosure">Nilai sebelum dan sesudah</summary>
                        <div class="grid gap-2 pt-2 sm:grid-cols-2">
                            <pre class="overflow-x-auto rounded-lg bg-slate-50 p-3 text-xs">{{ json_encode($event->before_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                            <pre class="overflow-x-auto rounded-lg bg-slate-50 p-3 text-xs">{{ json_encode($event->after_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                        </div>
                    </details>
                @endif
            </article>
        @empty
            <p class="p-5 text-sm text-slate-600">Tidak ada aktivitas untuk filter ini.</p>
        @endforelse
    </section>
    @if($activity->hasPages())<div class="mt-5">{{ $activity->links() }}</div>@endif
@endsection
