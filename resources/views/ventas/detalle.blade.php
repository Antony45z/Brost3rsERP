@extends('layouts.erp')
@section('title', 'Detalle de venta')
@section('content')
<div class="cuenta-pagina">
    <a href="{{ route(auth()->user()->esOperador() ? 'ventas' : 'mesas') }}">Volver a {{ auth()->user()->esOperador() ? 'Ventas' : 'Mesas' }}</a>
    <header class="cuenta-encabezado">
        <div><h1>Venta {{ $registro->codigo }}</h1><p>{{ $registro->fecha }} · {{ ucfirst($registro->estado) }}</p></div>
        @if($comprobante)
            <a class="action" href="{{ route('facturacion', ['abrir' => $comprobante]) }}">Ver comprobante de prueba</a>
        @endif
    </header>
    <div class="cuenta-columnas">
    <section class="cuenta-tarjeta" aria-labelledby="venta-productos">
    <h2 id="venta-productos">Productos vendidos</h2>
    <div class="table-scroll" tabindex="0" role="region" aria-label="Productos vendidos">
        <table>
            <thead><tr><th scope="col">Producto</th><th scope="col">Cantidad</th><th scope="col">Precio unitario</th><th scope="col">Importe</th></tr></thead>
            <tbody>
                @foreach($lineas as $linea)
                    <tr><th scope="row">{{ $linea->nombre }}{{ $linea->pieza_nombre ? ' · '.$linea->pieza_nombre : '' }}</th><td>{{ $linea->cantidad }}</td><td>S/ {{ $linea->precio_unitario }}</td><td>S/ {{ $linea->subtotal }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    </section>
    <section class="cuenta-tarjeta" aria-labelledby="venta-importes">
        <h2 id="venta-importes">Resumen de importes</h2>
        @include('ventas.importes', ['subtotal' => $registro->subtotal, 'descuento' => $registro->descuento, 'total' => $registro->total])
        <h3>Pagos registrados</h3>
        <dl class="pos-importes cuenta-pagos">
            @forelse($pagos as $pago)
                <div><dt>{{ ucfirst($pago->metodo) }}@if($pago->referencia)<small>Ref. {{ $pago->referencia }}</small>@endif</dt><dd>S/ {{ $pago->monto }}</dd></div>
            @empty
                <div><dt>Sin pagos registrados</dt><dd>—</dd></div>
            @endforelse
        </dl>
    </section>
    </div>
    @if($anulable)
        <details class="cuenta-anular">
            <summary>Anular esta venta</summary>
            <form action="{{ route('ventas.anular', $registro->id) }}" method="post">
                @csrf
                <p>Se registrará el reintegro en inventario y el egreso en caja.</p>
                <button type="submit" class="action">Confirmar anulación</button>
            </form>
        </details>
    @endif
</div>
@endsection
