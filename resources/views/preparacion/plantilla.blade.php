@extends('layouts.erp')
@section('title', $actual ? 'Editar plantilla' : 'Nueva plantilla')
@section('content')
<div class="erp-formulario">
    <p data-dialogo-omitir><a href="{{ route('preparacion') }}">Volver a Preparación</a></p>
    <h1>{{ $actual ? 'Editar plantilla' : 'Nueva plantilla' }}</h1>
    <form method="post" action="{{ $actual ? route('preparacion.actualizar', $actual->id) : route('preparacion.guardar') }}">
        @csrf
        @if($actual)
            @method('PUT')
            <input type="hidden" name="version" value="{{ $actual->version }}">
        @endif
        <div class="form-panel campos">
            <label for="nombre">Nombre</label>
            <input id="nombre" name="nombre" value="{{ old('nombre', $actual->nombre ?? '') }}" maxlength="100" required>
            <label><input type="checkbox" name="activo" value="1" @checked(old('activo', $errors->isEmpty() && ($actual->activo ?? true)))> Plantilla activa</label>
        </div>
        <fieldset data-carrito data-max="40">
            <legend>Insumos por lote</legend>
            <p>Incluye orígenes y resultados diferentes. El reparto de costo entre resultados debe sumar 100 %.</p>
            <div data-filas>
                @foreach(array_values((array) old('lineas', $lineas)) as $indice => $fila)
                    @include('preparacion.fila')
                @endforeach
            </div>
            <template>@include('preparacion.fila', ['indice' => '__indice__', 'fila' => []])</template>
            <button type="button" data-agregar hidden>Agregar insumo</button>
        </fieldset>
        <button class="action" type="submit">Guardar plantilla</button>
    </form>
</div>
@endsection
