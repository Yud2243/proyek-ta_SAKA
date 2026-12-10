<section class="ui-panel p-5">
    <h2 class="ui-panel-title">Tampilkan di website</h2>
    @if($selectedWebsite)
        @if($content->exists)
            <p class="mt-2 text-sm text-slate-700">{{ $content->websites->pluck('name')->join(', ') }}</p>
            @if($content->websites->count() > 1)
                <p class="mt-1 text-xs text-slate-500">Perubahan berlaku di semua website di atas.</p>
            @endif
        @else
            <p class="mt-2 text-sm font-medium text-slate-700">{{ $selectedWebsite->name }}</p>
            <p class="text-xs text-slate-500">{{ $selectedWebsite->domain }}</p>
        @endif
    @else
        @php($selectedWebsiteIds = old('website_ids', $content->exists ? $content->websites->modelKeys() : []))
        <div class="mt-3 space-y-2">
            @forelse($websites as $website)
                <label class="flex cursor-pointer items-start gap-2 rounded-lg p-2 hover:bg-slate-50">
                    <input class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" type="checkbox" name="website_ids[]" value="{{ $website->id }}" @checked(in_array($website->id, (array) $selectedWebsiteIds))>
                    <span><span class="block text-sm font-medium text-slate-700">{{ $website->name }}</span><span class="block text-xs text-slate-400">{{ $website->domain }}</span></span>
                </label>
            @empty
                <p class="text-sm text-slate-500">Tidak ada website tersedia.</p>
            @endforelse
        </div>
    @endif
</section>
