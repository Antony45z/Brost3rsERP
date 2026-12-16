@extends('layouts.erp')
@section('title', 'Kardex')
@section('content')
<div class="inv-page erp-vista">
    <p data-dialogo-omitir><a href="{{ route('inventario') }}">Volver a Inventario</a></p>
    <header class="inv-header"><div><h1 class="inv-pageTitle">Kardex de {{ $insumo->nombre }}</h1></div></header>
    <p>Stock {{ $insumo->stock }} {{ $insumo->abreviatura }} · Reservado {{ $insumo->reservado }}</p>
    <div class="table-scroll inv-tableWrap" tabindex="0" role="region" aria-label="Movimientos del insumo">
        <table class="inv-table">
            <thead><tr><th scope="col">Fecha</th><th scope="col">Movimiento</th><th scope="col">Cantidad</th><th scope="col">Saldo</th><th scope="col">Usuario</th></tr></thead>
            <tbody>
                @forelse($movimientos as $movimiento)
                    <tr><td>{{ $movimiento->fecha }}</td><th scope="row">{{ ucfirst($movimiento->tipo) }} · {{ $movimiento->motivo }}</th><td>{{ $movimiento->cantidad }}</td><td>{{ $movimiento->stock_resultante }}</td><td>{{ $movimiento->nombre }}</td></tr>
                @empty<tr><td colspan="5">No hay movimientos registrados.</td></tr>@endforelse
            </tbody>
        </table>
    </div>
    @include('layouts.paginacion', ['paginas' => $movimientos])
</div>
@endsection
