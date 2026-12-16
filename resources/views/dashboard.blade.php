@extends('layouts.erp')
@section('title', 'Resumen')
@section('content')
<div class="dash-page">
    <header class="dash-header">
        <div><span class="ui-eyebrow">EL PULSO DE TU NEGOCIO</span><h1 class="dash-title">Resumen del día</h1>
            <p class="dash-subtitle">{{ now('America/Lima')->locale('es')->translatedFormat('l, d \d\e F') }} · {{ $usuario->esOperador() ? ($cajaAbierta ? 'Caja abierta' : 'Caja cerrada') : $usuario->nombre }}</p>
        </div>
        <div class="dash-shortcuts">
            @if($usuario->esOperador())<a href="{{ route('ventas') }}"><span class="ui-icon ui-icon-plus" aria-hidden="true"></span> Nueva venta</a>@endif
            @if($usuario->puedeAtenderMesas())<a href="{{ route('mesas') }}">Ver mesas <span class="ui-icon ui-icon-arrow-right" aria-hidden="true"></span></a>@endif
        </div>
    </header>
    @if($indicadores)
        <div class="dash-metricsGrid">
            @foreach($indicadores as [$titulo, $valor, $ruta, $detalle, $tipo])
                <a href="{{ route($ruta) }}" class="dash-metricCard">
                    <h2 class="dash-metricLabel">{{ $titulo }}</h2><p class="dash-metricValue" data-metrica="{{ $tipo }}">{{ $valor }}</p>
                    <p class="dash-metricSub">{{ $detalle }}</p>
                </a>
            @endforeach
        </div>
    @endif
    @if($usuario->esOperador())
        <div class="dash-midRow">
            <section class="dash-card">
                <h2 class="dash-cardTitle">Ventas vs unidades por producto (hoy)</h2>
                <p class="dash-cardSub">Compara qué se vende más con cuánto ingreso genera</p>
                @if($productosHoy->isNotEmpty())
                    @php($maximoIngreso = max(1, $productosHoy->max('ingreso')))
                    @php($maximoUnidades = max(1, $productosHoy->max('unidades')))
                    <div class="dash-chartWrap dash-chartBlade" role="region" aria-label="Ventas y unidades por producto" tabindex="0">
                        @foreach($productosHoy as $producto)
                            <figure class="dash-dato">
                                <svg viewBox="0 0 60 100" role="img" aria-label="Ingreso S/ {{ $producto->ingreso }} · {{ $producto->unidades }} unidades">
                                    <rect class="dash-bar ingreso" x="9" y="{{ 100 - 100 * $producto->ingreso / $maximoIngreso }}" width="19" height="{{ 100 * $producto->ingreso / $maximoIngreso }}"/>
                                    <rect class="dash-bar vendidos" x="32" y="{{ 100 - 100 * $producto->unidades / $maximoUnidades }}" width="19" height="{{ 100 * $producto->unidades / $maximoUnidades }}"/>
                                </svg>
                                <figcaption>{{ $producto->nombre }}</figcaption>
                            </figure>
                        @endforeach
                    </div>
                @else
                    <p class="dash-chartWrap dash-sin-datos">Aún no hay ventas hoy</p>
                @endif
                <div class="dash-legend">
                    <span class="dash-legendItem"><span class="dash-legendDot ingreso"></span>Ingreso (S/)</span>
                    <span class="dash-legendItem"><span class="dash-legendDot vendidos"></span>Unidades vendidas</span>
                </div>
            </section>
            <div class="dash-insightCol">
                @foreach(['Más vendido hoy' => $productosHoy->sortByDesc('unidades')->first(), 'Mayor ganancia hoy' => $mayorGanancia] as $titulo => $producto)
                    <section class="dash-card">
                        <h2 class="dash-insightTag">{{ $titulo }}</h2>
                        @if($producto)
                            <p class="dash-insightName">{{ $producto->nombre }}</p>
                            @if($loop->first)
                                <p class="dash-insightAccent">{{ $producto->unidades }} unidades</p>
                                <p class="dash-insightNote">Genera S/ {{ number_format((float) $producto->ingreso, 2) }} en ventas</p>
                            @else
                                <p class="dash-insightAccent">S/ {{ number_format($producto->ganancia, 2) }} de ganancia estimada</p>
                                <p class="dash-insightNote">Con el costo actual de su receta</p>
                            @endif
                        @else
                            <p class="dash-insightNote">Sin ventas registradas hoy</p>
                        @endif
                    </section>
                @endforeach
            </div>
        </div>
        <section class="dash-card dash-semana">
            <h2 class="dash-cardTitle">Ventas de los últimos 7 días</h2>
            <p class="dash-cardSub">Total cobrado por día (ventas pagadas)</p>
            @php($maximo = max(1, $semana->max('total')))
            <div class="dash-chartWrap dash-chartBlade" role="region" aria-label="Total diario" tabindex="0">
                @foreach($semana as $registro)
                    <figure class="dash-dato">
                        @php($altura = 100 * $registro['total'] / $maximo)
                        <svg viewBox="0 0 60 100" aria-hidden="true">
                            <line x1="12" y1="99.5" x2="48" y2="99.5" stroke="var(--color-accent)"/>
                            <rect class="dash-bar ingreso" x="12" y="{{ 100 - $altura }}" width="36" height="{{ $altura }}"/>
                        </svg>
                        <figcaption>{{ $registro['dia'] }} · S/ {{ number_format($registro['total'], 2) }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif
    <div class="dash-bottomRow">
        @if($usuario->esOperador())
            <section class="dash-card">
                <div class="dash-cardHeader"><h2 class="dash-cardTitle">Pedidos recientes</h2><a class="dash-ghostBtn" href="{{ route('ventas') }}">Ir a ventas</a></div>
                <div class="dash-pedidosList">
                    @forelse($pedidos as $pedido)
                        <a class="dash-pedidoRow" href="{{ route('ventas.detalle', $pedido->id) }}">
                            <span class="dash-pedidoId">{{ $pedido->codigo ?: '#'.$pedido->id }}</span>
                            <div class="dash-pedidoInfo"><p class="dash-pedidoCliente">{{ $pedido->cliente ?: 'Clientes varios' }}</p>
                                <p class="dash-pedidoItems">{{ $pedido->platos ?: '—' }}</p></div>
                            <span class="dash-pedidoTotal">S/ {{ number_format((float) $pedido->total, 2) }}</span>
                            @php($estado = $pedido->estado === 'anulada' ? 'anulada' : $pedido->estado_pedido)
                            <span class="dash-estadoBadge" data-estado="{{ $estado }}">{{ ['anulada'=>'Anulada','listo'=>'Listo','entregado'=>'Entregado','en_camino'=>'En camino','preparando'=>'Preparando','pendiente'=>'Pendiente'][$estado] ?? ucfirst($estado) }}</span>
                        </a>
                    @empty
                        <p class="dash-insightNote">Aún no hay pedidos</p>
                    @endforelse
                </div>
            </section>
            <section class="dash-card">
                <div class="dash-cardHeader"><h2 class="dash-cardTitle">Insumos por reponer</h2>
                    @if($indicadores[3][1])<a class="dash-alertaBadge" href="{{ route('inventario', ['alertas' => 1]) }}">{{ $indicadores[3][1] }} alertas</a>@endif</div>
                <div class="dash-stockList">
                    @forelse($insumos as $insumo)
                        @php($esCritico = $insumo->disponible <= $insumo->stock_minimo / 2)
                        <div class="dash-stockRow dash-alertaRow" data-critico="{{ $esCritico ? 'true' : 'false' }}" title="Mínimo {{ $insumo->stock_minimo }}">
                            <span class="dash-stockNombre">{{ $insumo->emoji }} {{ $insumo->nombre }}</span>
                            <div class="dash-stockBarTrack" aria-hidden="true"><svg viewBox="0 0 100 6" preserveAspectRatio="none">
                                <rect width="{{ max(0, 100 * $insumo->disponible / $insumo->stock_minimo) }}" height="6" rx="2"/>
                            </svg></div>
                            <strong class="dash-stockNum">{{ rtrim(rtrim(number_format($insumo->disponible, 3, '.', ''), '0'), '.') }} {{ $insumo->abreviatura }} @if($esCritico)<small class="dash-etiqueta-critica">Crítico</small>@endif</strong>
                        </div>
                    @empty
                        <p class="dash-insightNote">Las existencias están por encima del mínimo.</p>
                    @endforelse
                </div>
            </section>
        @endif
    </div>
</div>
@endsection
