@extends('layouts.erp')
@section('title', 'Detalle de compra')
@section('content')
<div class="ab-page erp-vista ab-compra-detalle">
    <p data-dialogo-omitir><a href="{{ route('compras') }}">Volver a Compras</a></p>
    <h1>Compra #{{ $actual->id }}</h1>
    <p class="ab-compra-identidad">
        <strong>{{ $actual->razon_social }}</strong>
        <span class="ab-help">{{ $actual->fecha }}</span>
        <span class="ab-pill" data-recepcion="{{ $actual->estado }}">{{ ['pendiente'=>'Borrador','pedido'=>'Pedido','parcial'=>'Recepción parcial','recibida'=>'Recibida','cerrada'=>'Pendiente cancelado','anulada'=>'Cancelada'][$actual->estado] ?? $actual->estado }}</span>
    </p>
    @if($actual->flujo_etapas)
        <section class="ab-actions" aria-label="Operaciones de la compra">
            @if($actual->estado === 'pendiente')
                <a aria-haspopup="dialog" data-dialogo-ruta="ab-dialog ab-wide" class="ab-control ab-primary" href="{{ route('compras.editar', $actual->id) }}">Editar borrador</a>
            @endif
            @if(in_array($actual->estado, ['pedido', 'parcial']))
                @include('compras.mercaderia', ['accion' => 'recepcion', 'titulo' => 'Recibir insumos', 'saldo' => 'por_recibir'])
            @endif
            @if(in_array($actual->estado, ['parcial', 'recibida', 'cerrada']) && $lineas->where('por_devolver', '>', 0)->isNotEmpty())
                @include('compras.mercaderia', ['accion' => 'devolucion', 'titulo' => 'Devolver insumos', 'saldo' => 'por_devolver'])
            @endif
            @if(in_array($actual->estado, ['pendiente', 'pedido', 'parcial']))
                <details class="form-panel" data-dialogo-panel="ab-dialog">
                    <summary>Cancelar pendiente</summary>
                    <form method="post" action="{{ route('compras.cerrar', $actual->id) }}">
                        @csrf
                        <input type="hidden" name="version" value="{{ $actual->version }}">
                        <label for="motivo-cierre">Motivo</label>
                        <input id="motivo-cierre" name="motivo" maxlength="500" required>
                        <button class="action" type="submit">Confirmar cancelación</button>
                    </form>
                </details>
            @endif
            @if(($actual->estado !== 'pendiente' && $saldos['pendiente']->isPositive()) || $saldos['recuperar']->isPositive())
                @include('compras.pago')
            @endif
            @include('compras.documento')
        </section>
    @else
        <p class="ab-summary">Compra del flujo anterior. Se conserva para consulta; sus pagos no se deducen de su estado de recepción.</p>
    @endif
    <div class="ab-metrics">
        <article class="ab-metric"><span>Importe previsto</span><strong>S/ {{ $actual->total }}</strong><small>Vigente: S/ {{ $saldos['vigente']->toScale(2) }}</small></article>
        @if($actual->flujo_etapas)
            @php($recibidas = $lineas->filter(fn ($linea) => $linea->recibida > 0)->count())
            <article class="ab-metric"><span>Líneas con recepción</span><strong>{{ $recibidas }} de {{ $lineas->count() }}</strong><small>El detalle muestra cantidad y unidad por insumo.</small></article>
        @endif
        <article class="ab-metric"><span>Pagado neto</span><strong>{{ $actual->flujo_etapas ? 'S/ '.$saldos['pagado']->toScale(2) : 'Sin conciliar' }}</strong><small>Pagos menos reembolsos registrados</small></article>
        <article class="ab-metric"><span>Saldo por pagar</span><strong>{{ $actual->flujo_etapas ? 'S/ '.$saldos['pendiente']->toScale(2) : '—' }}</strong><small>Por recuperar: {{ $actual->flujo_etapas ? 'S/ '.$saldos['recuperar']->toScale(2) : '—' }}</small></article>
    </div>
    @if($actual->observacion)<p class="ab-summary">{{ $actual->observacion }}</p>@endif
    <div class="table-scroll ab-tableWrap" tabindex="0" role="region" aria-label="Insumos de la compra">
        <table class="ab-table">
            <thead><tr><th scope="col">Insumo</th><th scope="col">Solicitado</th><th scope="col">Recibido</th><th scope="col">Devuelto</th><th scope="col">Costo por unidad base</th><th scope="col">Subtotal</th></tr></thead>
            <tbody>
                @foreach($lineas as $linea)
                    <tr><th scope="row">{{ $linea->nombre }}<small>{{ $linea->presentacion ?: $linea->abreviatura }} · factor {{ $linea->factor }}</small></th><td>{{ $linea->cantidad }} {{ $linea->abreviatura }}</td><td>{{ $linea->recibida }}</td><td>{{ $linea->devuelta }}</td><td>S/ {{ $linea->costo_unitario }}</td><td>S/ {{ $linea->subtotal }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="ab-detailSections">
        <section>
            <h3>Recepciones</h3>
            <div class="ab-list">@forelse($recepciones as $recepcion)
                <article><strong>Recepción #{{ $recepcion->id }}</strong><small>{{ $recepcion->fecha }} · {{ $recepcion->usuario_nombre }}</small><p>{{ $recepcion->notas }}</p></article>
            @empty <p class="ab-help">Sin registros.</p> @endforelse</div>
        </section>
        <section>
            <h3>Pagos y reembolsos</h3>
            <div class="ab-list">@forelse($pagos as $pago)
                <article><strong>{{ ucfirst($pago->tipo) }} · S/ {{ $pago->monto }}</strong>
                    <p>{{ $pago->metodo }} · {{ $pago->origen_resumen ?? 'Caja' }}</p>
                    <small>{{ $pago->fecha }} · {{ $pago->usuario_nombre }} · {{ $pago->referencia ?? '' }}</small>
                    @if($pago->comprobante_id)<a href="{{ route('compras.archivo', $pago->comprobante_id) }}">Descargar voucher</a>@endif
                </article>
            @empty <p class="ab-help">Sin registros.</p> @endforelse</div>
        </section>
        <section>
            <h3>Comprobantes del proveedor</h3>
            <div class="ab-list">@forelse($documentos as $documento)
                <article><strong>{{ ucfirst(str_replace('_', ' ', $documento->tipo)) }} {{ $documento->serie }}-{{ $documento->numero }}</strong><p>S/ {{ $documento->total }} · {{ $documento->fecha }}</p>
                    @if($documento->archivo_id)<a href="{{ route('compras.archivo', $documento->archivo_id) }}">Descargar copia</a>@endif
                </article>
            @empty <p class="ab-help">Sin registros.</p> @endforelse</div>
            <p class="ab-help">Total documentado: S/ {{ $saldos['documentado']->toScale(2) }}. Los documentos no modifican automáticamente los costos acordados del pedido.</p>
        </section>
        <section>
            <h3>Devoluciones</h3>
            <div class="ab-list">@forelse($devoluciones as $devolucion)
                <article><strong>Devolución #{{ $devolucion->id }} · S/ {{ $devolucion->total }}</strong><p>{{ $devolucion->motivo }}</p><small>{{ $devolucion->fecha }} · {{ $devolucion->usuario_nombre }}</small></article>
            @empty <p class="ab-help">Sin registros.</p> @endforelse</div>
        </section>
        <section>
            <h3>Actividad</h3>
            <div class="ab-list">@forelse($historial as $evento)
                <article><strong>{{ ucfirst(str_replace('_', ' ', $evento->accion)) }}</strong><p>{{ $evento->detalle }}</p><small>{{ $evento->fecha }} · {{ $evento->usuario_nombre }}</small></article>
            @empty <p class="ab-help">Sin registros.</p> @endforelse</div>
        </section>
    </div>
</div>
@endsection
