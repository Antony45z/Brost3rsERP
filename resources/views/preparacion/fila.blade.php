<div class="receta-fila">
    <label for="insumo-{{ $indice }}">Insumo
        <select id="insumo-{{ $indice }}" name="lineas[{{ $indice }}][insumo_id]">
            <option value="">Seleccionar</option>
            @foreach($insumos as $insumo)
                <option value="{{ $insumo->id }}" @selected(($fila['insumo_id'] ?? '') == $insumo->id)>{{ $insumo->nombre }} ({{ $insumo->abreviatura }})</option>
            @endforeach
        </select>
    </label>
    <label for="rol-{{ $indice }}">Uso
        <select id="rol-{{ $indice }}" name="lineas[{{ $indice }}][rol]">
            <option value="origen">Origen</option>
            <option value="resultado" @selected(($fila['rol'] ?? '') === 'resultado')>Resultado</option>
        </select>
    </label>
    <label for="cantidad-{{ $indice }}">Cantidad
        <input id="cantidad-{{ $indice }}" name="lineas[{{ $indice }}][cantidad]" type="number" min="0.001" step="0.001" value="{{ $fila['cantidad'] ?? '' }}">
    </label>
    <label for="costo-{{ $indice }}">Porcentaje de costo
        <input id="costo-{{ $indice }}" name="lineas[{{ $indice }}][costo_porcentaje]" type="number" min="0" max="100" step="0.0001" value="{{ $fila['costo_porcentaje'] ?? '' }}">
    </label>
    <button type="button" data-quitar hidden>Quitar insumo</button>
</div>
