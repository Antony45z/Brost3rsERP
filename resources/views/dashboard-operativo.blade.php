@extends('layouts.erp')
@section('title', 'Resumen')
@section('content')
<div class="dash-page dash-operativo">
    <header class="dash-header">
        <div>
            <h1 class="dash-title">{{ $esCocina ? 'Resumen de Cocina' : 'Resumen de Atención' }}</h1>
            <p class="dash-subtitle">{{ ucfirst($ahora->locale('es')->translatedFormat('l, d \d\e F')) }} · {{ $usuario->nombre }}</p>
        </div>
        <div class="dash-shortcuts">
            <a href="{{ route($esCocina ? 'cocina' : 'mesas') }}">{{ $esCocina ? 'Abrir Cocina' : 'Ver mesas' }}</a>
            <a href="{{ route($esCocina ? 'preparacion' : 'cocina') }}">{{ $esCocina ? 'Preparar inventario' : 'Ver Cocina' }}</a>
        </div>
    </header>
    <section class="dash-metricsGrid" aria-label="Indicadores del turno">
        @foreach($indicadores as [$titulo, $valor, $detalle, $tono])
            <article class="dash-metricCard">
                <h2 class="dash-metricLabel">{{ $titulo }}</h2>
                <p class="dash-metricValue" data-metrica="{{ $tono }}">{{ $valor }}</p>
                <p class="dash-metricSub">{{ $detalle }}</p>
            </article>
        @endforeach
    </section>
    <section class="dash-card dash-operativo-prioridades" aria-labelledby="resumen-prioridades">
        <div class="dash-cardHeader">
            <div>
                <h2 id="resumen-prioridades" class="dash-cardTitle">{{ $esCocina ? 'Tandas por preparar' : 'Mesas en atención' }}</h2>
                <p class="dash-cardSub">{{ $esCocina ? 'Hasta 8 tandas, de la más antigua a la más reciente.' : 'Hasta 8 mesas ocupadas, con los pedidos listos para servir primero.' }}</p>
            </div>
            <a class="dash-ghostBtn" href="{{ route($esCocina ? 'cocina' : 'mesas') }}">{{ $esCocina ? 'Ver todas las tandas' : 'Ver todas las mesas' }}</a>
        </div>
        @if($prioridades->isEmpty())
            <p class="dash-insightNote">{{ $esCocina ? 'No hay unidades pendientes de preparar.' : 'No hay mesas ocupadas.' }}</p>
        @else
            <ul class="dash-operativo-lista">
                @foreach($prioridades as $registro)
                    @php
                        $nombre = $esCocina ? $registro->mesa_nombre : $registro->nombre;
                        $hora = \Illuminate\Support\Carbon::parse($registro->creado_en, 'America/Lima');
                        $destino = $esCocina ? route('cocina', ['buscar' => $nombre]) : route('mesas.pedido', $registro->id);
                    @endphp
                    <li>
                        <a href="{{ $destino }}" class="dash-pedidoRow">
                            <div class="dash-pedidoInfo">
                                <strong class="dash-pedidoCliente">{{ $nombre }}</strong>
                                <span class="dash-pedidoItems">
                                    @if($esCocina) Tanda #{{ $registro->id }}
                                    @else {{ $registro->personas }} {{ (int) $registro->personas === 1 ? 'persona' : 'personas' }}
                                    @endif
                                    · <time datetime="{{ $hora->toIso8601String() }}">{{ $hora->format('H:i') }}</time>
                                </span>
                            </div>
                            @if($esCocina)
                                <span class="dash-estadoBadge" data-estado="pendiente">{{ $registro->pendientes }} por iniciar</span>
                                <span class="dash-estadoBadge" data-estado="preparando">{{ $registro->preparando }} en preparación</span>
                            @elseif($registro->listas > 0)
                                <span class="dash-estadoBadge" data-estado="listo">{{ $registro->listas }} por servir</span>
                            @else
                                <span class="dash-estadoBadge">Sin unidades listas</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
@endsection
