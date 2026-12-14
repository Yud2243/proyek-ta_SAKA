<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    @if($selectedWebsite)
        <div class="flex flex-wrap items-center gap-x-4">
            <a href="{{ route('sites.show', ['site' => $selectedWebsite->slug]) }}" class="ui-link min-h-11"><span aria-hidden="true">←</span> {{ $selectedWebsite->name }}</a>
            @if($selectedWebsite->hasLocalPreview())
                <a href="{{ route('sites.preview', ['site' => $selectedWebsite->slug, 'type' => $resource === 'articles' ? 'artikel' : 'produk']) }}" class="ui-link min-h-11">Pratinjau lokal <span aria-hidden="true">↗</span></a>
            @endif
        </div>
    @else
        <form method="GET" class="flex flex-wrap items-end gap-2" aria-label="Filter website">
            <div>
                <label class="form-label" for="website">Website</label>
                <select id="website" name="website" class="form-input max-w-64">
                    <option value="">Semua website</option>
                    @foreach($websites as $website)<option value="{{ $website->id }}">{{ $website->name }}</option>@endforeach
                </select>
            </div>
            <button class="btn-secondary" type="submit">Terapkan</button>
        </form>
    @endif
    @if($canCreate ?? true)
        <a href="{{ route($resource.'.create', $websiteParams) }}" class="btn-primary"><span aria-hidden="true">+</span> {{ $addLabel }}</a>
    @endif
</div>
