@php($layout = $article->editableLayout())
@php($headings = collect($layout['blocks'])->where('type', 'heading'))
@php($linked = \App\Support\ArticleInternalLinks::preview(\App\Support\ArticleInternalLinks::paragraphs($layout), $layout['links'] ?? []))
@php($paragraphIndex = 1)
@if($article->excerpt)<p class="ui-article-preview-lead">{{ $article->excerpt }}</p>@endif
@if($layout['intro'] !== '')<p class="ui-article-copy">{{ \App\Support\ArticleInternalLinks::renderParts($linked['parts'][0]) }}</p>@endif
@if($headings->isNotEmpty())
    <nav class="ui-article-contents" aria-label="Daftar isi">
        <p>Daftar isi</p>
        <ol>
            @foreach($headings as $index => $block)
                <li><a href="#bagian-{{ $index + 1 }}">{{ $block['text'] }}</a></li>
            @endforeach
        </ol>
    </nav>
@endif
<div class="ui-article-preview-body">
    @foreach($layout['blocks'] as $index => $block)
        @if($block['type'] === 'heading')
            <h2 id="bagian-{{ $index + 1 }}">{{ $block['text'] }}</h2>
        @elseif($block['type'] === 'image')
            <figure>
                <x-content-photo :path="$block['image']" :alt="$block['caption']" class="ui-content-photo-full" />
                @if($block['caption'] !== '')<figcaption>{{ $block['caption'] }}</figcaption>@endif
            </figure>
        @else
            <p class="ui-article-copy">{{ \App\Support\ArticleInternalLinks::renderParts($linked['parts'][$paragraphIndex++]) }}</p>
        @endif
    @endforeach
</div>
@if($linked['related'])
    <nav class="ui-article-contents" aria-label="Baca juga">
        <p>Baca juga</p>
        <ul>
            @foreach($linked['related'] as $link)
                <li><a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer">{{ $link['title'] }}</a></li>
            @endforeach
        </ul>
    </nav>
@endif
