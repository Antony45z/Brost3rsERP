@php($idFila = "$campo-$indice")
@php($nombreFila = $campo.'['.$indice.']')
<div class="receta-fila" data-fila>
    @if($campo === 'opciones')
        <label for="{{ $idFila }}-codigo">Código
            <input id="{{ $idFila }}-codigo" name="{{ $nombreFila }}[codigo]" value="{{ $fila['codigo'] ?? '' }}" maxlength="64" pattern="[A-Za-z0-9_\-]{1,64}">
        </label>
        <label for="{{ $idFila }}-nombre">Nombre para mostrar
            <input id="{{ $idFila }}-nombre" name="{{ $nombreFila }}[nombre]" value="{{ $fila['nombre'] ?? '' }}" maxlength="80">
        </label>
    @elseif($campo === 'lineas')
        <label for="{{ $idFila }}-insumo">Insumo
            <select id="{{ $idFila }}-insumo" name="{{ $nombreFila }}[insumo_id]">
                <option value="">Seleccionar</option>
                @foreach($insumos as $insumo)
                    @if($insumo->activo || ($fila['insumo_id'] ?? '') == $insumo->id)
                        <option value="{{ $insumo->id }}" @selected(($fila['insumo_id'] ?? '') == $insumo->id)>{{ $insumo->nombre }} ({{ $insumo->abreviatura }}){{ $insumo->activo ? '' : ' · inactivo' }}</option>
                    @endif
                @endforeach
            </select>
        </label>
        <label for="{{ $idFila }}-cantidad">Cantidad
            <input id="{{ $idFila }}-cantidad" name="{{ $nombreFila }}[cantidad]" type="number" min="0.001" step="0.001" value="{{ $fila['cantidad'] ?? '' }}">
        </label>
        <label for="{{ $idFila }}-merma">Merma (%)
            <input id="{{ $idFila }}-merma" name="{{ $nombreFila }}[merma_pct]" type="number" min="0" max="100" step="0.01" value="{{ $fila['merma_pct'] ?? '' }}">
        </label>
        <label for="{{ $idFila }}-pieza" data-pieza>Código de opción
            <input id="{{ $idFila }}-pieza" name="{{ $nombreFila }}[pieza]" value="{{ $fila['pieza'] ?? '' }}" maxlength="64">
        </label>
    @else
        <label for="{{ $idFila }}-producto">Producto
            <select id="{{ $idFila }}-producto" name="{{ $nombreFila }}[componente_id]">
                <option value="">Seleccionar</option>
                @foreach($productos as $componente)
                    @if(($componente->disponible && $componente->tipo_producto === 'simple') || ($fila['componente_id'] ?? '') == $componente->id)
                        <option value="{{ $componente->id }}" @selected(($fila['componente_id'] ?? '') == $componente->id)>{{ $componente->nombre }}</option>
                    @endif
                @endforeach
            </select>
        </label>
        <label for="{{ $idFila }}-cantidad">Cantidad
            <input id="{{ $idFila }}-cantidad" name="{{ $nombreFila }}[cantidad]" type="number" min="1" max="1000" step="1" value="{{ $fila['cantidad'] ?? '' }}">
        </label>
    @endif
    <button type="button" data-quitar hidden>Quitar fila</button>
</div>
