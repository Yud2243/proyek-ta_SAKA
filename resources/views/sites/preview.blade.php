@php
    $siteRoute = ['site' => $site->slug];
    $type = $showArticles ? 'artikel' : 'produk';
    $heading = $item ? ($showArticles ? $item->title : $item->name) : ($showArticles ? 'Artikel' : 'Katalog souvenir');
    $articleMetadata = $showArticles && $item ? $item->publicMetadata() : [];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $heading }} · {{ $site->name }}</title>
    @if(!empty($articleMetadata['json_ld']))
        <script type="application/ld+json">{!! json_encode($articleMetadata['json_ld'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { background: #faf5ee; color: #2b1d18; }
        .preview-width { width: min(72rem, calc(100% - 2rem)); margin-inline: auto; }
        .preview-notice { padding-block: .6rem; background: #48180c; color: #fff; font-size: .875rem; }
        .preview-nav, .preview-notice .preview-width { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem 1.25rem; }
        .preview-nav { padding-block: 1rem; }
        .preview-tabs { display: flex; flex-wrap: wrap; gap: .35rem; }
        .preview-tabs a { padding: .5rem .85rem; border-radius: 99px; font-weight: 700; }
        .preview-tabs a[aria-current] { background: #f5eae3; color: #762b16; }
        .preview-hero { margin-block: .6rem 1.5rem; padding: clamp(1.3rem, 4vw, 3rem); border-radius: 1.25rem; background: #f5eae3; }
        .preview-hero h1 { font: bold clamp(1.9rem, 5vw, 3.4rem)/1.12 Georgia, serif; overflow-wrap: anywhere; }
        .preview-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); }
        .preview-card { min-width: 0; overflow: hidden; border: 1px solid #e6ded5; border-radius: 1rem; background: #fff; }
        .preview-card img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; }
        .preview-card-body { padding: 1rem 1.15rem 1.25rem; }
        .preview-card h2 { margin-block: .25rem .6rem; font: bold 1.4rem/1.2 Georgia, serif; overflow-wrap: anywhere; }
        .preview-muted { color: #5e463f; font-size: .875rem; }
        .preview-href, .preview-price { color: #762b16; font-weight: 800; }
        a.preview-href:hover { text-decoration: underline; }
        .preview-detail { display: grid; gap: 1.5rem; align-items: start; max-width: 52rem; }
        .preview-detail img { max-width: 100%; border-radius: 1rem; }
        .preview-copy { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.7; }
    </style>
</head>
<body>
    <div class="preview-notice">
        <div class="preview-width">
            <strong>Pratinjau lokal</strong>
            <a href="{{ route('sites.show', $siteRoute) }}" class="underline">Kembali ke SAKA Hub</a>
        </div>
    </div>

    <header class="preview-nav preview-width">
        <a href="{{ route('sites.preview', $siteRoute) }}" class="font-extrabold">{{ $site->name }}</a>
        <nav class="preview-tabs" aria-label="Konten website">
            <a href="{{ route('sites.preview', $siteRoute + ['type' => 'produk']) }}" @unless($showArticles) aria-current="{{ $item ? 'location' : 'page' }}" @endunless>Produk</a>
            <a href="{{ route('sites.preview', $siteRoute + ['type' => 'artikel']) }}" @if($showArticles) aria-current="{{ $item ? 'location' : 'page' }}" @endif>Artikel</a>
        </nav>
    </header>

    <main class="preview-width pb-8">
        @if($item)
            <a class="preview-href" href="{{ route('sites.preview', $siteRoute + ['type' => $type]) }}">← {{ $showArticles ? 'Daftar artikel' : 'Katalog produk' }}</a>
        @endif
        <div class="preview-hero">
            <h1>{{ $heading }}</h1>
            @if($item?->category)<p class="preview-muted mt-2">{{ $item->category }}</p>@endif
            @if($item && !$showArticles)
                <p class="preview-price mt-3">@include('partials.preview-price', ['product' => $item, 'placement' => $item->pivot])</p>
            @endif
        </div>

        @if($item)
            <article class="preview-detail">
                @if($item->cover_image)<img src="{{ asset('storage/'.$item->cover_image) }}" alt="{{ $articleMetadata['cover_alt_text'] ?? $heading }}">@endif
                @php($description = $showArticles ? $item->content : $item->description)
                @if($description)<div class="preview-copy">{{ $description }}</div>@endif
                @if(!empty($articleMetadata['faq']))
                    <section aria-labelledby="preview-faq">
                        <h2 id="preview-faq" class="font-bold">Pertanyaan yang sering diajukan</h2>
                        @foreach($articleMetadata['faq'] as $entry)
                            <details class="mt-2">
                                <summary>{{ $entry['question'] }}</summary>
                                <p>{{ $entry['answer'] }}</p>
                            </details>
                        @endforeach
                    </section>
                @endif
                @if(!empty($articleMetadata['internal_links']))
                    <ul class="space-y-2">
                        @foreach($articleMetadata['internal_links'] as $link)
                            <li><a class="preview-href" href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @elseif($items->isEmpty())
            <p class="preview-muted">Belum ada {{ $showArticles ? 'artikel' : 'produk' }} yang dipublikasikan untuk website ini.</p>
        @else
            <div class="preview-grid">
                @foreach($items as $entry)
                    @php($label = $showArticles ? $entry->title : $entry->name)
                    <article class="preview-card">
                        @if($entry->cover_image)<img src="{{ asset('storage/'.$entry->cover_image) }}" alt="" loading="lazy">@endif
                        <div class="preview-card-body">
                            @if($entry->category)<p class="preview-muted">{{ $entry->category }}</p>@endif
                            <h2><a class="preview-href" href="{{ route('sites.preview', $siteRoute + ['type' => $type, 'slug' => $entry->slug]) }}">{{ $label }}</a></h2>
                            @if($showArticles && $entry->excerpt)
                                <p class="preview-muted">{{ \Illuminate\Support\Str::limit($entry->excerpt, 130) }}</p>
                            @elseif(!$showArticles)
                                <p class="preview-price">@include('partials.preview-price', ['product' => $entry, 'placement' => $entry->pivot])</p>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            @if($items->hasPages())
                <div class="mt-6">{{ $items->links() }}</div>
            @endif
        @endif
    </main>
</body>
</html>
