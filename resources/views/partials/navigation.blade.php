<nav aria-label="Navigasi utama" class="space-y-1">
    <a href="{{ route('dashboard') }}" class="ui-nav-link" @if(request()->routeIs('dashboard', 'sites.*')) aria-current="page" @endif>
        <span class="ui-nav-icon" aria-hidden="true">▦</span> Dashboard
    </a>
    @if(auth()->user()->isSuperAdmin())
        <a href="{{ route('products.index') }}" class="ui-nav-link" @if(request()->routeIs('products.*')) aria-current="page" @endif>
            <span class="ui-nav-icon" aria-hidden="true">◫</span> Katalog produk
        </a>
        <a href="{{ route('articles.index') }}" class="ui-nav-link" @if(request()->routeIs('articles.*')) aria-current="page" @endif>
            <span class="ui-nav-icon" aria-hidden="true">▤</span> Artikel
        </a>
        <p class="px-3 pb-1 pt-5 text-xs font-bold text-slate-400">Administrasi</p>
        <a href="{{ route('websites.index') }}" class="ui-nav-link" @if(request()->routeIs('websites.*')) aria-current="page" @endif>
            <span class="ui-nav-icon" aria-hidden="true">⌘</span> Website
        </a>
        <a href="{{ route('users.index') }}" class="ui-nav-link" @if(request()->routeIs('users.*')) aria-current="page" @endif>
            <span class="ui-nav-icon" aria-hidden="true">◉</span> Pengguna &amp; akses
        </a>
    @endif
</nav>
