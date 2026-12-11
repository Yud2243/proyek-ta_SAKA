@if($paginator->hasPages())
    <nav class="ui-pagination" aria-label="Navigasi halaman">
        <p class="text-sm text-slate-600">
            Menampilkan <strong>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> dari {{ $paginator->total() }}
        </p>
        <div class="flex items-center justify-center gap-1.5">
            @if($paginator->onFirstPage())
                <span class="ui-pagination-button" aria-disabled="true" aria-label="Halaman sebelumnya">←</span>
            @else
                <a class="ui-pagination-button" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya">←</a>
            @endif

            <span class="px-2 text-sm font-semibold text-slate-700 sm:hidden">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
            <div class="hidden flex-wrap items-center justify-center gap-1.5 sm:flex">
                @foreach($elements as $element)
                    @if(is_string($element))
                        <span class="px-1 text-sm text-slate-500" aria-hidden="true">{{ $element }}</span>
                    @else
                        @foreach($element as $page => $url)
                            @if($page === $paginator->currentPage())
                                <span class="ui-pagination-button" aria-current="page" aria-label="Halaman {{ $page }}">{{ $page }}</span>
                            @else
                                <a class="ui-pagination-button" href="{{ $url }}" aria-label="Halaman {{ $page }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>

            @if($paginator->hasMorePages())
                <a class="ui-pagination-button" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya">→</a>
            @else
                <span class="ui-pagination-button" aria-disabled="true" aria-label="Halaman berikutnya">→</span>
            @endif
        </div>
    </nav>
@endif
