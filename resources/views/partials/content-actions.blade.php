@if(auth()->user()->isSuperAdmin() || ($item->websites->isNotEmpty() && $item->websites->diff($websites)->isEmpty()))
    @php($parameters = [$parameter => $item] + $websiteParams)
    <div class="inline-flex items-center gap-2 whitespace-nowrap">
        <a href="{{ route($resource.'.edit', $parameters) }}" class="rounded-lg bg-indigo-50 px-3 py-2 text-sm font-bold text-indigo-800 hover:bg-indigo-100">Edit</a>
        <form method="POST" action="{{ route($resource.'.destroy', $parameters) }}">
            @csrf
            @method('DELETE')
            <button type="submit" data-confirm="{{ $item->websites->count() > 1 ? 'Hapus '.$label.' ini dari semua website terkait?' : 'Hapus '.$label.' ini?' }}" onclick="return confirm(this.dataset.confirm)" class="rounded-lg px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
        </form>
    </div>
@else
    <span class="text-xs text-slate-500">Hanya dapat dilihat</span>
@endif
