@if ($paginator->hasPages())
    <nav aria-label="Phân trang" class="flex flex-wrap items-center justify-between gap-3 text-sm">
        <p class="text-slate-500">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} trong {{ $paginator->total() }}</p>
        <div class="flex items-center gap-1">
            @if (! $paginator->onFirstPage())<a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn-light btn-sm">Trước</a>@endif
            @foreach ($elements as $element)
                @if (is_string($element))<span class="px-2 text-slate-400">{{ $element }}</span>@endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())<span aria-current="page" class="rounded-lg bg-brand-600 px-3 py-1.5 font-semibold text-white">{{ $page }}</span>
                        @else<a href="{{ $url }}" class="rounded-lg px-3 py-1.5 font-medium text-slate-600 hover:bg-slate-100">{{ $page }}</a>@endif
                    @endforeach
                @endif
            @endforeach
            @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn-light btn-sm">Sau</a>@endif
        </div>
    </nav>
@endif
