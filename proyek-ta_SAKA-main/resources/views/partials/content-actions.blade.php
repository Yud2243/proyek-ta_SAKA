@if(auth()->user()->isSuperAdmin() || ($item->websites->isNotEmpty() && $item->websites->diff($websites)->isEmpty()))
    @php
        $parameters = [$parameter => $item] + $websiteParams;
        $canEdit = auth()->user()->isSuperAdmin() || $item->websites->every(fn ($website) => auth()->user()->hasWebsitePermission($website, $resource === 'products' ? 'update_product' : 'update_article'));
        $canDelete = auth()->user()->isSuperAdmin() || $item->websites->every(fn ($website) => auth()->user()->hasWebsitePermission($website, $resource === 'products' ? 'delete_product' : 'delete_article'));
        $deleteMessage = 'Hapus '.$label.' dari SAKA?';
        if ($item->source_url && $item->websites->contains('domain', 'souvenirpernikahan.web.id')) {
            $deleteMessage .= ' Penghapusan dikirim ke GitHub. Website berubah setelah deployment berhasil.';
        } elseif ($item->source_url && $item->websites->contains(fn ($website) => array_key_exists($website->domain, config('saka-static-sites', [])))) {
            $deleteMessage .= ' Konten yang diterbitkan lewat SAKA juga terhapus dari website setelah deployment berhasil.';
        }
    @endphp
    <div class="inline-flex items-center gap-2 whitespace-nowrap">
        @if($canEdit)
            <a href="{{ route($resource.'.edit', $parameters) }}" class="rounded-lg bg-indigo-50 px-3 py-2 text-sm font-bold text-indigo-800 hover:bg-indigo-100">Edit</a>
        @endif
        @if($canDelete)
            <form method="POST" action="{{ route($resource.'.destroy', $parameters) }}">
                @csrf
                @method('DELETE')
                <button type="submit" data-confirm="{{ $deleteMessage }}" onclick="return confirm(this.dataset.confirm)" class="rounded-lg px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
            </form>
        @endif
        @unless($canEdit || $canDelete)
            <span class="text-xs text-slate-500">Hanya dapat dilihat</span>
        @endunless
    </div>
@else
    <span class="text-xs text-slate-500">Hanya dapat dilihat</span>
@endif
