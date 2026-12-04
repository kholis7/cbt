@if ($paginator->hasPages())
    <nav aria-label="Navigasi halaman" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-slate-600">
            {{ $paginator->firstItem() ?? 0 }}&ndash;{{ $paginator->lastItem() ?? 0 }} dari {{ $paginator->total() }}
        </p>
        <div class="flex flex-wrap items-center gap-1 text-sm">
            @if (! $paginator->onFirstPage())
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya" class="rounded-lg border border-slate-300 px-3 py-2 hover:bg-slate-50">&lsaquo;</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-2 text-slate-600">&hellip;</span>
                @elseif (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())
                            <span aria-current="page" aria-label="Halaman {{ $page }}" class="rounded-lg border border-blue-600 bg-blue-600 px-3 py-2 font-semibold text-white">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" aria-label="Halaman {{ $page }}" class="rounded-lg border border-slate-300 px-3 py-2 hover:bg-slate-50">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya" class="rounded-lg border border-slate-300 px-3 py-2 hover:bg-slate-50">&rsaquo;</a>
            @endif
        </div>
    </nav>
@endif
