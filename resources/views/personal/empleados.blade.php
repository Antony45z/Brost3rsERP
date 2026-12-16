@extends('layouts.erp')
@section('title', 'Empleados')
@section('content')
<div class="mg-page erp-vista">
    <header class="mg-header"><div><p class="em-eyebrow">GESTIÓN DEL PERSONAL</p><h1>Empleados</h1><p class="mg-note">Administra cuentas, horarios y contratos.</p></div><div class="erp-acciones"><a aria-haspopup="dialog" data-dialogo-ruta="mg-dialog" data-dialogo-fragmento="cuenta" data-dialogo-ficha data-dialogo-cuenta-nueva class="mg-primary ui-icon-action" href="{{ route('personal.nuevo') }}"><span class="ui-icon ui-icon-plus" aria-hidden="true"></span>Nueva cuenta</a></div></header>
    <div data-empleados-lista class="table-scroll mg-scroll" tabindex="0" role="region" aria-label="Cuentas del personal">
        <table class="mg-table">
            <thead><tr><th scope="col">Empleado / DNI</th><th scope="col">Teléfono</th><th scope="col">Rol</th><th scope="col">Acceso al sistema</th><th scope="col">Acciones</th></tr></thead>
            <tbody>
                @forelse($usuarios as $usuario)
                    <tr><th scope="row">{{ $usuario->nombre }} <small class="erp-tabla-secundario">{{ $usuario->numero_documento }}</small></th><td>{{ $usuario->telefono ?? '—' }}</td><td>{{ $roles[$usuario->rol] ?? $usuario->rol }}</td><td>{{ $usuario->activo ? 'Activo' : 'Inactivo' }}</td><td><a aria-haspopup="dialog" data-dialogo-ruta="mg-dialog em-detail" data-dialogo-ficha href="{{ route('personal.empleado', $usuario->id) }}">Ver ficha <span class="sr-only">de {{ $usuario->nombre }}</span></a></td></tr>
                @empty
                    <tr><td colspan="5">Sin empleados registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('layouts.paginacion', ['paginas' => $usuarios])
</div>
@endsection
