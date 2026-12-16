@extends('layouts.erp')
@section('title', 'Constancias de pago')
@section('content')
<div class="cfg-page erp-vista">
    <header class="cfg-header"><div><h1>Constancias de pago</h1><p>Consulta los pagos registrados y descarga su constancia interna.</p></div></header>
    <section class="cfg-info"><p>Estas constancias documentan pagos existentes. No son facturas ni boletas formales de remuneraciones y no generan otro egreso.</p></section>
    @if($pagos->isNotEmpty())<p class="cfg-status" role="status">Pagos registrados: {{ $pagos->total() }}.</p>@endif
    <div class="fiscal-list" aria-label="Constancias de pagos laborales">
        @forelse($pagos as $pago)
            <article class="fiscal-card">
                <h2>{{ $pago->mes }} · S/ {{ $pago->monto }}</h2>
                <p>{{ $pago->nombre }} · {{ ucfirst($pago->tipo) }} · {{ ucfirst($pago->estado) }} · {{ \Carbon\CarbonImmutable::parse($pago->fecha)->format('d/m/Y') }}</p>
                <a href="{{ route('laboral.constancia', $pago->id) }}">Descargar constancia <span class="sr-only">del pago {{ $pago->id }}</span></a>
            </article>
        @empty
            <p>No hay pagos registrados.</p>
        @endforelse
    </div>
    @include('layouts.paginacion', ['paginas' => $pagos])
</div>
@endsection
