<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Dashboard') · SAKA Hub</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('page-scripts')
</head>
<body class="ui-app-shell">
    @php($account = auth()->user())
    @php($roleLabel = $account->isSuperAdmin() ? 'Super Admin' : 'Admin')
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:p-3">Ke konten utama</a>

    <aside class="ui-sidebar">
        <a href="{{ route('dashboard') }}" class="ui-brand mb-9 ml-2 text-lg text-sky-950">
            <span class="ui-brand-mark" aria-hidden="true">S</span>
            <span>SAKA Hub</span>
        </a>

        @include('partials.navigation')

        <div class="mt-auto flex items-center gap-3 border-t border-sky-100 pt-5">
            <span class="ui-monogram !h-9 !w-9" aria-hidden="true">{{ mb_substr($account->name, 0, 1) }}</span>
            <div class="min-w-0">
                <p class="truncate text-sm font-bold text-sky-950">{{ $account->name }}</p>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded text-xs font-semibold text-slate-600 hover:text-sky-900">Keluar</button>
                </form>
            </div>
        </div>
    </aside>

    <div class="min-w-0 lg:ml-60">
        <header class="ui-topbar">
            <div class="ui-topbar-path">
                @if(request()->routeIs('dashboard'))
                    <span class="font-bold text-slate-900">Dashboard</span>
                @else
                    <a href="{{ route('dashboard') }}" class="rounded font-semibold hover:text-sky-800">Dashboard</a>
                    <span aria-hidden="true">/</span>
                    <span class="truncate font-bold text-slate-900">@yield('title', 'Dashboard')</span>
                @endif
            </div>
            <a href="{{ route('dashboard') }}" class="ui-brand text-slate-900 lg:hidden">
                <span class="ui-brand-mark" aria-hidden="true">S</span>
                <span>SAKA Hub</span>
            </a>
            <div class="flex items-center gap-2 sm:gap-3">
                <span class="ui-pill !bg-sky-50 !text-sky-900">{{ $roleLabel }}</span>
                <details class="ui-mobile-menu" data-mobile-menu>
                    <summary class="btn-secondary !min-h-9 !rounded-lg !px-3 !py-1.5">Menu <span aria-hidden="true">⌄</span></summary>
                    <div class="ui-mobile-menu-panel">
                        @include('partials.navigation')
                        <form method="POST" action="{{ route('logout') }}" class="mt-2 border-t border-sky-100 pt-2">
                            @csrf
                            <button type="submit" class="ui-nav-link w-full">Keluar</button>
                        </form>
                    </div>
                </details>
            </div>
        </header>

        <main id="main-content" tabindex="-1" class="mx-auto max-w-[88rem] px-4 py-6 focus:outline-none sm:px-8 sm:py-8">
            @unless(View::hasSection('custom-heading'))
                <h1 @class(['ui-page-title', 'ui-page-title-with-image' => View::hasSection('heading-image')])>
                    @hasSection('heading-image')
                        <img class="ui-page-title-image" src="@yield('heading-image')" alt="" decoding="async">
                    @endif
                    @yield('title', 'Dashboard')
                </h1>
            @endunless
            @if(session('success'))
                <div role="status" class="ui-success-notice">
                    <span aria-hidden="true">✓</span>
                    <p>{{ session('success') }}</p>
                </div>
            @endif
            @if($errors->any())
                <div role="alert" class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                    <p class="font-bold">Periksa kembali isian berikut</p>
                    <ul class="mt-1 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</body>
</html>
