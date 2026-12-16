@extends('layouts.erp')
@section('title', $usuario ? 'Ficha de empleado' : 'Nueva cuenta')
@section('content')
<div class="mg-page em-page">
    <p data-dialogo-omitir><a href="{{ route('personal.empleados') }}">Volver a Empleados</a></p>
    <h1>{{ $usuario?->nombre ?? 'Nueva cuenta' }}</h1>
    @if($usuario)
        <div class="em-ficha" data-em-ficha>
            <div class="em-tabs" data-em-tabs hidden aria-label="Secciones de la ficha">
                @foreach(['acceso' => 'Datos y acceso', 'contratos' => 'Contratos', 'horario' => 'Horarios y asistencia', 'pagos' => 'Pagos'] as $clave => $etiqueta)
                    <button type="button" class="em-tab" id="em-tab-{{ $clave }}" data-em-pestana="{{ $clave }}" aria-controls="em-panel-{{ $clave }}">{{ $etiqueta }}</button>
                @endforeach
            </div>
            <section class="em-panel" id="em-panel-acceso" data-em-panel="acceso" aria-labelledby="em-tab-acceso">
                <div class="em-panelHeader"><h3>Datos y acceso</h3>
    @endif
    <details class="form-panel" data-dialogo-fragmento="cuenta" data-dialogo-panel="mg-dialog"
        @if(!$usuario || $errors->hasAny(['nombre', 'numero_documento', 'rol', 'telefono', 'direccion', 'email', 'password', 'activo'])) open @endif>
        <summary>{{ $usuario ? 'Editar datos' : 'Registrar empleado' }}</summary>
        <form method="post" action="{{ $usuario ? route('personal.actualizar', $usuario->id) : route('personal.guardar') }}">
            @csrf
            @if($usuario) @method('PUT') @endif
            <div class="mg-fields em-editar-grid">
                <label class="erp-campo" for="dni">DNI de acceso
                    <input id="dni" name="numero_documento" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" required value="{{ old('numero_documento', $usuario->numero_documento ?? '') }}">
                </label>
                <label class="erp-campo" for="nombre">Nombre completo
                    <input id="nombre" name="nombre" maxlength="100" required value="{{ old('nombre', $usuario->nombre ?? '') }}">
                </label>
                <label class="erp-campo" for="rol">Rol de acceso
                    <select id="rol" name="rol">
                        @foreach($roles as $codigo => $rol)
                            <option value="{{ $codigo }}" @selected(old('rol', $usuario->rol ?? 'empleado') === $codigo)>{{ $rol }}</option>
                        @endforeach
                    </select>
                    @if($usuario)<small>Cambiar el rol cierra sus sesiones actuales.</small>@endif
                </label>
                @include('personal.contacto', ['registro' => $usuario])
                <label class="erp-campo" for="clave">{{ $usuario ? 'Contraseña inicial o nueva' : 'Contraseña inicial' }}
                    <input id="clave" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="128" @required(!$usuario)>
                    @if($usuario)<small>Al editar, déjala vacía para conservarla.</small>@endif
                </label>
            </div>
            <label class="em-check"><input type="checkbox" name="activo" value="1" @checked(old('activo', $errors->isEmpty() && ($usuario->activo ?? true)))> Cuenta activa</label>
            <div class="mg-actions">
                <button class="mg-primary" type="submit">Guardar datos</button>
            </div>
        </form>
    </details>
    @if($usuario)
                </div>
                <dl class="em-infoGrid">
                    @foreach(['Nombre' => $usuario->nombre, 'Rol' => $roles[$usuario->rol] ?? $usuario->rol, 'DNI de acceso' => $usuario->numero_documento, 'Teléfono' => $usuario->telefono, 'Dirección' => $usuario->direccion] as $titulo => $valor)
                        <div><dt>{{ $titulo }}</dt><dd>{{ $valor ?: '—' }}</dd></div>
                    @endforeach
                    <div><dt>Cuenta</dt><dd><span class="em-badge" data-state="{{ $usuario->activo ? 'success' : 'muted' }}">{{ $usuario->activo ? 'Activa' : 'Desactivada' }}</span></dd></div>
                </dl>
                @include('personal.seguridad')
            </section>
            <section class="em-panel" id="em-panel-contratos" data-em-panel="contratos" aria-labelledby="em-tab-contratos">
                @include('laboral.contratos-panel')
            </section>
            <section class="em-panel" id="em-panel-horario" data-em-panel="horario" aria-labelledby="em-tab-horario">
                @include('personal.horario')
                @include('personal.asistencias', ['tituloAsistencia' => 'Asistencia', 'notaAsistencia' => 'Hasta 90 turnos. Las horas registradas no descuentan ni modifican el sueldo automáticamente.'])
            </section>
            <section class="em-panel" id="em-panel-pagos" data-em-panel="pagos" aria-labelledby="em-tab-pagos">
                @include('laboral.pagos-panel')
            </section>
        </div>
    @endif
</div>
@endsection
