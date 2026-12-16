<fieldset class="campos">
    <legend>Comprobante de prueba</legend>
    <label for="fiscal-tipo">Tipo</label>
    <select id="fiscal-tipo" name="fiscal_tipo" required>
        <option value="03" @selected(old('fiscal_tipo', $documento->tipo ?? '03') === '03')>Boleta</option>
        <option value="01" @selected(old('fiscal_tipo', $documento->tipo ?? '03') === '01')>Factura</option>
    </select>
    <label for="fiscal-identidad">Documento del comprador de boleta</label>
    <select id="fiscal-identidad" name="fiscal_identidad">
        @foreach(['0' => 'Sin identificar', '1' => 'DNI', '6' => 'RUC'] as $codigo => $tipoReceptor)
            <option value="{{ $codigo }}" @selected(old('fiscal_identidad', $documento->receptor_tipo ?? '0') == $codigo)>{{ $tipoReceptor }}</option>
        @endforeach
    </select>
    <label for="fiscal-numero">DNI o RUC del comprador</label>
    <input id="fiscal-numero" name="fiscal_numero" inputmode="numeric" maxlength="11" value="{{ old('fiscal_numero', $documento->receptor_numero ?? '') }}" aria-describedby="fiscal-ayuda">
    <small id="fiscal-ayuda">Para una factura ingresa el RUC de 11 dígitos, la razón social y la dirección.</small>
    <label for="fiscal-nombre">Nombre o razón social</label>
    <input id="fiscal-nombre" name="fiscal_nombre" maxlength="150" value="{{ old('fiscal_nombre', $documento->receptor_nombre ?? '') }}">
    <label for="fiscal-direccion">Dirección fiscal</label>
    <input id="fiscal-direccion" name="fiscal_direccion" maxlength="200" value="{{ old('fiscal_direccion', $documento->receptor_direccion ?? '') }}">
</fieldset>
