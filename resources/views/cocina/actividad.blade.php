@extends('layouts.erp')
@section('title','Actividad de la tanda')
@section('content')
<div class="ck-page" data-dialogo-fragmento="actividad">
    <h1>Actividad · tanda #{{ $registro->id }}</h1>
    @php($acciones = \App\Domain\Mesas\Cocina::ESTADOS + ['reduccion' => 'Cantidad reducida', 'migrado' => 'Incorporado al instalar Cocina'])
    <div class="ck-actividad-lista">
    @foreach($eventos as $evento)
        @php($fecha = \Illuminate\Support\Carbon::parse($evento->fecha, 'America/Lima')->locale('es'))
        <article>
            <strong>{{ $acciones[$evento->accion] ?? ucfirst(str_replace('_', ' ', $evento->accion)) }}@if($evento->cantidad) · {{ $evento->cantidad }} {{ (int) $evento->cantidad === 1 ? 'unidad' : 'unidades' }}@endif</strong>
            <p>{{ $evento->usuario_nombre }} · <time datetime="{{ $fecha->toIso8601String() }}">{{ $fecha->isoFormat('DD/MM, hh:mm a') }}</time></p>
            @if($evento->plato)<p>{{ $evento->plato }}{{ $evento->pieza_nombre ? ' · '.$evento->pieza_nombre : '' }}</p>@endif
            @if($evento->detalle && $evento->detalle !== $evento->plato)<p>{{ $evento->detalle }}</p>@endif
        </article>
    @endforeach
    @if($recibido)
        @php($fecha = \Illuminate\Support\Carbon::parse($registro->creado_en, 'America/Lima')->locale('es'))
        <article>
            <strong>Recibido</strong>
            <p>{{ $recibido->usuario_nombre }} · <time datetime="{{ $fecha->toIso8601String() }}">{{ $fecha->isoFormat('DD/MM, hh:mm a') }}</time></p>
            <p>Nueva tanda enviada desde Mesas</p>
        </article>
    @elseif($eventos->isEmpty())
        <p class="ck-muted">Aún no hay actividad registrada.</p>
    @endif
    </div>
</div>
@endsection
