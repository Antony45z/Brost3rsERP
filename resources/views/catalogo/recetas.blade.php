@extends('layouts.erp')
@section('title', $operador ? 'Recetas' : 'Productos y recetas')
@section('content')
@if($operador)
<div class="inv-page erp-vista">
    <header class="inv-header">
        <div><h1 class="inv-pageTitle">Recetas y costeo</h1><p class="inv-pageSub">Insumos que consume cada producto al venderse · {{ $catalogo->count() }} productos</p></div>
        <div class="inv-headerBtns">
            <a class="inv-btnGhost" href="{{ route('recetas', ['buscar' => $buscar, 'filtro' => $filtro, 'formato' => 'csv']) }}">Excel (CSV)</a>
            <details data-dialogo-boton="inv-btnPrimary" data-dialogo-panel="inv-modal">
                <summary>Nueva receta</summary>
                <form method="get" action="{{ route('recetas.elegir') }}">
                    <p>Elige un producto del catálogo.</p>
                    <label>Producto sin receta<select name="producto" required><option value="">Seleccionar</option>
                        @foreach($catalogo->where('tieneReceta', false) as $p)<option value="{{ $p->id }}">{{ $p->nombre }}</option>@endforeach
                    </select></label>
                    <button type="submit" class="inv-btnPrimary">Continuar</button>
                    <button type="button" data-cerrar-dialogo hidden>Cancelar</button>
                </form>
            </details>
        </div>
    </header>
    @php
        $con = $catalogo->where('tieneReceta', true)->count();
        $margenes = $catalogo->whereNotNull('margen')->sortBy('margen');
        $menor = $margenes->first();
    @endphp
    <div class="inv-metricsGrid">
        @foreach(['Con receta' => $con.' / '.$catalogo->count(), 'Sin receta' => $catalogo->count() - $con,
            'Margen promedio' => $menor ? number_format($margenes->avg('margen'), 1).'%' : '—',
            ($menor ? 'Menor margen · '.$menor->nombre : 'Menor margen') => $menor ? $menor->margen.'%' : '—'] as $nombre => $valor)
            <div class="inv-metricCard"><p class="inv-metricLabel">{{ $nombre }}</p><p class="inv-metricValue">{{ $valor }}</p></div>
        @endforeach
    </div>
    <p class="rec-note">Cada venta descuenta los insumos de su receta, incluida la merma. Configura la receta antes de vender. Los cambios aplican a las ventas nuevas.</p>
    <form class="inv-filtros-form" method="get" action="{{ route('recetas') }}">
        <input type="hidden" name="filtro" value="{{ $filtro }}">
        <label class="inv-searchWrap"><span class="sr-only">Buscar producto</span><input class="inv-searchInput" name="buscar" type="search" value="{{ $buscar }}" placeholder="Buscar producto…" maxlength="100"></label>
        <button type="submit" class="inv-btnGhost">Buscar</button>
        @foreach(['todos'=>'Todos','con'=>'Con receta','sin'=>'Sin receta','bajo'=>'Margen bajo'] as $valor => $texto)
            <a class="inv-catBtn {{ $valor === $filtro ? 'inv-catBtnActive' : 'inv-catBtnInactive' }}" @if($valor === $filtro) aria-current="true" @endif href="{{ route('recetas', ['buscar' => $buscar, 'filtro' => $valor]) }}">{{ $texto }}</a>
        @endforeach
    </form>
    <div class="inv-tableWrap table-scroll" tabindex="0" role="region" aria-label="Recetas por producto">
        <table class="inv-table">
            <thead><tr>@foreach(['Producto','Insumos','Costo receta','Precio venta','Margen','Disponibilidad','Acciones'] as $titulo)<th class="inv-th" scope="col">{{ $titulo }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($recetas as $p)
                    <tr><th scope="row">{{ $p->nombre }}</th>
                        <td>@forelse($p->opciones as $o)<small class="erp-tabla-secundario">{{ $o['nombre'] ? $o['nombre'].' · ' : '' }}{{ $o['cantidad'] }}</small>@empty <span class="inv-badge rec-sinReceta">Sin receta</span> @endforelse</td>
                        <td>@forelse($p->opciones as $o)<small class="erp-tabla-secundario">S/ {{ number_format($o['costo'], 2) }}</small>@empty — @endforelse</td>
                        <td>S/ {{ $p->precio }}</td>
                        <td>{{ $p->margen === null ? '—' : $p->margen.'%' }}</td>
                        <td>@forelse($p->opciones as $o)<small class="erp-tabla-secundario">{{ $o['nombre'] ? $o['nombre'].' · ' : '' }}{{ $o['porciones'] }} porciones{{ $o['limitante'] ? ' · Limita: '.$o['limitante'] : '' }}</small>@empty — @endforelse</td>
                        <td><a class="ab-control" data-dialogo-ruta="inv-modalWide rec-modalXL" aria-haspopup="dialog" href="{{ route('productos.receta', $p->id) }}">{{ $p->tieneReceta ? 'Editar receta' : 'Crear receta' }}<span class="sr-only"> de {{ $p->nombre }}</span></a>
                            @if($p->tieneReceta) @include('catalogo.receta-eliminar', ['producto' => $p]) @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="inv-emptyMsg" colspan="7">No se encontraron productos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@else
<div class="ck-page">
    <header class="ck-header"><div><p class="ck-eyebrow">GUÍA DE PREPARACIÓN</p><h1>Productos y recetas</h1><p>Consulta las cantidades de insumos por unidad, incluida la merma configurada. Los pedidos guardados conservan su receta original.</p></div><a class="ab-control" href="{{ route('recetas', ['buscar' => $buscar]) }}">Actualizar catálogo</a></header>
    <form class="ck-toolbar" method="get" action="{{ route('recetas') }}"><label>Buscar producto<input name="buscar" type="search" value="{{ $buscar }}" maxlength="100" placeholder="Nombre o categoría"></label><button type="submit">Buscar</button></form>
    <div class="ck-catalog">
        @forelse($recetas as $p)
            <article><span class="ck-muted">{{ $p->categoria }} · {{ $p->disponible ? 'Disponible' : 'Pausado' }}</span><h2>{{ $p->nombre }}</h2>
                <p>{{ $p->descripcion ?: 'Sin descripción' }}</p>
                <a class="ab-control" aria-haspopup="dialog" data-dialogo-ruta="mg-dialog ck-dialog" href="{{ route('productos.receta', $p->id) }}">Ver {{ $p->tipo_producto === 'combo' ? 'componentes y receta' : 'receta' }}<span class="sr-only"> de {{ $p->nombre }}</span></a>
            </article>
        @empty <p class="ck-empty">No se encontraron productos.</p> @endforelse
    </div>
</div>
@endif
@endsection
