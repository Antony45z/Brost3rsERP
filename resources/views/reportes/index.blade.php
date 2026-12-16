@extends('layouts.erp')
@section('title', 'Reportes')
@section('content')
<div class="rp-page">
    <header class="rp-header">
        <div><h1>Reportes</h1><p>Consulta ventas, compras, inventario, mesas y caja.</p></div>
        <a class="rp-secondary rp-historyJump" href="#rpHistory">Ver historial <span class="ui-icon ui-icon-arrow-down" aria-hidden="true"></span></a>
    </header>
    <div class="rp-layout">
        <div class="rp-workspace">
            <section class="rp-card rp-composer" aria-labelledby="rpAskTitle">
                <div class="rp-heading">
                    <div><h2 id="rpAskTitle">¿Qué quieres consultar?</h2>
                        <p class="rp-help">Escríbelo con tus palabras o empieza con una sugerencia.</p>
                    </div>
                </div>
                <form method="post" action="{{ route('reportes.generar') }}" id="rpForm">
                    @csrf
                    <input type="hidden" name="solicitud" value="{{ old('solicitud', $solicitud) }}">
                    @if($groq)
                        <label class="rp-sr" for="pregunta">Pregunta para el reporte</label>
                        <textarea id="pregunta" name="pregunta" maxlength="1000" rows="3" aria-describedby="rpPeriodHint"
                            placeholder="Compara las ventas de esta semana con la anterior y muéstrame los productos más vendidos.">{{ old('pregunta', $actual?->pregunta ?? '') }}</textarea>
                        <p class="rp-help" id="rpPeriodHint">Si no indicas un período, se consultan los últimos 3 meses hasta hoy. Puedes elegir otras fechas en los filtros.</p>
                        <div class="rp-suggestions" aria-label="Preguntas sugeridas">
                            <button type="button" data-pregunta="Muéstrame las ventas por día de este mes.">Ventas del mes</button>
                            <button type="button" data-pregunta="¿Cuáles son los cinco productos más vendidos de este mes por cantidad?">Productos más vendidos</button>
                            <button type="button" data-pregunta="Muéstrame los insumos con disponibilidad inferior al mínimo.">Stock por revisar</button>
                            <button type="button" data-pregunta="Muéstrame las mermas de este mes por insumo.">Mermas del mes</button>
                            <button type="button" data-pregunta="¿Cuánto compré a cada proveedor este mes y cuánto queda pendiente de pagar?">Compras por proveedor</button>
                            <button type="button" data-pregunta="¿Qué mesas tuvieron más pedidos pagados este mes?">Mesas más atendidas</button>
                        </div>
                    @elseif($actual)
                        <label for="pregunta">Consulta guardada</label>
                        <textarea id="pregunta" rows="3" readonly>{{ $actual->pregunta }}</textarea>
                    @endif
                    <details class="rp-filters" @if(!$groq || old('modo') === 'plantilla') open @endif>
                        <summary>Filtros y reportes rápidos</summary>
                        <div class="rp-formGrid">
                            <label for="plantilla">Reporte rápido
                                <select id="plantilla" name="plantilla">
                                    @foreach($plantillas as $clave => [$texto])
                                        <option value="{{ $clave }}" @selected(old('plantilla') === $clave)>{{ $texto }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label for="desde-reporte">Desde (opcional)<input id="desde-reporte" type="date" name="inicio" value="{{ old('inicio') }}"></label>
                            <label for="hasta-reporte">Hasta (opcional)<input id="hasta-reporte" type="date" name="fin" value="{{ old('fin') }}"></label>
                        </div>
                        <button class="rp-secondary" type="submit" name="modo" value="plantilla">Generar reporte rápido</button>
                    </details>
                    @if($groq)
                        <div class="rp-submit"><p>Análisis con Groq · hasta 20 consultas al día por cuenta.</p>
                            <button class="rp-primary ui-icon-action" name="modo" value="texto" type="submit">Generar reporte <span class="ui-icon ui-icon-arrow-up-right" aria-hidden="true"></span></button>
                        </div>
                        <p class="rp-help">Consulta datos de la operación. Evita incluir DNI, correos o información personal en tus preguntas.</p>
                    @endif
                </form>
            </section>
            @if($actual)
                <section class="rp-card rp-report" aria-labelledby="resultado">
                    <header class="rp-resultHead">
                        <div><h2 id="resultado">{{ $resultado['titulo'] ?? 'Resultado del reporte' }}</h2>
                            @if(isset($resultado['periodo']))<p class="rp-date">{{ $resultado['periodo'] }}</p>@endif
                        </div>
                        @if(isset($resultado['filas'], $resultado['columnas']))
                            <a class="rp-download" href="{{ route('reportes.pdf', $actual->id) }}">Descargar PDF</a>
                        @endif
                    </header>
                    @if($actual->estado === 'error')
                        <p class="rp-notice" role="status">{{ $actual->mensaje }}</p>
                    @elseif($actual->estado === 'procesando')
                        <p class="rp-notice">La solicitud aún no tiene un resultado guardado.</p>
                    @elseif(isset($resultado['filas'], $resultado['columnas']))
                        @if(!empty($resultado['resumen']))<div class="rp-analysis"><h3>Análisis</h3><p>{{ $resultado['resumen'] }}</p></div>@endif
                        @if(!empty($resultado['leyenda']))<p class="rp-help">{{ $resultado['leyenda'] }}</p>@endif
                        @include('reportes.tabla')
                    @else
                        <p class="rp-notice">El reporte se generó en una versión anterior. Puedes volver a generar el resultado usando la pregunta cargada.</p>
                    @endif
                </section>
            @else
                <section class="rp-empty"><h2>Aún no hay un reporte abierto</h2><p>Genera un reporte o abre uno del historial para ver sus resultados.</p></section>
            @endif
        </div>
        <aside class="rp-card rp-history" id="rpHistory" tabindex="-1" aria-labelledby="historial-reportes">
            <span class="rp-eyebrow">TUS CONSULTAS</span>
            <div class="rp-historyHead">
                <h2 id="historial-reportes">Historial</h2>
                <a class="rp-refresh" href="{{ request()->fullUrl() }}" aria-label="Actualizar historial"><span class="ui-icon ui-icon-refresh" aria-hidden="true"></span></a>
            </div>
            <p class="rp-help">Cada reporte conserva las cifras del momento en que se generó.</p>
            <ul>
                @forelse($historial as $registro)
                    <li><a class="rp-historyItem" href="{{ route('reportes.detalle', $registro->id) }}" @if($actual?->id === $registro->id) aria-current="page" @endif>
                        <strong>{{ $registro->pregunta }}</strong>
                        <small>{{ $registro->creado_en }} · {{ match($registro->estado) { 'error' => 'No completado', 'procesando' => 'En curso', default => 'Guardado' } }}</small>
                    </a></li>
                @empty
                    <li class="rp-help">Las consultas guardadas aparecerán aquí.</li>
                @endforelse
            </ul>
            @include('layouts.paginacion', ['paginas' => $historial])
        </aside>
    </div>
</div>
@endsection

@push('scripts')
    @include('layouts.script', ['script' => 'reportes'])
@endpush
