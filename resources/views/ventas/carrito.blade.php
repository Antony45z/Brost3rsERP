@php($filas = array_values(array_filter((array) old('lineas', $formulario ?? []), 'is_array') ?: [[]]))
<fieldset class="pos-items" data-carrito data-carrito-compacto>
    <legend>Carrito</legend>
    @if($productos->isNotEmpty())
        <p class="pos-carrito-vacio" data-pos-carrito-vacio hidden>Agrega productos desde el catálogo.</p>
    @endif
    @if($productos->isEmpty())
        <p>No hay productos disponibles. Configura su receta en Productos antes de vender.</p>
    @else
        <div data-filas>
            @foreach($filas as $indice => $fila)
                @include('ventas.carrito-fila')
            @endforeach
        </div>
        <template>@include('ventas.carrito-fila', ['indice' => '__indice__', 'fila' => []])</template>
        <button type="button" data-agregar hidden>Agregar producto</button>
    @endif
</fieldset>
