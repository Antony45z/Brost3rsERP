@extends('layouts.erp')
@section('title', 'Comprobantes')
@section('content')
<div class="cfg-page erp-vista">
    <header class="cfg-header">
        <div><span class="cfg-eyebrow">MODO DE PRUEBA</span><h1>Comprobantes</h1><p>Boletas, facturas y correcciones de las ventas. Sin validez fiscal.</p></div>
        @if(auth()->user()->esAdministrador())
            <a class="ab-control" aria-haspopup="dialog" data-dialogo-ruta="cfg-dialog fiscal-dialog" href="{{ route('facturacion.configuracion') }}">Configurar FactuSmart</a>
        @endif
    </header>
    <section class="cfg-info">
        <p>Una venta registrada puede tener su comprobante pendiente. Actualizarlo conserva la venta y su solicitud; no vuelve a cobrar.</p>
        <p>Una baja o nota de crédito se sigue aquí. La anulación comercial de la venta se realiza por separado, cuando la corrección esté confirmada.</p>
    </section>
    <form class="fiscal-search" method="get" action="{{ route('facturacion') }}">
        <label>Buscar comprobante<input name="buscar" type="search" maxlength="150" placeholder="Venta, serie, DNI, RUC o nombre" value="{{ $buscar }}"></label>
        <button type="submit">Buscar</button>
    </form>
    <div class="fiscal-list" aria-label="Comprobantes electrónicos de prueba">
        @forelse($documentos as $documento)
            <article class="fiscal-card">
                <div>
                    <h2>{{ $documento->serie_numero ?? (['01' => 'Factura', '03' => 'Boleta', '07' => 'Nota de crédito'][$documento->tipo].' pendiente') }} · {{ $documento->codigo }}</h2>
                    <p>{{ $estados[$documento->estado] ?? $documento->estado }} · S/ {{ $documento->total }} · Venta {{ $documento->venta_estado }}</p>
                    <p>{{ $documento->receptor_nombre ?? 'Consumidor final' }} {{ $documento->receptor_numero }} · {{ $documento->creado_en }}</p>
                </div>
                <a class="action" aria-haspopup="dialog" data-dialogo-ruta="cfg-dialog fiscal-dialog" @if(strtolower($documento->id) === $abrir) data-dialogo-al-cargar @endif href="{{ route('facturacion.detalle', $documento->id) }}">Ver detalle <span class="sr-only">de {{ $documento->serie_numero ?? $documento->codigo }}</span></a>
            </article>
        @empty
            <p>{{ $buscar === '' ? 'Sin comprobantes guardados.' : 'No se encontraron comprobantes.' }}</p>
        @endforelse
    </div>
    @include('layouts.paginacion', ['paginas' => $documentos])
</div>
@endsection
