<div class="ui-content-toolbar">
    @if($selectedWebsite)
        <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
            <a href="{{ route('sites.show', ['site' => $selectedWebsite->slug]) }}" class="ui-content-scope">
                <span class="ui-monogram" aria-hidden="true">{{ mb_substr($selectedWebsite->name, 0, 1) }}</span>
                <span class="min-w-0">
                    <span class="block break-words text-sm font-extrabold text-slate-950">{{ $selectedWebsite->name }}</span>
                    <span class="block break-words text-xs text-slate-600">{{ $selectedWebsite->domain }}</span>
                </span>
                <span class="ml-1 text-sky-700" aria-hidden="true">↗</span>
            </a>
            @if($selectedWebsite->hasLocalPreview())
                <a href="{{ route('sites.preview', ['site' => $selectedWebsite->slug, 'type' => $resource === 'articles' ? 'artikel' : 'produk']) }}" class="ui-link min-h-11">Pratinjau lokal <span aria-hidden="true">↗</span></a>
            @endif
        </div>
    @else
        <form method="GET" class="ui-content-filter" aria-label="Filter website">
            <div class="min-w-0 flex-1">
                <label class="form-label" for="website">Website</label>
                <select id="website" name="website" class="form-input">
                    <option value="">Semua website</option>
                    @foreach($websites as $website)<option value="{{ $website->id }}">{{ $website->name }}</option>@endforeach
                </select>
            </div>
            <button class="btn-secondary" type="submit">Terapkan</button>
        </form>
    @endif
    @if($canCreate ?? true)
        <a href="{{ route($resource.'.create', $websiteParams) }}" class="btn-primary ui-content-add"><span aria-hidden="true">+</span> {{ $addLabel }}</a>
    @endif
</div>
