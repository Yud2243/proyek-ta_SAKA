@if(auth()->user()->isSuperAdmin() || ($item->websites->isNotEmpty() && $item->websites->diff($websites)->isEmpty()))
    @php($parameters = [$parameter => $item] + $websiteParams)
    @php($canEdit = auth()->user()->isSuperAdmin() || $item->websites->every(fn ($website) => auth()->user()->hasWebsitePermission($website, $resource === 'products' ? 'update_product' : 'update_article')))
    @php($canDelete = auth()->user()->isSuperAdmin() || $item->websites->every(fn ($website) => auth()->user()->hasWebsitePermission($website, $resource === 'products' ? 'delete_product' : 'delete_article')))
    <div class="inline-flex items-center gap-2 whitespace-nowrap">
        @if($canEdit)
            <a href="{{ route($resource.'.edit', $parameters) }}" class="rounded-lg bg-indigo-50 px-3 py-2 text-sm font-bold text-indigo-800 hover:bg-indigo-100">Edit</a>
        @endif
        @if($canDelete)
            <form method="POST" action="{{ route($resource.'.destroy', $parameters) }}">
                @csrf
                @method('DELETE')
                <button type="submit" data-confirm="{{ $resource === 'products' && $item->source_url && $item->websites->contains('domain', 'souvenirpernikahan.web.id') ? 'Hapus produk dari SAKA dan kirim penghapusan ke GitHub? Website berubah setelah deployment berhasil.' : 'Hapus '.$label.' dari SAKA? Konten di website online tidak ikut terhapus.' }}" onclick="return confirm(this.dataset.confirm)" class="rounded-lg px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
            </form>
        @endif
        @unless($canEdit || $canDelete)
            <span class="text-xs text-slate-500">Hanya dapat dilihat</span>
        @endunless
    </div>
@else
    <span class="text-xs text-slate-500">Hanya dapat dilihat</span>
@endif
