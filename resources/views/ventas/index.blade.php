@extends('layouts.erp')
@section('title', 'Ventas')
@section('content')
    <h1 class="sr-only">Ventas</h1>
    @if($abierta)
        <form class="pos-container laravel-pos pos-directa" data-pos-directa data-recuperar-cobro data-recetas="{{ $recetasPos->toJson() }}" method="post" action="{{ route('ventas.guardar') }}">
            @csrf
            <input type="hidden" name="esperado">
            <input type="hidden" name="solicitud" value="{{ old('solicitud', $solicitud) }}">
            <section class="pos-cart" aria-labelledby="pos-venta">
                <h2 id="pos-venta">Venta directa</h2>
                <div class="campos">
                    <label for="tipo-venta">Modalidad</label>
                    <select id="tipo-venta" name="tipo">
                        @foreach(['local' => 'Local', 'llevar' => 'Para llevar', 'delivery' => 'Delivery'] as $valor => $texto)
                            <option value="{{ $valor }}" @selected(old('tipo') === $valor)>{{ $texto }}</option>
                        @endforeach
                    </select>
                    @include('ventas.cliente', ['ventaDirecta' => true])
                </div>
                @include('ventas.carrito')
                <dl class="pos-importes" data-pos-total hidden>
                    <div><dt>Subtotal</dt><dd data-pos-importe>S/ 0.00</dd></div>
                    <div data-pos-descuento-fila hidden><dt>Descuento</dt><dd data-pos-descuento></dd></div>
                    <div class="pos-importe-total"><dt>Total</dt><dd data-pos-total-final>S/ 0.00</dd></div>
                </dl>
            </section>
            @include('ventas.catalogo')
            <section class="pos-numpadWrapper" aria-labelledby="pos-cobro">
                <h2 id="pos-cobro" tabindex="-1">Cobro</h2>
                <div class="campos">@include('ventas.pago')</div>
                <p class="pos-error-stock" role="status" data-pos-stock hidden></p>
                <button type="submit" class="pos-finalizeBtn" data-pos-registrar @disabled($productos->isEmpty())>Registrar venta</button>
            </section>
            <div class="pos-resumen-movil">
                <span>Total <strong data-pos-resumen-movil>S/ 0.00</strong></span>
                <a class="ab-control" href="#pos-cobro">Ir a cobro</a>
            </div>
        </form>
    @else
        <p>Abre una sesión en <a href="{{ route('caja') }}">Caja</a> para registrar ventas.</p>
    @endif
    @if($abierta)
        @push('scripts')
            @include('layouts.script', ['script' => 'ventas-pos'])
        @endpush
    @endif
    <section class="seccion">
        <h2>Historial de ventas</h2>
        <div class="table-scroll" tabindex="0" role="region" aria-label="Historial de ventas">
            <table>
                <thead><tr><th scope="col">Venta</th><th scope="col">Fecha</th><th scope="col">Total</th><th scope="col">Estado</th></tr></thead>
                <tbody>
                    @forelse($ventas as $venta)
                        <tr><th scope="row"><a href="{{ route('ventas.detalle', $venta->id) }}">{{ $venta->codigo }}</a></th><td>{{ $venta->fecha }}</td><td>S/ {{ $venta->total }}</td><td>{{ ucfirst($venta->estado) }}</td></tr>
                    @empty
                        <tr><td colspan="4">Sin ventas registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('layouts.paginacion', ['paginas' => $ventas])
    </section>
@endsection
