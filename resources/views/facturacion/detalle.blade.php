@extends('layouts.erp')
@section('title', 'Comprobante')
@section('content')
<div class="cfg-page erp-vista">
    <p data-dialogo-omitir><a href="{{ route('facturacion') }}">Volver a Comprobantes</a></p>
    <header class="cfg-header"><div><h1>{{ ['01' => 'Factura', '03' => 'Boleta', '07' => 'Nota de crédito'][$documento->tipo] }} {{ $documento->serie_numero ?? 'pendiente' }}</h1></div></header>
    <p>Documento de prueba · <a href="{{ route('ventas.detalle', $documento->venta_id) }}">Venta {{ $documento->codigo }}</a> · S/ {{ $documento->total }}</p>
    <p>Estado: <strong>{{ $estados[$documento->estado] ?? $documento->estado }}</strong></p>
    @if($documento->ultimo_error)<p class="notice error" role="status">{{ $documento->ultimo_error }}</p>@endif
    @if($documento->reemplaza_id)
        <p><a aria-haspopup="dialog" data-dialogo-ruta="cfg-dialog fiscal-dialog" href="{{ route('facturacion.detalle', $documento->reemplaza_id) }}">Ver el comprobante corregido</a></p>
    @elseif(!$documento->corregible)
        <form method="post" action="{{ route('facturacion.sincronizar', $documento->id) }}">
            @csrf
            <button class="action" type="submit">{{ $documento->external_id ? 'Consultar estado' : 'Enviar a FactuSmart' }}</button>
        </form>
    @endif
    @if($documento->external_id)
        <p class="acciones">
            <a href="{{ route('facturacion.archivo', [$documento->id, 'pdf']) }}">PDF</a>
            <a href="{{ route('facturacion.archivo', [$documento->id, 'pdf', 'formato' => 'ticket']) }}">PDF ticket</a>
            <a href="{{ route('facturacion.archivo', [$documento->id, 'xml']) }}">XML</a>
            @if(in_array($documento->estado, ['05', '07', '11']))<a href="{{ route('facturacion.archivo', [$documento->id, 'cdr']) }}">CDR</a>@endif
        </p>
        @if(in_array($documento->estado, ['01', '09']) && $documento->vigente)
            <form method="post" action="{{ route('facturacion.reenviar', $documento->id) }}">
                @csrf
                <button type="submit">Reenviar el mismo comprobante</button>
            </form>
        @endif
    @endif
    @if($baja)
        <p>Baja: {{ ucfirst($baja->estado) }}{{ $baja->ticket ? ' · '.$baja->ticket : '' }}.</p>
        @if($baja->ultimo_error)<p>{{ $baja->ultimo_error }}</p>@endif
        @if(auth()->user()->esAdministrador())
            @if($baja->estado === 'incierta' && !$baja->ticket)
                <details class="form-panel seccion" data-dialogo-panel="cfg-dialog">
                    <summary>Recuperar ticket de baja</summary>
                    <form method="post" action="{{ route('facturacion.baja.ticket', $documento->id) }}">
                        @csrf
                        <p>Busca el ticket en FactuSmart. Al vincularlo se comprueba que incluya este comprobante.</p>
                        <label for="ticket-baja">Ticket de baja</label>
                        <input id="ticket-baja" name="ticket" maxlength="80" pattern="[A-Za-z0-9_\-]+" required>
                        <button class="action" type="submit">Consultar y vincular</button>
                    </form>
                </details>
            @else
                <form method="post" action="{{ route('facturacion.baja.estado', $documento->id) }}">
                    @csrf
                    <button type="submit">Actualizar baja</button>
                </form>
            @endif
        @endif
    @endif
    @if($nota)<p><a aria-haspopup="dialog" data-dialogo-ruta="cfg-dialog fiscal-dialog" href="{{ route('facturacion.detalle', $nota) }}">Ver nota de crédito vinculada</a></p>@endif
    @if(auth()->user()->esAdministrador() && !$documento->original_id && $documento->vigente)
        @if($documento->corregible || $documento->estado === '09')
            <details class="form-panel seccion" data-dialogo-panel="cfg-dialog">
                <summary>Corregir datos fiscales</summary>
                <form action="{{ route('facturacion.corregir', $documento->id) }}" method="post">
                    @csrf
                    @include('facturacion.receptor')
                    <button class="action" type="submit">Guardar solicitud corregida</button>
                </form>
            </details>
        @endif
        @if(!$baja && !$nota && in_array($documento->estado, ['05', '07']))
            @foreach(($documento->estado === '05' ? ['baja' => 'Solicitar baja', 'nota' => 'Crear nota de crédito'] : ['nota' => 'Crear nota de crédito']) as $accion => $texto)
                <details class="form-panel seccion" data-dialogo-panel="cfg-dialog">
                    <summary>{{ $texto }}</summary>
                    <form action="{{ route('facturacion.'.$accion, $documento->id) }}" method="post">
                        @csrf
                        <label for="motivo-{{ $accion }}">Motivo</label>
                        <input id="motivo-{{ $accion }}" name="motivo" minlength="8" maxlength="200" required>
                        <button class="action" type="submit">{{ $texto }}</button>
                    </form>
                </details>
            @endforeach
        @endif
    @endif
    <section class="seccion">
        <h2>Historial</h2>
        <ul>@foreach($eventos as $evento)<li>{{ $evento->fecha }} · {{ $evento->detalle }}</li>@endforeach</ul>
    </section>
</div>
@endsection
