@php($template = $item->editableLayout()['template'])
@php($date = $item->published_at?->copy()->setTimezone('Asia/Jakarta')->locale('id'))
<article class="ui-article-template ui-article-preview-page mx-auto">
    <nav class="ui-article-crumbs" aria-label="Navigasi artikel">
        <a href="{{ route('sites.preview', $siteRoute) }}">Beranda</a> <span aria-hidden="true">/</span>
        <a href="{{ route('sites.preview', $siteRoute + ['type' => 'artikel']) }}">Blog</a> <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $item->title }}</span>
    </nav>
    <header>
        <h1>{{ $item->title }}</h1>
        <div class="ui-article-byline">
            @if(!empty($template['author_photo']))<img src="{{ asset('storage/'.$template['author_photo']) }}" alt="">@endif
            @if(!empty($template['author']))<span>Penulis {{ $template['author'] }}</span>@endif
            @if($date)<time datetime="{{ $date->toIso8601String() }}">Dipublikasikan {{ $date->translatedFormat('j F Y') }}</time>@endif
            <span>Waktu baca {{ max(1, (int) ceil(preg_match_all('/\S+/u', $item->content) / 200)) }} menit</span>
        </div>
    </header>
    @if($item->cover_image)
        <figure class="ui-article-figure">
            <x-content-photo :path="$item->cover_image" :alt="($template['cover_caption'] ?? '') ?: $item->title" class="ui-content-photo-full" loading="eager" />
            @if(!empty($template['cover_caption']))<figcaption>{{ $template['cover_caption'] }}</figcaption>@endif
        </figure>
    @endif
    @include('articles.preview-body', ['article' => $item])
</article>
