@if($paginas->hasPages())
    <nav class="pagination" aria-label="Paginación">
        @if($paginas->previousPageUrl())
            <a href="{{ $paginas->previousPageUrl() }}" rel="prev">Anterior</a>
        @endif
        <span>Página {{ $paginas->currentPage() }} de {{ $paginas->lastPage() }}</span>
        @if($paginas->nextPageUrl())
            <a href="{{ $paginas->nextPageUrl() }}" rel="next">Siguiente</a>
        @endif
    </nav>
@endif
