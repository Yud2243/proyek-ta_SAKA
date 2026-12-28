@extends('layouts.app')

@section('title', 'Artikel')

@push('page-scripts')
    @vite('resources/js/content-photos.jsx')
@endpush

@section('content')
    @php($websiteParams = $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
    @include('partials.content-toolbar', ['resource' => 'articles', 'addLabel' => 'Tambah artikel', 'canCreate' => $canCreateArticle])

    <section aria-label="Daftar artikel">
        @if($articles->isEmpty())
            <div class="ui-panel px-5 py-12 text-center">
                <p class="text-base font-extrabold text-slate-900">Belum ada artikel</p>
                <p class="mt-2 text-sm text-slate-600">Klik Tambah artikel untuk mulai menulis.</p>
            </div>
        @else
            <ul class="ui-article-gallery" role="list">
                @foreach($articles as $article)
                    @php($schedule = $article->publicationSchedule)
                    <li class="ui-article-card">
                        <x-content-photo :path="$article->cover_image" placeholder="▤" class="ui-article-card-cover" />
                        <div class="flex-1 space-y-2 px-4 pb-3 pt-4">
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-600">
                                <span class="ui-pill {{ $schedule ? 'bg-amber-50 text-amber-900' : ($article->status === 'published' ? 'ui-pill-active' : 'ui-pill-draft') }}">
                                    <span class="ui-dot" aria-hidden="true"></span>
                                    {{ $schedule ? ($schedule->last_error ? 'Publikasi tertunda' : 'Terjadwal') : ($article->status === 'published' ? 'Publikasi' : 'Draft') }}
                                </span>
                                @if($article->category)<span>{{ $article->category }}</span>@endif
                                @if($schedule)
                                    <time datetime="{{ $schedule->publish_at->toIso8601String() }}">{{ $schedule->publish_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</time>
                                @elseif($article->published_at)
                                    @php($publishedAt = $article->published_at->copy()->setTimezone('Asia/Jakarta')->locale('id'))
                                    <time datetime="{{ $publishedAt->toDateString() }}">{{ $publishedAt->translatedFormat('j F Y') }}</time>
                                @endif
                            </div>
                            <h2 class="break-words text-lg font-extrabold leading-snug text-slate-950">{{ $article->title }}</h2>
                            @unless($selectedWebsite)
                                <p class="break-words text-xs text-slate-600">{{ $article->websites->pluck('name')->join(', ') ?: '—' }}</p>
                            @endunless
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-sky-100 px-4 py-2.5">
                            @if($selectedWebsite?->hasLocalPreview() && $article->status === 'published' && !$article->published_at?->isFuture() && !$schedule?->hide_until_publish)
                                <a href="{{ route('sites.preview', ['site' => $selectedWebsite->slug, 'type' => 'artikel', 'slug' => $article->slug]) }}" class="ui-link">Lihat pratinjau <span aria-hidden="true">↗</span></a>
                            @endif
                            @include('partials.content-actions', ['item' => $article, 'resource' => 'articles', 'parameter' => 'article', 'label' => 'artikel'])
                        </div>
                    </li>
                @endforeach
            </ul>
            {{ $articles->onEachSide(1)->links('partials.content-pagination') }}
        @endif
    </section>
@endsection
