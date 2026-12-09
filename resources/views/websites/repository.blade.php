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
            <div class="grid gap-4 sm:grid-cols-2">
                <x-content-field name="image_directory" label="Folder gambar">
                    <input class="form-input" id="image_directory" name="image_directory" maxlength="255" value="{{ old('image_directory', $repository?->image_directory) }}" placeholder="images">
                </x-content-field>
                <x-content-field name="url_pattern" label="Pola URL" hint="Gunakan {slug} untuk posisi slug pada URL.">
                    <input class="form-input" id="url_pattern" name="url_pattern" maxlength="255" value="{{ old('url_pattern', $repository?->url_pattern) }}" placeholder="/produk/{slug}.html">
                </x-content-field>
                <x-content-field name="adapter" label="Adapter">
                    <select class="form-input" id="adapter" name="adapter">
                        @foreach(\App\Models\WebsiteRepository::ADAPTERS as $value => $label)
                            <option value="{{ $value }}" @selected(old('adapter', $repository?->adapter ?? 'auto') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-content-field>
                <x-content-field name="content_format" label="Format konten">
                    <select class="form-input" id="content_format" name="content_format">
                        <option value="">Belum diatur</option>
                        @foreach(\App\Models\WebsiteRepository::CONTENT_FORMATS as $value => $label)
                            <option value="{{ $value }}" @selected(old('content_format', $repository?->content_format) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-content-field>
                <x-content-field name="deployment_provider" label="Penyedia deployment">
                    <select class="form-input" id="deployment_provider" name="deployment_provider">
                        @foreach(\App\Models\WebsiteRepository::DEPLOYMENT_PROVIDERS as $value => $label)
                            <option value="{{ $value }}" @selected(old('deployment_provider', $repository?->deployment_provider ?? 'none') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-content-field>
            </div>
            @php($mapping = old('catalog_mapping', $repository?->catalog_mapping))
            <x-content-field name="catalog_mapping" label="Pemetaan JSON">
                <textarea class="form-input font-mono" id="catalog_mapping" name="catalog_mapping" rows="5" spellcheck="false" placeholder='{"collection":"data.products","fields":{"name":"title","slug":"handle"}}'>{{ is_array($mapping) ? json_encode($mapping, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : $mapping }}</textarea>
            </x-content-field>
            @foreach($errors->get('catalog_mapping.*') as $fieldErrors)
                @foreach($fieldErrors as $error)
                    <p class="text-sm text-rose-700">{{ $error }}</p>
                @endforeach
            @endforeach
            <button type="submit" class="btn-primary">Simpan pemetaan</button>
        </form>

        @if($repository)
            <div class="flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('websites.repository.check', $website) }}">
                    @csrf
                    <button type="submit" class="btn-secondary">Cek akses baca GitHub</button>
                </form>
                <a class="ui-link" href="{{ route('sites.publications.index', ['website' => $website->slug]) }}">Riwayat publikasi</a>
                <p class="text-sm text-slate-700">
                    {{ match($repository->connection_status) {
                        'connected' => 'Terhubung',
                        'partial' => 'Sebagian folder terbaca',
                        'failed' => 'Pemeriksaan gagal',
                        default => 'Belum diperiksa',
                    } }}
                    @if($repository->connection_checked_at)
                        <time datetime="{{ $repository->connection_checked_at->toIso8601String() }}">{{ $repository->connection_checked_at->locale('id')->diffForHumans() }}</time>
                    @endif
                </p>
            </div>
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
