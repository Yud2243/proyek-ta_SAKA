<section id="github-repository" class="ui-panel mt-5 max-w-2xl scroll-mt-24" aria-labelledby="github-repository-title">
    <div class="ui-panel-header">
        <h2 id="github-repository-title" class="ui-panel-title">Repo GitHub</h2>
        @if($repository)
            <a class="ui-link" href="https://github.com/{{ rawurlencode($repository->owner) }}/{{ rawurlencode($repository->repository) }}" target="_blank" rel="noopener noreferrer">Buka GitHub <span aria-hidden="true">↗</span></a>
        @endif
    </div>
    <div class="ui-form-card">
        <form method="POST" action="{{ route('websites.repository.update', $website) }}" class="space-y-4">
            @csrf
            @method('PUT')
            <div class="grid gap-4 sm:grid-cols-2">
                <x-content-field name="owner" label="Pemilik repo" required>
                    <input class="form-input" id="owner" name="owner" maxlength="100" value="{{ old('owner', $repository?->owner) }}" placeholder="Nama akun atau organisasi" required>
                </x-content-field>
                <x-content-field name="repository" label="Nama repo" required>
                    <input class="form-input" id="repository" name="repository" maxlength="100" value="{{ old('repository', $repository?->repository) }}" placeholder="souvenir-pernikahan" required>
                </x-content-field>
            </div>
            <x-content-field name="branch" label="Cabang GitHub" required>
                <input class="form-input" id="branch" name="branch" maxlength="191" value="{{ old('branch', $repository?->branch ?? 'main') }}" required>
            </x-content-field>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-content-field name="product_directory" label="Folder produk" required>
                    <input class="form-input" id="product_directory" name="product_directory" maxlength="255" value="{{ old('product_directory', $repository?->product_directory) }}" placeholder="produk" required>
                </x-content-field>
                <x-content-field name="article_directory" label="Folder artikel" required>
                    <input class="form-input" id="article_directory" name="article_directory" maxlength="255" value="{{ old('article_directory', $repository?->article_directory) }}" placeholder="blog" required>
                </x-content-field>
            </div>
            <button type="submit" class="btn-primary">Simpan pemetaan</button>
        </form>

        @if($repository)
            <form method="POST" action="{{ route('websites.repository.check', $website) }}">
                @csrf
                <button type="submit" class="btn-secondary">Cek akses baca GitHub</button>
            </form>
        @endif

        @if(session('repository_check'))
            <ul role="status" class="space-y-2 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-700">
                @foreach(session('repository_check') as $type => $result)
                    <li>
                        <strong>{{ $type }}</strong> <span class="font-mono text-xs">{{ $result['directory'] }}</span>
                        @isset($result['count'])
                            <span class="text-emerald-800">· {{ $result['count'] }} file terbaca</span>
                        @else
                            <span class="text-rose-800">· {{ $result['error'] }}</span>
                        @endisset
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
