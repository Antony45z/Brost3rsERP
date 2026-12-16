@extends('layouts.erp')
@section('title', 'Compras')
@section('content')
<div class="ab-page ab-compra-lista">
    <header class="ab-header">
        <div><span class="ab-eyebrow">DEL PROVEEDOR AL INVENTARIO</span><h1>Compras</h1><p>Controla lo pedido, lo recibido y lo pagado, cada uno en su momento.</p></div>
        <div class="ab-actions">
            <a class="ab-control" aria-haspopup="dialog" data-dialogo-ruta="ab-dialog" data-dialogo-fragmento="proveedor" href="{{ route('compras.proveedores') }}">Nuevo proveedor</a>
            <a class="ab-primary ab-control ui-icon-action" aria-haspopup="dialog" data-dialogo-ruta="ab-dialog ab-wide" data-dialogo-compra href="{{ route('compras.nueva') }}"><span class="ui-icon ui-icon-plus" aria-hidden="true"></span> Nueva compra</a>
        </div>
    </header>
    <div class="ab-metrics">
        @foreach([
            ['Importe previsto', $metricas->previsto, 'Importe de las compras según los filtros'],
            ['Saldo por pagar', $metricas->pendiente, 'Según los pedidos vigentes del listado'],
            ['Por recuperar', $metricas->recuperar, 'Cancelaciones o devoluciones con dinero pendiente'],
        ] as [$titulo, $monto, $nota])
            <article class="ab-metric"><span>{{ $titulo }}</span><strong>S/ {{ number_format((float) $monto, 2) }}</strong><small>{{ $nota }}</small></article>
        @endforeach
    </div>
    <nav class="ab-tabs" aria-label="Gestión de compras">
        <a class="ab-control" @if(!$verProveedores) aria-current="page" @endif href="{{ route('compras', array_filter(compact('buscar', 'estado'))) }}">Compras</a>
        <a class="ab-control" @if($verProveedores) aria-current="page" @endif href="{{ route('compras', ['vista' => 'proveedores'] + array_filter(compact('buscar', 'estado'))) }}">Proveedores</a>
    </nav>
    @if($verProveedores)
        @include('compras.proveedores-tabla')
    @else
        <section aria-label="Compras">
            <form method="get" action="{{ route('compras') }}" class="ab-toolbar ab-compra-filtros">
                <label>Buscar proveedor o compra<input name="buscar" type="search" maxlength="100" placeholder="Proveedor o número de compra" value="{{ $buscar }}"></label>
                <label>Estado de recepción<select name="estado"><option value="">Todos</option>@foreach($estados as $clave => $etiqueta)<option value="{{ $clave }}" @selected($estado === $clave)>{{ $etiqueta }}</option>@endforeach</select></label>
                <div class="ab-compra-filtro-acciones">
                    <button type="submit">Aplicar filtros</button>
                    @if($buscar !== '' || $estado !== '')<a class="ab-control" href="{{ route('compras') }}">Limpiar</a>@endif
                </div>
            </form>
            <div class="table-scroll ab-tableWrap" tabindex="0" role="region" aria-label="Compras, desliza para ver todas las columnas">
                <table class="ab-table">
                    <thead><tr><th scope="col">Compra / proveedor</th><th scope="col">Recepción</th><th scope="col">Comprobante</th><th scope="col" class="ab-numeric">Previsto</th><th scope="col" class="ab-numeric">Pagado</th><th scope="col" class="ab-numeric">Por pagar</th><th scope="col">Acciones</th></tr></thead>
                    <tbody>
                        @forelse($compras as $compra)
                            <tr><th scope="row">#{{ $compra->id }} · {{ $compra->razon_social }}<small>{{ $compra->fecha }}{{ $compra->flujo_etapas ? '' : ' · Histórico' }}</small></th>
                                <td><span class="ab-pill" data-recepcion="{{ $compra->estado }}">{{ $estados[$compra->estado] ?? $compra->estado }}</span></td>
                                <td>{{ $compra->flujo_etapas ? ($compra->documentos ? $compra->documentos.' '.($compra->documentos === 1 ? 'registrado' : 'registrados') : 'Pendiente') : 'Consultar historial anterior' }}</td>
                                <td class="ab-numeric">S/ {{ number_format((float) $compra->total, 2) }}</td>
                                <td class="ab-numeric">{{ $compra->saldos ? 'S/ '.$compra->saldos['pagado'] : 'Sin conciliar' }}</td>
                                <td class="ab-numeric">{{ $compra->saldos ? 'S/ '.$compra->saldos['pendiente'] : '—' }}
                                    @if($compra->saldos && $compra->saldos['recuperar']->isPositive())<small>Recuperar S/ {{ $compra->saldos['recuperar'] }}</small>@endif
                                </td>
                                <td><a class="ab-control" aria-haspopup="dialog" data-dialogo-ruta="ab-dialog ab-wide" data-dialogo-compra href="{{ route('compras.detalle', $compra->id) }}">Ver detalle <span class="sr-only">de compra {{ $compra->id }}</span></a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="ab-empty">No hay compras con estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('layouts.paginacion', ['paginas' => $compras])
        </section>
    @endif
</div>
@endsection
