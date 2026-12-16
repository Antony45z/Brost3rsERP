@extends('layouts.erp')
@section('title', 'Preparación')
@section('content')
<div class="ab-page erp-vista ab-preparacion">
    <header class="ab-header">
        <div><h1>Preparación de inventario</h1><p class="ab-help">Registra lo que realmente procesaste. Se descuenta el origen y se agregan los resultados juntos.</p></div>
        <div class="ab-actions">
        <a class="ab-control" href="{{ route('preparacion', $plantillaSeleccionada ? ['plantilla' => $plantillaSeleccionada->id] : []) }}">Actualizar</a>
    @if(auth()->user()->esOperador())
        <details data-dialogo-panel="ab-dialog" data-dialogo-boton="ab-control">
            <summary>Configurar cortes de pollo</summary>
            <form method="post" action="{{ route('preparacion.cortes') }}">
                @csrf
                @foreach(['Pollo entero', 'Medio pollo', 'Cuarto pecho', 'Cuarto pierna'] as $indice => $texto)
                    <label for="corte-{{ $indice }}">{{ $texto }}</label>
                    <select id="corte-{{ $indice }}" name="cortes[]" required>
                        <option value="">Seleccionar</option>
                        @foreach($insumos->filter(fn ($i) => in_array(mb_strtolower($i->abreviatura), ['unidad', 'unid', 'und', 'u'], true)) as $insumo)
                            <option value="{{ $insumo->id }}">{{ $insumo->nombre }}</option>
                        @endforeach
                    </select>
                @endforeach
                <button class="action" type="submit">Crear las tres plantillas</button>
            </form>
        </details>
        <a aria-haspopup="dialog" data-dialogo-ruta="ab-dialog ab-wide" class="ab-primary ab-control" href="{{ route('preparacion.nueva') }}"><span class="ui-icon ui-icon-plus" aria-hidden="true"></span> Nueva plantilla</a>
    @endif
        </div>
    </header>
    <section class="ab-panel">
        <div class="ab-preparacion-titulo">
            <h2>¿Qué vas a preparar?</h2>
            @if($plantillaSeleccionada && auth()->user()->esOperador())
                <a class="ab-control" aria-haspopup="dialog" data-dialogo-ruta="ab-dialog ab-wide" href="{{ route('preparacion.editar', $plantillaSeleccionada->id) }}">Editar plantilla</a>
            @endif
        </div>
        <p class="ab-help">Selecciona una plantilla. Los insumos reservados por mesas se mantienen protegidos.</p>
        <div class="ab-stepCards">
            @forelse($plantillas as $plantilla)
                @php
                    $partes = $composicion->get($plantilla->id, collect())->groupBy('rol');
                    $describir = fn ($filas) => $filas->map(fn ($fila) => rtrim(rtrim(number_format((float) $fila->cantidad, 3, '.', ''), '0'), '.').' '.$fila->abreviatura.' '.$fila->nombre)->implode(' + ');
                @endphp
                <a class="ab-plantilla-opcion" href="{{ route('preparacion', ['plantilla' => $plantilla->id]) }}" @if($plantillaSeleccionada?->id === $plantilla->id) aria-current="true" @endif>
                    <strong>{{ $plantilla->nombre }}</strong>
                    @if($partes->has('origen') && $partes->has('resultado'))
                        <span>{{ $describir($partes['origen']) }} → {{ $describir($partes['resultado']) }}</span>
                    @endif
                    @unless($plantilla->activo)<span>Plantilla inactiva</span>@endunless
                </a>
            @empty
                <p>Sin plantillas registradas.</p>
            @endforelse
        </div>
    </section>
    @if($seleccion)
        @include('preparacion.lote-formulario', $seleccion)
    @endif
    <section class="ab-panel ab-block">
        <h2>Últimas preparaciones</h2>
        @forelse($historial as $lote)
            <details class="notice">
                <summary>{{ $lote->nombre }} · {{ $lote->fecha }} · {{ $lote->usuario_nombre }}</summary>
                @if($lote->notas)<p>{{ $lote->notas }}</p>@endif
                <ul>
                    @foreach($lineas->get($lote->id, collect()) as $linea)
                        <li>{{ ucfirst($linea->rol) }} · {{ $linea->cantidad }} {{ $linea->unidad }} de {{ $linea->nombre }}
                            @if($linea->cantidad < $linea->esperada) · Previsto {{ $linea->esperada }} @endif
                        </li>
                    @endforeach
                </ul>
                @if(auth()->user()->esOperador())<p>Costo total S/ {{ $lote->costo_total }}</p>@endif
            </details>
        @empty
            <p>Sin preparaciones realizadas.</p>
        @endforelse
        @include('layouts.paginacion', ['paginas' => $historial->withQueryString()])
    </section>
</div>
@endsection
@push('scripts')
    @include('layouts.script', ['script' => 'preparacion-lote'])
@endpush
