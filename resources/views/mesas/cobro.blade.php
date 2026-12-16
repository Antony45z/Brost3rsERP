@extends('layouts.erp')
@section('title', 'Cobro de mesa')
@section('content')
<div class="cuenta-pagina">
    <a href="{{ route('mesas') }}">Volver a Mesas</a>
    <header class="cuenta-encabezado">
        <div>
            <h1>Cobrar {{ $registro->mesa_nombre }}</h1>
            <p>Pedido #{{ $registro->id }} · {{ $registro->cliente ?? 'Clientes varios' }}</p>
        </div>
        <a class="ab-control" href="{{ route('mesas.pedido', $registro->mesa_id) }}">Gestionar pedido</a>
    </header>
    <div class="cuenta-columnas">
        <section class="cuenta-tarjeta" aria-labelledby="cuenta-resumen">
            <h2 id="cuenta-resumen">Consumo pendiente</h2>
            <ul class="cuenta-consumos">
                @foreach($lineas as $linea)
                    <li><span><strong>{{ $linea['cantidad'] }} ×</strong> {{ $linea['nombre'] }}{{ $linea['pieza_nombre'] ? ' · '.$linea['pieza_nombre'] : '' }}</span>
                        <span>S/ {{ number_format((float) $linea['precio'] * $linea['cantidad'], 2) }}</span></li>
                @endforeach
            </ul>
            @if($importes !== null)
                @include('ventas.importes', [
                    'subtotal' => \App\Domain\Decimal::sql($importes['subtotal'], 2),
                    'descuento' => \App\Domain\Decimal::sql($importes['subtotal'] - $importes['total'], 2),
                    'total' => \App\Domain\Decimal::sql($importes['total'], 2),
                    'etiquetaTotal' => 'Total a cobrar',
                ])
            @endif
        </section>
        <section class="cuenta-tarjeta cuenta-cobro" aria-labelledby="cobro-mesa">
            <h2 id="cobro-mesa">Registrar pago</h2>
            @if($habilitado)
                @php($importe = \App\Domain\Decimal::sql($importes['total'], 2))
                <form data-recuperar-cobro data-pedido-cobro="{{ $registro->id }}" action="{{ route('mesas.cobrar', $registro->id) }}" method="post">
                    @csrf
                    <input type="hidden" name="version" value="{{ $registro->version }}">
                    <input type="hidden" name="esperado" value="{{ $importe }}">
                    @include('ventas.pago')
                    <button type="submit" class="pos-finalizeBtn">Cobrar S/ {{ $importe }}</button>
                </form>
            @elseif(!$entrega['completa'])
                <p>{{ !$entrega['coincide'] ? 'Revisa las cantidades del pedido y de Cocina antes de cobrar.' : 'Confirma la entrega de todos los productos en Cocina para habilitar el cobro.' }}</p>
                <a class="ab-control" href="{{ route('cocina', ['buscar' => $registro->mesa_nombre]) }}">Ver mesa en Cocina</a>
            @elseif(!$abierta)
                <p>La caja debe estar abierta para cobrar.</p>
            @else
                <p>Revisa el cliente o su beneficio en el pedido antes de cobrar.</p>
            @endif
        </section>
    </div>
</div>
@endsection
