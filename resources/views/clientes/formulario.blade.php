@extends('layouts.erp')
@section('title', $registro ? 'Ficha de cliente' : 'Nuevo cliente')
@section('content')
<div class="erp-formulario">
    <p data-dialogo-omitir><a href="{{ route('clientes') }}">Volver a Clientes</a></p>
    <section data-dialogo-fragmento="edicion">
    <h1>{{ $registro ? 'Editar registro' : 'Nuevo registro' }}</h1>
    <form class="form-panel" method="post" action="{{ $registro ? route('clientes.actualizar', $registro->id) : route('clientes.guardar') }}">
        @csrf
        @if($registro) @method('PUT') @endif
        <label for="nombre">Nombre</label>
        <input id="nombre" name="nombre" maxlength="150" value="{{ old('nombre', $registro->nombre ?? '') }}" required>
        <label for="dni">DNI (opcional)</label>
        <input id="dni" name="numero_documento" inputmode="numeric" maxlength="8" pattern="[0-9]{8}" value="{{ old('numero_documento', $registro->numero_documento ?? '') }}">
        @include('personal.contacto', ['maxCorreo' => 100])
        <label><input type="checkbox" name="activo" value="1" @checked(old('activo', $errors->isEmpty() && ($registro->activo ?? true)))> Cliente activo</label>
        <button class="action" type="submit">Guardar cliente</button>
    </form>
    </section>
    @if($registro)
        <div data-dialogo-fragmento="historial">
        <h2 data-dialogo-titulo>{{ $registro->nombre }}</h2>
        <section class="seccion">
            <div class="mg-card">
                <h3>{{ $beneficio['disponible'] ? 'Beneficio disponible' : 'Progreso hacia el siguiente beneficio' }}</h3>
                @if(!$beneficio['config'])
                    <p class="mg-note">El beneficio aún no está configurado.</p>
                @elseif(!$registro->activo || $registro->tipo_documento !== 'DNI' || !preg_match('/\A[0-9]{8}\z/', $registro->numero_documento ?? ''))
                    <p class="mg-note">Para usar el beneficio, la cuenta debe estar activa y tener un DNI válido.</p>
                @elseif($beneficio['disponible'])
                    <p class="mg-note">Aplica {{ $beneficio['config']->porcentaje }} % de descuento en una unidad al cobrar.</p>
                @else
                    <p class="mg-note">Faltan {{ max(0, $beneficio['config']->compras - $beneficio['compras']) }} compras o S/ {{ number_format(max(0, $beneficio['config']->monto - $beneficio['monto']), 2) }} en ventas para alcanzar el beneficio.</p>
                @endif
            </div>
        </section>
        <section class="seccion">
            <h3 class="mg-history">Historial de compras</h3>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Compras del cliente">
                <table>
                    <thead><tr><th scope="col">Venta</th><th scope="col">Fecha</th><th scope="col">Productos</th><th scope="col">Subtotal</th><th scope="col">Descuento</th><th scope="col">Total</th><th scope="col">Estado</th><th scope="col">Atendido por</th></tr></thead>
                    <tbody>
                        @forelse($historial as $venta)
                            <tr><th scope="row">{{ $venta->codigo }}</th><td>{{ $venta->fecha }}</td><td>{{ $productosVenta->get($venta->id, collect())->map(fn ($p) => $p->cantidad.' × '.$p->nombre.($p->pieza_nombre ? ' · '.$p->pieza_nombre : ''))->implode(', ') ?: '—' }}</td>
                                <td>S/ {{ $venta->subtotal }}</td><td>S/ {{ $venta->descuento }}{{ $venta->plato_beneficio ? ' · '.$venta->plato_beneficio : '' }}</td>
                                <td>S/ {{ $venta->total }}</td><td>{{ ucfirst($venta->estado) }}</td><td>{{ $venta->atendido_por ?? '—' }}</td></tr>
                        @empty
                            <tr><td colspan="8">Sin compras registradas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('layouts.paginacion', ['paginas' => $historial])
        </section>
        </div>
    @endif
</div>
@endsection
