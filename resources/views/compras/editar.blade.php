@extends('layouts.erp')
@section('title', 'Pedido de compra')
@section('content')
<div class="ab-compra-editor">
    <p data-dialogo-omitir><a href="{{ route('compras') }}">Volver a Compras</a></p>
    <h1>{{ $actual ? 'Editar compra #'.$actual->id : 'Nueva compra' }}</h1>
    @if($proveedores->isEmpty() || $insumos->isEmpty())
        <p class="notice">Para hacer el pedido necesitas
            @if($proveedores->isEmpty()) un <a href="{{ route('compras', ['vista' => 'proveedores']) }}">proveedor activo</a>@endif
            @if($proveedores->isEmpty() && $insumos->isEmpty()) y @endif
            @if($insumos->isEmpty()) al menos un <a href="{{ route('inventario') }}">insumo activo</a>@endif.
        </p>
    @else
        <p class="ab-help">El pedido registra el importe previsto. El stock se actualiza al recibir los insumos y el egreso se registra al pagar.</p>
        <form class="ab-compra-form" data-compra-pedido method="post" action="{{ $actual ? route('compras.actualizar', $actual->id) : route('compras.guardar') }}">
            @csrf
            @if($actual)
                @method('PUT')
                <input type="hidden" name="version" value="{{ $actual->version }}">
            @endif
            <input type="hidden" name="solicitud" value="{{ old('solicitud', $solicitud) }}">
            <div class="ab-grid2 ab-compra-datos">
                <label for="proveedor">Proveedor
                    <select id="proveedor" name="proveedor_id" required>
                        <option value="">Seleccionar proveedor</option>
                        @foreach($proveedores as $proveedor)
                            <option value="{{ $proveedor->id }}" @selected(old('proveedor_id', $actual->proveedor_id ?? '') == $proveedor->id)>{{ $proveedor->razon_social }}</option>
                        @endforeach
                    </select>
                </label>
                <label for="observacion"><span>Observaciones <small>(opcional)</small></span>
                    <textarea id="observacion" name="observacion" rows="1" maxlength="255" placeholder="Entrega, contacto o indicaciones">{{ old('observacion', $actual->observacion ?? '') }}</textarea>
                </label>
            </div>
            <fieldset class="ab-compra-insumos" data-carrito data-max="100">
                <legend>Insumos solicitados</legend>
                <p class="ab-help">Si compras 1 caja con 12 unidades a S/ 24, ingresa 1 en cantidad, 12 en unidades por presentación y 24 en precio.</p>
                <div data-filas>
                    @foreach(array_values(array_filter((array) old('lineas', $lineas), 'is_array') ?: [[]]) as $indice => $fila)
                        @include('compras.fila')
                    @endforeach
                </div>
                <template>@include('compras.fila', ['indice' => '__indice__', 'fila' => []])</template>
                <button class="ui-icon-action" type="button" data-agregar hidden><span class="ui-icon ui-icon-plus" aria-hidden="true"></span> Agregar insumo</button>
            </fieldset>
            <div class="ab-compra-pie">
                <div class="ab-compra-total" data-compra-resumen hidden>
                    <div><span>Importe previsto</span><output data-compra-total>S/ 0.00</output></div>
                    <small data-compra-pendientes hidden>Completa los insumos pendientes para calcular el importe.</small>
                </div>
                <div class="ab-actions ab-end ab-compra-acciones">
                    <button type="button" data-cerrar-dialogo hidden>Cancelar</button>
                    <button type="submit" name="confirmar" value="0">Guardar borrador</button>
                    <button type="submit" class="ab-primary" name="confirmar" value="1">Confirmar pedido</button>
                </div>
            </div>
        </form>
    @endif
</div>
@endsection
