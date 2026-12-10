@extends('layouts.app')

@section('title', 'Artikel')

@section('content')
    @php($websiteParams = $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
    @include('partials.content-toolbar', ['resource' => 'articles', 'addLabel' => 'Tambah artikel', 'canCreate' => $canCreateArticle])

    <section class="ui-panel" aria-label="Daftar artikel">
        @if($articles->isEmpty())
            <div class="px-5 py-12 text-center">
                <p class="text-base font-extrabold text-slate-900">Belum ada artikel</p>
                <p class="mt-2 text-sm text-slate-600">Klik Tambah artikel untuk mulai menulis.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="ui-table ui-content-table" role="table">
                    <thead><tr><th scope="col">Artikel</th>@unless($selectedWebsite)<th scope="col">Website</th>@endunless<th scope="col">Status</th><th scope="col" class="text-right">Aksi</th></tr></thead>
                    <tbody>
                        @foreach($articles as $article)
                            <tr>
                                <td>
                                    <div class="flex min-w-0 items-center gap-3">
                                        @if($article->cover_image)
                                            <img src="{{ asset('storage/'.$article->cover_image) }}" alt="" loading="lazy" class="h-11 w-11 shrink-0 rounded-lg object-cover">
                                        @else
                                            <span class="ui-monogram" aria-hidden="true">▤</span>
                                        @endif
                                        <div class="min-w-0">
                                            <p class="break-words font-bold text-slate-900">{{ $article->title }}</p>
                                            <p class="mt-0.5 text-xs text-slate-600">{{ $article->category ?: 'Tanpa kategori' }} · {{ $article->published_at?->translatedFormat('j M Y') ?: 'Belum diterbitkan' }}</p>
                                            @if($selectedWebsite?->hasLocalPreview() && $article->status === 'published' && !$article->published_at?->isFuture())
                                                <a href="{{ route('sites.preview', ['site' => $selectedWebsite->slug, 'type' => 'artikel', 'slug' => $article->slug]) }}" class="ui-link mt-1">Lihat pratinjau <span aria-hidden="true">↗</span></a>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                @unless($selectedWebsite)
                                    <td data-label="Website" class="text-slate-700"><span>{{ $article->websites->pluck('name')->join(', ') ?: '—' }}</span></td>
                                @endunless
                                <td data-label="Status">
                                    <span class="ui-pill {{ $article->status === 'published' ? 'ui-pill-active' : 'ui-pill-draft' }}"><span class="ui-dot" aria-hidden="true"></span>{{ $article->status === 'published' ? 'Publikasi' : 'Draft' }}</span>
                                </td>
                                <td data-label="Aksi" class="text-right">@include('partials.content-actions', ['item' => $article, 'resource' => 'articles', 'parameter' => 'article', 'label' => 'artikel'])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($articles->hasPages())<div class="border-t border-slate-100 px-5 py-4">{{ $articles->links() }}</div>@endif
        @endif
    </section>
@endsection
