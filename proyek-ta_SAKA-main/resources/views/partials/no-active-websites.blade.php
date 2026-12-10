@if($websites->isEmpty())
    <p class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
        Belum ada website aktif yang dapat dipilih.
        @if(auth()->user()->isSuperAdmin())
            <a href="{{ route('websites.index') }}" class="font-bold underline">Kelola website</a>
        @else
            Hubungi Super Admin untuk meminta akses.
        @endif
    </p>
@endif
