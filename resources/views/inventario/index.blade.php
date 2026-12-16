@extends('layouts.erp')
@section('title', 'Inventario')
@section('content')
<div class="inv-page erp-vista">
    <header class="inv-header"><div><p class="ui-eyebrow">INSUMOS Y EXISTENCIAS</p><h1 class="inv-pageTitle">Inventario</h1><p class="inv-pageSub">Insumos crudos · {{ $resumen->total }} registros</p></div><div class="inv-headerBtns">
        @if($vista === 'stock')
            @foreach(['csv' => 'Excel (CSV)', 'pdf' => 'PDF'] as $formato => $texto)
                <a class="inv-btnGhost" href="{{ route('inventario', array_filter(['formato' => $formato, 'buscar' => $buscar, 'categoria' => $categoria, 'alertas' => $soloAlertas ? 1 : null], fn ($valor) => $valor !== null && $valor !== '')) }}">{{ $texto }}</a>
            @endforeach
        @endif
        <a class="inv-btnGhost" href="{{ route('alertas') }}">Alertas de inventario</a><a aria-haspopup="dialog" data-dialogo-ruta="inv-modalWide" class="inv-btnPrimary ui-icon-action" href="{{ route('inventario.nuevo') }}"><span class="ui-icon ui-icon-plus" aria-hidden="true"></span>Nuevo insumo</a></div></header>
    <div class="inv-metricsGrid">
        @foreach(['Total insumos' => $resumen->total, 'Alertas activas' => $resumen->alertas, 'Valor inventario' => 'S/ '.number_format((float) $resumen->valor, 2), 'Stock crítico' => $resumen->critico] as $etiqueta => $valor)
            <section class="inv-metricCard"><h2 class="inv-metricLabel">{{ $etiqueta }}</h2><p class="inv-metricValue">{{ $valor }}</p></section>
        @endforeach
    </div>
    <nav class="inv-tabs" aria-label="Vistas de inventario">
        <a class="inv-tabBtn {{ $vista === 'stock' ? 'inv-tabBtnActive' : '' }}" href="{{ route('inventario') }}" @if($vista === 'stock') aria-current="page" @endif>Stock actual</a>
        <a class="inv-tabBtn {{ $vista === 'movimientos' ? 'inv-tabBtnActive' : '' }}" href="{{ route('inventario', ['vista' => 'movimientos']) }}" @if($vista === 'movimientos') aria-current="page" @endif>Movimientos</a>
    </nav>
    @if($vista === 'stock')
    <form method="get" action="{{ route('inventario') }}" class="inv-filtros-form">
        <input class="inv-searchInput" name="buscar" type="search" value="{{ $buscar }}" maxlength="100" placeholder="Buscar insumo…" aria-label="Buscar insumo">
        <label>Categoría <select name="categoria"><option value="">Todas</option>
            @foreach($categorias as $id => $nombre)<option value="{{ $id }}" @selected($categoria == $id)>{{ $nombre }}</option>@endforeach
        </select></label>
        <label><input type="checkbox" name="alertas" value="1" @checked($soloAlertas)> Solo alertas</label>
        <button type="submit" class="inv-btnGhost">Buscar</button>
        @if($buscar !== '' || $categoria || $soloAlertas)
            <a class="ab-control" href="{{ route('inventario') }}">Limpiar filtros</a>
        @endif
    </form>
    <div class="table-scroll inv-tableWrap" tabindex="0" role="region" aria-label="Tabla de insumos">
        <table class="inv-table">
            <caption class="sr-only">Existencias y reservas de insumos activos</caption>
            <thead><tr><th scope="col" class="inv-th">Insumo</th><th scope="col" class="inv-th">Categoría</th><th scope="col" class="inv-th">Stock</th><th scope="col" class="inv-th">Mínimo</th><th scope="col" class="inv-th">Unidad</th><th scope="col" class="inv-th">Costo unit.</th><th scope="col" class="inv-th">Valor total</th><th scope="col" class="inv-th">Estado</th><th scope="col" class="inv-th">Acciones</th></tr></thead>
            <tbody>
                @forelse($insumos as $insumo)
                    <tr>
                        <th scope="row">@if($insumo->emoji)<span aria-hidden="true">{{ $insumo->emoji }}</span> @endif{{ $insumo->nombre }}
                            @if($insumo->proveedor)<small class="erp-tabla-secundario">{{ $insumo->proveedor }}</small>@endif
                        </th>
                        <td>{{ $insumo->categoria ?? '—' }}</td>
                        <td><strong>{{ $insumo->disponible }} disponible</strong><small class="erp-tabla-secundario">Stock total {{ $insumo->stock }} · Reservado {{ $insumo->reservado }}</small></td>
                        <td>{{ $insumo->stock_minimo }}</td><td>{{ $insumo->abreviatura }}</td>
                        <td>S/ {{ $insumo->costo_unitario }}</td><td>S/ {{ number_format((float) $insumo->valor_total, 2) }}</td>
                        @php($estado = $insumo->stock_minimo > 0 && $insumo->disponible <= $insumo->stock_minimo ? ($insumo->disponible <= $insumo->stock_minimo / 2 ? 'Crítico' : 'Bajo') : 'OK')
                        <td><span class="inv-badge" data-estado="{{ $estado }}">{{ $estado }}</span></td>
                        <td>
                            <a aria-haspopup="dialog" data-dialogo-ruta="inv-modalWide" href="{{ route('inventario.kardex', $insumo->id) }}">Kardex <span class="sr-only">de {{ $insumo->nombre }}</span></a>
                            <a aria-haspopup="dialog" data-dialogo-ruta="inv-modalWide" href="{{ route('inventario.editar', $insumo->id) }}">Editar insumo <span class="sr-only">{{ $insumo->nombre }}</span></a>
                            <details data-dialogo-panel="inv-modal">
                                <summary>Registrar movimiento <span class="sr-only">de {{ $insumo->nombre }}</span></summary>
                                <form method="post" action="{{ route('inventario.movimiento', $insumo->id) }}">
                                    @csrf
                                    <label for="tipo-{{ $insumo->id }}">Tipo</label>
                                    <select id="tipo-{{ $insumo->id }}" name="tipo">
                                        <option value="entrada">Entrada</option><option value="salida">Salida</option>
                                        <option value="merma">Merma</option><option value="ajuste">Ajuste</option>
                                    </select>
                                    <label for="cantidad-{{ $insumo->id }}">Cantidad</label>
                                    <input id="cantidad-{{ $insumo->id }}" name="cantidad" type="number" step="0.001" required>
                                    <label for="motivo-{{ $insumo->id }}">Motivo</label>
                                    <input id="motivo-{{ $insumo->id }}" name="motivo" maxlength="255" required>
                                    <button class="action" type="submit">Guardar</button>
                                </form>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9">No hay insumos activos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('layouts.paginacion', ['paginas' => $insumos])
    @else
        <div class="inv-tableWrap table-scroll" tabindex="0" role="region" aria-label="Movimientos de inventario">
            <table class="inv-table">
                <thead><tr>@foreach(['Fecha', 'Insumo', 'Tipo', 'Cantidad', 'Motivo', 'Usuario'] as $columna)<th class="inv-th" scope="col">{{ $columna }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse($movimientos as $movimiento)
                        <tr><td>{{ $movimiento->fecha }}</td><td>{{ $movimiento->insumo }}</td><td>{{ ucfirst($movimiento->tipo) }}</td><td>{{ $movimiento->cantidad }}</td><td>{{ $movimiento->motivo ?? '—' }}</td><td>{{ $movimiento->responsable ?? '—' }}</td></tr>
                    @empty
                        <tr><td colspan="6">Sin movimientos registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('layouts.paginacion', ['paginas' => $movimientos])
    @endif
</div>
@endsection
