<div class="receta-fila" data-fila>
    <span class="pos-linea-nombre" data-pos-linea-nombre hidden></span>
    <label class="pos-linea-selector" for="plato-{{ $indice }}">Producto y opción
        <select id="plato-{{ $indice }}" name="lineas[{{ $indice }}][opcion]">
            <option value="">Seleccionar</option>
            @foreach($productos as $producto)
                @php($opcion = $producto->id.':'.$producto->pieza)
                <option value="{{ $opcion }}" data-precio="{{ $producto->precio }}" data-nombre="{{ $producto->nombre }}{{ $producto->pieza_nombre ? ' · '.$producto->pieza_nombre : '' }}" @selected(($fila['opcion'] ?? '') === $opcion)>{{ $producto->nombre }}{{ $producto->pieza_nombre ? ' · '.$producto->pieza_nombre : '' }} · S/ {{ $producto->precio }}</option>
            @endforeach
        </select>
    </label>
    <label for="unidades-{{ $indice }}">Cantidad
        <input id="unidades-{{ $indice }}" name="lineas[{{ $indice }}][cantidad]" type="number" min="1" max="1000" value="{{ is_scalar($fila['cantidad'] ?? null) ? $fila['cantidad'] : '' }}">
    </label>
    <button type="button" data-quitar hidden aria-label="Quitar producto"><span aria-hidden="true">×</span></button>
</div>
