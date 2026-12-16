<div class="pos-clientBox" data-clientes="{{ route('clientes.buscar') }}">
    <label for="cliente-buscar">Cliente <span>Opcional</span></label>
    <input type="hidden" name="cliente_id" value="{{ $clienteSeleccionado->id ?? 1 }}"
        @if($ventaDirecta ?? false) data-beneficio="{{ route('ventas.beneficio', 0) }}" @endif>
    <input type="search" id="cliente-buscar" autocomplete="off" maxlength="100"
        placeholder="Buscar por DNI o nombre" aria-controls="posClientResults"
        value="{{ $clienteSeleccionado ? $clienteSeleccionado->nombre.($clienteSeleccionado->numero_documento ? ' · '.$clienteSeleccionado->numero_documento : '') : '' }}">
    <div id="posClientResults" aria-label="Resultados de clientes" role="group"></div>
    <p role="status" data-cliente-estado>{{ $clienteSeleccionado ? 'Cliente seleccionado.' : 'Venta sin cliente. El DNI es voluntario.' }}</p>
    <div class="pos-clientActions">
        <button type="button" data-cliente-limpiar>Continuar sin cliente</button>
        <a href="{{ route('clientes') }}" target="_blank" rel="noopener">Registrar cliente</a>
    </div>
</div>
@if($ventaDirecta ?? false)
    <p class="pos-beneficio-mensaje" role="status" data-beneficio-mensaje hidden></p>
    <div class="pos-beneficio" data-beneficio-panel hidden>
        <label for="beneficio-cliente">Producto con descuento</label>
        <select id="beneficio-cliente" name="beneficio" data-beneficio-elegido="{{ old('beneficio') }}" disabled>
            <option value="">Sin descuento</option>
        </select>
        <small data-beneficio-detalle></small>
    </div>
@else
<label for="beneficio-cliente">Beneficio de cliente</label>
<select id="beneficio-cliente" name="beneficio">
    <option value="">Sin beneficio</option>
    @foreach($productos as $producto)
        @php($opcion = $producto->id.':'.$producto->pieza)
        <option value="{{ $opcion }}" @selected(old('beneficio', $beneficio ?? null) === $opcion)>{{ $producto->nombre }}{{ $producto->pieza_nombre ? ' · '.$producto->pieza_nombre : '' }}</option>
    @endforeach
</select>
<small>Si el cliente con DNI cumple la meta, el descuento se aplica a una unidad del producto elegido.</small>

@endif
