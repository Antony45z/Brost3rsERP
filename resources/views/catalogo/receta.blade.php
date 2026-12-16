@extends('layouts.erp')
@section('title', 'Receta')
@section('content')
<div class="inv-page erp-vista">
    <p data-dialogo-omitir><a href="{{ route('productos') }}">Volver a Productos</a></p>
    <header class="inv-header"><div><h1 class="inv-pageTitle">Receta de {{ $producto->nombre }}</h1></div></header>
    @if(auth()->user()->esOperador())
        <form method="post" action="{{ route('productos.receta.guardar', $producto->id) }}" data-receta>
            @csrf
            @method('PUT')
            <div class="form-panel">
                <label for="tipo-receta">Tipo de receta</label>
                <select id="tipo-receta" name="tipo">
                    <option value="simple" @selected(old('tipo', $tipo) === 'simple')>Receta individual</option>
                    <option value="variantes" @selected(old('tipo', $tipo) === 'variantes')>Receta con opciones</option>
                    <option value="combo" @selected(old('tipo', $tipo) === 'combo')>Combo de productos</option>
                </select>
            </div>
            @foreach([
                'opciones' => ['Opciones del producto', 'variantes', $opciones, 'Agregar opción', 'Crea un código por opción, por ejemplo pecho o pierna.', 12],
                'lineas' => ['Insumos de la receta', 'simple variantes', $lineas, 'Agregar insumo', 'Usa la unidad que figura junto al insumo. Deja la merma vacía si no corresponde.', 150],
                'componentes' => ['Productos del combo', 'combo', $componentes, 'Agregar componente', 'Agrega los productos individuales y cuántos incluye el combo.', 30],
            ] as $campo => [$titulo, $modos, $filas, $accion, $ayuda, $limite])
                @php($filasVisibles = array_values(array_filter((array) old($campo, $filas), 'is_array') ?: [[]]))
                <fieldset data-modos="{{ $modos }}" data-max="{{ $limite }}">
                    <legend>{{ $titulo }}</legend>
                    <p>{{ $ayuda }}</p>
                    <div data-filas>
                        @foreach($filasVisibles as $indice => $fila)
                            @include('catalogo.receta-fila', ['fila' => array_filter($fila, 'is_scalar')])
                        @endforeach
                    </div>
                    <template>@include('catalogo.receta-fila', ['indice' => '__indice__', 'fila' => []])</template>
                    <button type="button" data-agregar hidden>{{ $accion }}</button>
                </fieldset>
            @endforeach
            <button type="submit" class="action">Guardar receta</button>
        </form>
        @if($lineas !== [] || $componentes !== [])
            @include('catalogo.receta-eliminar')
        @endif
    @elseif($tipo === 'combo')
        <h2>Productos del combo</h2>
        <ul>
            @forelse($componentes as $fila)
                <li>{{ $fila['cantidad'] }} × {{ $productos->get($fila['componente_id'])?->nombre }}</li>
            @empty
                <li>El combo no tiene productos registrados.</li>
            @endforelse
        </ul>
    @else
        <h2>Insumos</h2>
        <ul>
            @forelse($lineas as $fila)
                @php($insumo = $insumos->get($fila['insumo_id']))
                <li>
                    @isset($fila['pieza']){{ (collect($opciones)->firstWhere('codigo', $fila['pieza'])['nombre'] ?? $fila['pieza']) }} · @endisset
                    {{ $insumo?->nombre }} · {{ $fila['cantidad'] }} {{ $insumo?->abreviatura }}
                    @if($fila['merma_pct'] > 0) · {{ $fila['merma_pct'] }} % de merma @endif
                </li>
            @empty
                <li>El producto no tiene una receta registrada.</li>
            @endforelse
        </ul>
    @endif
</div>
@endsection
