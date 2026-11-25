<nav aria-label="Paginación" class="flex flex-wrap items-center gap-2 text-sm text-white/70">
    @unless($paginator->onFirstPage())
        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="rounded-lg border border-white/10 px-3 py-1.5 hover:bg-white/10">Anterior</a>
    @endunless

    @foreach($elements as $element)
        @if(is_string($element))
            <span class="hidden px-2 sm:inline">{{ $element }}</span>
        @else
            @foreach($element as $page => $url)
                @if($page === $paginator->currentPage())
                    <span aria-current="page" aria-label="Página {{ $page }}" class="rounded-lg bg-violet-600 px-3 py-1.5 font-semibold text-white">{{ $page }}</span>
                @else
                    <a href="{{ $url }}" aria-label="Ir a la página {{ $page }}" class="hidden rounded-lg border border-white/10 px-3 py-1.5 hover:bg-white/10 sm:inline-flex">{{ $page }}</a>
                @endif
            @endforeach
        @endif
    @endforeach

    @if($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="rounded-lg border border-white/10 px-3 py-1.5 hover:bg-white/10">Siguiente</a>
    @endif
</nav>
