<div class="ab-compra-linea" data-compra-linea role="group" aria-label="Insumo del pedido">
    <label class="ab-compra-insumo" for="insumo-{{ $indice }}">Insumo
        <select id="insumo-{{ $indice }}" name="lineas[{{ $indice }}][insumo_id]" data-compra-insumo>
            <option value="">Seleccionar</option>
            @foreach($insumos as $insumo)
                <option value="{{ $insumo->id }}" data-unidad="{{ $insumo->abreviatura }}" @selected(($fila['insumo_id'] ?? '') == $insumo->id)>{{ $insumo->nombre }} ({{ $insumo->abreviatura }})</option>
            @endforeach
        </select>
    </label>
    <label class="ab-compra-cantidad" for="cantidad-{{ $indice }}">Cantidad comprada
        <input id="cantidad-{{ $indice }}" data-compra-cantidad name="lineas[{{ $indice }}][cantidad]" type="number" inputmode="decimal" min="0.001" max="99999999.999" step="0.001" placeholder="1" value="{{ $fila['cantidad'] ?? '' }}">
    </label>
    <label class="ab-compra-factor" for="factor-{{ $indice }}">Unidades por presentación
        <input id="factor-{{ $indice }}" data-compra-factor name="lineas[{{ $indice }}][factor]" type="number" inputmode="decimal" min="0.001" max="99999999.999" step="0.001" value="{{ $fila['factor'] ?? 1 }}">
    </label>
    <label class="ab-compra-precio" for="precio-{{ $indice }}">Precio por presentación (S/)
        <input id="precio-{{ $indice }}" data-compra-precio name="lineas[{{ $indice }}][precio]" type="number" inputmode="decimal" min="0" max="99999999.9999" step="0.0001" placeholder="0.00" value="{{ $fila['precio'] ?? '' }}">
    </label>
    <label class="ab-compra-presentacion" for="presentacion-{{ $indice }}"><span>Presentación <small>(opcional)</small></span>
        <input id="presentacion-{{ $indice }}" name="lineas[{{ $indice }}][presentacion]" maxlength="80" placeholder="Caja, bolsa o unidad" value="{{ $fila['presentacion'] ?? '' }}">
    </label>
    <div class="ab-compra-conversion" hidden>
        <small data-compra-unidades></small>
        <strong data-compra-subtotal></strong>
    </div>
    <button class="ab-compra-quitar" type="button" data-quitar hidden aria-label="Quitar insumo"><span aria-hidden="true">×</span></button>
</div>
