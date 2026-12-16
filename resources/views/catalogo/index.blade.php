@extends('layouts.erp')
@section('title', 'Productos')
@section('content')
<div class="prod-page erp-vista">
    <header class="prod-header">
        <div><p class="ui-eyebrow">CATÁLOGO DEL NEGOCIO</p><h1 class="prod-pageTitle">Productos</h1><p class="prod-pageSub">{{ $disponibles }} activos · {{ $total }} total</p></div>
        @if(auth()->user()->esOperador())
            <div class="prod-headerBtns">
                @if(auth()->user()->esAdministrador())
                    <form method="post" action="{{ route('productos.fotos') }}">
                        @csrf
                        <button type="submit" class="prod-btnGhost">Cargar fotos de ejemplo</button>
                    </form>
                @endif
                <button type="button" class="prod-btnGhost ui-icon-action" aria-haspopup="dialog" aria-controls="carta-qr" data-carta-qr hidden><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="5" height="5" rx="1"/><rect x="16" y="3" width="5" height="5" rx="1"/><rect x="3" y="16" width="5" height="5" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3m5 0v.01M12 7v.01M7 12v.01M12 12h1m-1 4v1m4-5h5"/></svg>Ver QR</button>
                <a class="prod-btnGhost ui-icon-action" href="{{ route('productos.pdf') }}"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2h8l4 4v16H6zM14 2v5h4M9 12h6m-6 4h6"/></svg>Exportar PDF</a>
                <a aria-haspopup="dialog" data-dialogo-ruta="prod-modal" class="prod-btnPrimary ui-icon-action" href="{{ route('productos.nuevo') }}"><span class="ui-icon ui-icon-plus" aria-hidden="true"></span>Nuevo producto</a></div>
        @endif
    </header>
    <div class="prod-filters">
        <form method="get" action="{{ route('productos') }}" class="prod-searchWrap">
            @if($categoriaActiva)<input type="hidden" name="categoria" value="{{ $categoriaActiva }}">@endif
            <input class="prod-searchInput" name="buscar" type="search" value="{{ $buscar }}" maxlength="100" placeholder="Buscar producto…" aria-label="Buscar producto">
            <button class="prod-searchBtn" type="submit" aria-label="Buscar"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="6"/><path d="m16 16 5 5"/></svg></button>
        </form>
        <nav class="prod-categorias" aria-label="Categorías de productos">
            @foreach($categorias as $id => $categoria)
                <a class="prod-catBtn {{ $categoriaActiva === $id ? 'prod-catBtnActive' : 'prod-catBtnInactive' }}"
                    @if($categoriaActiva === $id) aria-current="true" @endif
                    href="{{ route('productos', array_filter(['categoria' => $id ?: null, 'buscar' => $buscar], fn ($valor) => $valor !== null && $valor !== '')) }}">{{ $categoria }}</a>
            @endforeach
        </nav>
    </div>
    @if(auth()->user()->esOperador())
        <details class="form-panel" data-dialogo-panel="prod-modal">
            <summary>Nueva categoría</summary>
            <form method="post" action="{{ route('productos.categoria') }}">
                @csrf
                <label for="nombre-categoria">Nombre</label>
                <input id="nombre-categoria" name="nombre" value="{{ old('nombre') }}" maxlength="60" required>
                <label for="orden-categoria">Orden en la carta</label>
                <input id="orden-categoria" name="orden" type="number" min="0" max="999" value="{{ old('orden', 0) }}" required>
                <button type="submit" class="action">Crear categoría</button>
            </form>
        </details>
    @endif
    <div class="table-scroll prod-tableWrap" tabindex="0" role="region" aria-label="Tabla de productos">
        <table class="prod-table">
            <caption class="sr-only">Catálogo de productos</caption>
            <thead><tr><th class="prod-th" scope="col">Producto</th><th class="prod-th" scope="col">Categoría</th>@if(auth()->user()->esOperador())<th class="prod-th" scope="col">Precio</th>@endif<th class="prod-th" scope="col">Estado</th><th class="prod-th" scope="col">Acciones</th></tr></thead>
            <tbody>
                @forelse($productos as $producto)
                    <tr>
                        <th class="prod-td prod-celdaProducto" scope="row">
                            <div class="prod-productCell">
                                @if(\App\Http\Controllers\CatalogoController::idImagen($producto->imagen_url))
                                    @include('catalogo.foto', ['url' => $producto->imagen_url])
                                @elseif($producto->emoji)
                                    <span class="prod-emoji" aria-hidden="true">{{ $producto->emoji }}</span>
                                @endif
                                <div><p class="prod-productName">{{ $producto->nombre }}</p>
                                    @if($producto->descripcion)<p class="prod-productDesc">{{ $producto->descripcion }}</p>@endif
                                </div>
                            </div>
                        </th>
                        <td class="prod-td"><span class="prod-catTag">{{ $producto->categoria }}</span></td>
                        @if(auth()->user()->esOperador())<td class="prod-td"><span class="prod-price">S/ {{ $producto->precio }}</span></td>@endif
                        <td class="prod-td">
                            @php($estadoProducto = $producto->disponible ? '● Activo' : '○ Pausado')
                            @php($estiloEstado = 'prod-statusBtn '.($producto->disponible ? 'prod-available' : 'prod-paused'))
                            @if(auth()->user()->esOperador())
                                <form method="post" action="{{ route('productos.disponibilidad', $producto->id) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="disponible" value="{{ (int) !$producto->disponible }}">
                                    <button class="{{ $estiloEstado }}" type="submit" aria-label="{{ $producto->disponible ? 'Pausar' : 'Activar' }} {{ $producto->nombre }}">{{ $estadoProducto }}</button>
                                </form>
                            @else
                                <span class="{{ $estiloEstado }}">{{ $estadoProducto }}</span>
                            @endif
                            @if(auth()->user()->esOperador() && $producto->disponible)
                                @php($opcionesPos = $stockPos->get($producto->id, collect()))
                                @if($opcionesPos->every(fn ($opcion) => $opcion->motivo !== null))
                                    <small class="erp-tabla-secundario"><strong>No vendible ahora</strong> · {{ $opcionesPos->first()?->motivo ?? 'Revisa su receta' }}</small>
                                @elseif($opcionesPos->contains(fn ($opcion) => $opcion->motivo !== null))
                                    <small class="erp-tabla-secundario">Solo algunas opciones se pueden vender.</small>
                                @endif
                            @endif
                        </td>
                        <td class="prod-td"><div class="prod-actionBtns">
                            <a class="prod-btnEdit" aria-haspopup="dialog" data-dialogo-ruta="inv-modalWide rec-modalXL" href="{{ route('productos.receta', $producto->id) }}">Receta <span class="sr-only">de {{ $producto->nombre }}</span></a>
                            @if(auth()->user()->esOperador())
                                <a class="prod-btnEdit" aria-haspopup="dialog" data-dialogo-ruta="prod-modal" href="{{ route('productos.editar', $producto->id) }}">Editar <span class="sr-only">{{ $producto->nombre }}</span></a>
                                <form method="post" action="{{ route('productos.eliminar', $producto->id) }}"
                                    data-confirmar-registro data-nombre="{{ $producto->nombre }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="prod-btnDelete" type="submit" hidden aria-label="Eliminar {{ $producto->nombre }}">Eliminar</button>
                                </form>
                            @endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ auth()->user()->esOperador() ? 5 : 4 }}">No hay productos registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('layouts.paginacion', ['paginas' => $productos])
</div>
    @if(auth()->user()->esOperador())
        <dialog id="carta-qr" class="prod-modal prod-qrModal" aria-labelledby="carta-qr-titulo" data-menu="{{ route('menu') }}">
            <h2 class="prod-qrTitle" id="carta-qr-titulo">QR Carta Digital</h2>
            <p class="prod-qrSub">Escanea el código para abrir la carta.</p>
            <div class="prod-qrBox"><canvas width="240" height="240" role="img" aria-label="Código QR de la carta digital"></canvas></div>
            <a class="prod-qrUrl" href="{{ route('menu') }}">Abrir carta digital</a>
            <div class="prod-qrBtns">
                <a download="qr-brosteria.png" class="prod-btnDownload" data-qr-descargar hidden>Descargar QR</a>
                <form method="dialog"><button type="submit" class="prod-btnModalSecondary">Cerrar</button></form>
            </div>
        </dialog>
    @endif
@endsection
@if(auth()->user()->esOperador())
    @push('scripts')
        @include('layouts.script', ['script' => 'qrcode-generator'])
        @include('layouts.script', ['script' => 'carta-qr'])
    @endpush
@endif
