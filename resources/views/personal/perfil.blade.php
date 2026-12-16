@extends('layouts.erp')
@section('title', 'Mi perfil')
@section('content')
<div class="pf-page">
    <header class="pf-header">
        <p class="pf-eyebrow">MI CUENTA</p>
        <h1>Mi perfil</h1>
        <p>Actualiza tu información de contacto y tu fotografía.</p>
    </header>
    <form method="post" enctype="multipart/form-data" action="{{ route('perfil.actualizar') }}">
        @csrf
        @method('PUT')
        <div class="pf-grid">
            <section class="pf-card pf-account" aria-labelledby="perfil-cuenta">
                <div class="pf-avatar" aria-hidden="true">
                    @if($foto)<img src="{{ route('perfil.foto', $foto) }}" alt="" width="88" height="88">
                    @else<span>{{ mb_substr($usuario->nombre, 0, 1) }}</span>@endif
                </div>
                <h2 id="perfil-cuenta">{{ $usuario->nombre }}</h2><span class="pf-role">{{ $rol }}</span>
                <div class="pf-photoControls">
                    <h3>Fotografía de perfil</h3>
                    <label for="perfil-foto">Elegir fotografía</label>
                    <input id="perfil-foto" type="file" name="foto" data-foto-previa accept="image/png,image/jpeg" aria-describedby="perfil-foto-ayuda">
                    <canvas data-foto-lienzo aria-label="Vista previa de la fotografía" role="img" hidden></canvas>
                    <p data-foto-estado role="status"></p>
                    @if($foto)<label><input type="checkbox" name="quitar_foto" value="1"> Quitar foto actual</label>@endif
                    <p class="pf-help" id="perfil-foto-ayuda">PNG o JPEG, hasta 2 MB.</p>
                </div>
                <div class="pf-access">
                    <span>DNI de acceso</span><strong>{{ $usuario->numero_documento }}</strong>
                    <p>Los datos de acceso y permisos los gestiona el administrador.</p>
                </div>
                <a class="pf-secondary" href="{{ route('laboral.constancias') }}">Mis constancias de pago</a>
            </section>
            <section class="pf-card pf-details" aria-labelledby="perfil-datos">
                <header class="pf-cardHeader"><h2 id="perfil-datos">Información personal</h2><p>Estos datos pertenecen a tu cuenta.</p></header>
                <label for="perfil-nombre">Nombre
                    <input id="perfil-nombre" name="nombre" value="{{ old('nombre', $usuario->nombre) }}" maxlength="100" autocomplete="name" required>
                </label>
                @include('personal.contacto', ['registro' => $usuario])
                <details class="pf-seguridad" @if($errors->hasAny(['current_password', 'password'])) open @endif>
                    <summary>Cambiar contraseña</summary>
                    <div class="campos">
                        <label for="actual">Contraseña actual<input id="actual" name="current_password" type="password" autocomplete="current-password" maxlength="128"></label>
                        <label for="password">Contraseña nueva<input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="128"></label>
                        <label for="confirmacion">Repite la contraseña nueva<input id="confirmacion" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="128"></label>
                    </div>
                </details>
                <div class="pf-formActions"><button class="pf-secondary" type="reset">Descartar cambios</button><button class="pf-primary" type="submit">Guardar cambios</button></div>
            </section>
        </div>
    </form>
    <section class="pf-card pf-asistencia" aria-labelledby="asistencia">
        <h2 id="asistencia">Asistencia</h2>
        @if($estado['abierta'])
            <p>Entrada registrada el {{ \Carbon\CarbonImmutable::parse($estado['abierta']->entrada, 'UTC')->setTimezone('America/Lima')->format('d/m/Y H:i') }}.</p>
        @elseif($estado['vigente'])
            <p>Turno disponible: {{ $estado['vigente']['inicio']->format('d/m/Y H:i') }} a {{ $estado['vigente']['fin']->format('d/m/Y H:i') }}, hora de Lima.</p>
        @endif
        @if($estado['siguiente'] || ($estado['abierta'] && $estado['vigente']))
            @php($turno = $estado['abierta'] && $estado['vigente'] ? $estado['vigente'] : $estado['siguiente'])
            <p>Próximo turno: {{ $turno['inicio']->format('d/m/Y H:i') }}. Podrás marcar desde las {{ $turno['desde']->format('H:i') }}, hora de Lima.</p>
        @elseif(!$estado['vigente'] && !$estado['abierta'])
            <p>Tu cuenta no tiene un turno programado para los próximos siete días.</p>
        @endif
        <p>La entrada se habilita 15 minutos antes del turno. La tardanza cuenta desde el minuto 11.</p>
        @if($estado['abierta'] || $estado['vigente'])
            <form method="post" action="{{ route('personal.asistencia') }}">
                @csrf
                <button class="action" type="submit" name="accion" value="{{ $estado['abierta'] ? 'salida' : 'entrada' }}">{{ $estado['abierta'] ? 'Marcar salida' : 'Marcar entrada' }}</button>
            </form>
        @else
            <p><a href="{{ route('perfil') }}">Actualizar horario disponible</a></p>
        @endif
    </section>
    <section class="seccion">
        @include('personal.asistencias')
    </section>
</div>
@endsection
