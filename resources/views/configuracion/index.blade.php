@extends('layouts.erp')
@section('title', 'Configuración')
@section('content')
<div class="cfg-page">
    <a class="cfg-settingsLink" href="{{ route('facturacion.configuracion') }}">Configurar facturación y comprobantes de prueba →</a>
    <header class="cfg-header">
        <div><span class="cfg-eyebrow">ADMINISTRACIÓN</span><h1>Configuración</h1><p>Cuentas y medios de cobro del negocio.</p></div>
        @include('configuracion.medio', ['empleado' => null])
    </header>
    <section class="cfg-info" aria-labelledby="cfg-info">
        <h2 id="cfg-info">Medios del negocio</h2>
        <p>Registra las cuentas bancarias y los QR de Yape o Plin del local. Los destinos de cada trabajador se gestionan desde su ficha en Empleados.</p>
        <p>Guardar un medio no registra ingresos ni realiza transferencias. Los pagos se confirman por separado con su referencia de operación.</p>
    </section>
    <div class="cfg-listHeader"><h2>Mis medios de cobro y pago</h2><a class="ab-control" href="{{ route('configuracion') }}">Actualizar</a></div>
    <div class="cfg-grid">
        @forelse($medios as $medio)
            @include('configuracion.tarjeta', ['medio' => $medio, 'empleado' => null])
        @empty
            <p class="cfg-empty">Aún no hay medios de cobro o pago registrados.</p>
        @endforelse
    </div>
</div>
@endsection
