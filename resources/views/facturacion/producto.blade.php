<details data-dialogo-panel="cfg-dialog" class="form-panel seccion">
    <summary>Datos fiscales del producto</summary>
    <form method="post" action="{{ route('facturacion.producto', $producto->id) }}">
        @csrf
        @method('PUT')
        <label for="unidad-fiscal">Unidad SUNAT</label>
        <input id="unidad-fiscal" name="unidad" value="{{ old('unidad', $impuesto->unidad ?? 'NIU') }}" maxlength="3" required>
        <label for="afectacion-fiscal">Afectación</label>
        <select id="afectacion-fiscal" name="afectacion">
            @foreach(['10' => 'Gravada', '20' => 'Exonerada', '30' => 'Inafecta'] as $codigo => $texto)
                <option value="{{ $codigo }}" @selected(old('afectacion', $impuesto->afectacion ?? '10') == $codigo)>{{ $texto }}</option>
            @endforeach
        </select>
        <label for="tasa-fiscal">Tasa (%)</label>
        <select id="tasa-fiscal" name="porcentaje_igv">
            @foreach(['18', '10.5', '0'] as $tasa)
                <option value="{{ $tasa }}" @selected(old('porcentaje_igv', $impuesto->porcentaje_igv ?? '18') == $tasa)>{{ $tasa }}</option>
            @endforeach
        </select>
        <button class="action" type="submit">Guardar datos fiscales</button>
    </form>
</details>
