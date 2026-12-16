@extends('layouts.erp')
@section('title', 'Clientes')
@section('content')
<div class="mg-page erp-vista">
    <header class="mg-header">
        <div><span class="ui-eyebrow">RELACIÓN CON TUS CLIENTES</span><h1>Clientes</h1><p class="mg-note">El DNI es opcional. Registra compras y ofrece beneficios cuando se cumpla la meta.</p></div>
        <a aria-haspopup="dialog" data-dialogo-ruta="mg-dialog" data-dialogo-fragmento="edicion" class="mg-primary ab-control" href="{{ route('clientes.nuevo') }}">Nuevo registro</a>
    </header>
    <form class="mg-search" method="get" action="{{ route('clientes') }}">
        <input name="buscar" aria-label="Buscar por nombre o DNI" placeholder="Buscar por nombre o DNI" type="search" maxlength="100" value="{{ $buscar }}">
        <button type="submit">Buscar</button>
    </form>
    <div class="table-scroll mg-card mg-scroll" tabindex="0" role="region" aria-label="Listado de clientes">
        <table class="mg-table">
            <thead><tr><th scope="col">Nombre / DNI</th><th scope="col">Teléfono</th><th scope="col">Estado</th><th scope="col">Compras pagadas</th><th scope="col">Acumulado</th><th scope="col">Acciones</th></tr></thead>
            <tbody>
                @forelse($clientes as $cliente)
                    <tr><th scope="row">{{ $cliente->nombre }} <small class="erp-tabla-secundario">{{ $cliente->numero_documento ?? '—' }}</small></th><td>{{ $cliente->telefono ?? '—' }}</td><td>{{ $cliente->activo ? 'Activo' : 'Inactivo' }}</td><td>{{ $cliente->compras ?? 0 }}</td><td>S/ {{ number_format((float) ($cliente->acumulado ?? 0), 2) }}</td><td><a aria-haspopup="dialog" data-dialogo-ruta="mg-dialog" data-dialogo-fragmento="edicion" class="ab-control" href="{{ route('clientes.editar', $cliente->id) }}">Editar <span class="sr-only">{{ $cliente->nombre }}</span></a>
                        <a aria-haspopup="dialog" data-dialogo-ruta="mg-dialog em-detail" data-dialogo-fragmento="historial" class="ab-control" href="{{ route('clientes.editar', $cliente->id) }}">Historial y beneficio <span class="sr-only">de {{ $cliente->nombre }}</span></a></td></tr>
                @empty
                    <tr><td colspan="6">Sin clientes para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('layouts.paginacion', ['paginas' => $clientes])
    @if($fidelizacion)
        <section class="mg-card">
            <h2>Beneficio por compras</h2>
            <p class="mg-note">Se habilita al cumplir cualquiera de las metas. Descuenta una unidad del producto elegido; luego empieza un nuevo ciclo.</p>
            <form method="post" action="{{ route('clientes.fidelizacion') }}">
                @csrf
                @method('PUT')
                <div class="mg-fields">
                    <label>Cantidad de compras<input name="compras" type="number" min="1" max="10000" value="{{ old('compras', $fidelizacion->compras) }}" required></label>
                    <label>Monto acumulado (S/)<input name="monto" type="number" min="0.01" step="0.01" value="{{ old('monto', $fidelizacion->monto) }}" required></label>
                    <label>Descuento (%)<input name="porcentaje" type="number" min="0.01" max="100" step="0.01" value="{{ old('porcentaje', $fidelizacion->porcentaje) }}" required></label>
                </div>
                <button class="mg-primary" type="submit">Guardar metas</button>
            </form>
        </section>
    @endif
</div>
@endsection
