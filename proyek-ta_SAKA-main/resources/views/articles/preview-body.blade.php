@php($layout = $article->editableLayout())
@php($headings = collect($layout['blocks'])->where('type', 'heading'))
@php($template = $layout['template'] ?? null)
@php($faqs = collect($layout['blocks'])->where('type', 'faq'))
@php($linked = \App\Support\ArticleInternalLinks::preview(\App\Support\ArticleInternalLinks::paragraphs($layout), $layout['links'] ?? []))
@php($paragraphIndex = 1)
@php($sectionNumber = 0)
@if($article->excerpt)<p class="ui-article-preview-lead">{{ $article->excerpt }}</p>@endif
@if($layout['intro'] !== '')<p class="ui-article-copy">{{ \App\Support\ArticleInternalLinks::renderParts($linked['parts'][0]) }}</p>@endif
@if(!empty($template['highlights']))
    <aside class="ui-article-highlights">
        <p>Ringkasan</p>
        <ul>@foreach($template['highlights'] as $point)<li>{{ $point }}</li>@endforeach</ul>
    </aside>
@endif
@if($headings->isNotEmpty() || $faqs->isNotEmpty() || !empty($template['conclusion']))
    <nav class="ui-article-contents" aria-label="Daftar isi">
        <p>{{ $template ? 'Daftar Isi Artikel' : 'Daftar isi' }}</p>
        <ol>
            @foreach($headings as $index => $block)
                <li><a href="#bagian-{{ $index + 1 }}">{{ $block['text'] }}</a></li>
            @endforeach
            @if($faqs->isNotEmpty())<li><a href="#pertanyaan">Pertanyaan yang sering ditanyakan</a></li>@endif
            @if(!empty($template['conclusion']))<li><a href="#kesimpulan">Kesimpulan</a></li>@endif
        </ol>
    </nav>
@endif
<div class="ui-article-preview-body">
    @foreach($layout['blocks'] as $index => $block)
        @if($block['type'] === 'heading')
            <h2 id="bagian-{{ $index + 1 }}">{{ $template ? ++$sectionNumber.'. ' : '' }}{{ $block['text'] }}</h2>
        @elseif($block['type'] === 'subheading')
            <h3>{{ $block['text'] }}</h3>
        @elseif($block['type'] === 'image')
            <figure>
                <x-content-photo :path="$block['image']" :alt="$block['caption']" class="ui-content-photo-full" />
                @if($block['caption'] !== '')<figcaption>{{ $block['caption'] }}</figcaption>@endif
            </figure>
        @elseif($block['type'] === 'table')
            <div class="ui-article-table">
                <table>
                    @if($block['caption'])<caption>{{ $block['caption'] }}</caption>@endif
                    <thead><tr>@foreach($block['columns'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
                    <tbody>@foreach($block['rows'] as $row)<tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
        @elseif($block['type'] === 'paragraph')
            <p class="ui-article-copy">{{ \App\Support\ArticleInternalLinks::renderParts($linked['parts'][$paragraphIndex++]) }}</p>
        @endif
    @endforeach
    @if($faqs->isNotEmpty())
        <h2 id="pertanyaan">{{ ++$sectionNumber }}. Pertanyaan yang sering ditanyakan</h2>
        @foreach($faqs as $faq)
            <details class="ui-article-faq"><summary>{{ $faq['text'] }}</summary><p class="ui-article-copy">{{ $faq['answer'] }}</p></details>
        @endforeach
    @endif
    @if(!empty($template['conclusion']))
        <h2 id="kesimpulan">{{ ++$sectionNumber }}. Kesimpulan</h2>
        <p class="ui-article-copy">{{ $template['conclusion'] }}</p>
    @endif
    @if(!empty($template['author']))
        <aside class="ui-article-author">
            @if(!empty($template['author_photo']))<img src="{{ asset('storage/'.$template['author_photo']) }}" alt="">@endif
            <div>
                <strong>Ditulis oleh {{ $template['author'] }}</strong>
                @if(!empty($template['author_bio']))<p>{{ $template['author_bio'] }}</p>@endif
            </div>
        </aside>
    @endif
    @if(!empty($template['cta']))
        <aside class="ui-article-cta">
            @if($template['cta']['title'])<strong>{{ $template['cta']['title'] }}</strong>@endif
            @if($template['cta']['description'])<p>{{ $template['cta']['description'] }}</p>@endif
            <a href="{{ $template['cta']['url'] }}">{{ $template['cta']['label'] }}</a>
        </aside>
    @endif
</div>
@if($linked['related'])
    <nav class="ui-article-contents" aria-label="Baca juga">
        <p>{{ $template ? 'Artikel terkait' : 'Baca juga' }}</p>
        <ul>
            @foreach($linked['related'] as $link)
                <li><a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer">{{ $link['title'] }}</a></li>
            @endforeach
        </ul>
    </nav>
@endif
