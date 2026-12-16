@php
    $destino = $empleado
        ? ($actual ? route('personal.destino.actualizar', [$empleado, $actual->id]) : route('personal.destino.guardar', $empleado))
        : ($actual ? route('configuracion.medio.actualizar', $actual->id) : route('configuracion.medio.guardar'));
@endphp
<details class="form-panel" data-dialogo-boton="cfg-primary" data-dialogo-panel="cfg-dialog" data-dialogo-fragmento="medio" @if($actual || $errors->any()) open @endif>
    <summary>{{ $empleado ? ($actual ? 'Editar destino' : 'Agregar destino') : ($actual ? 'Editar medio' : 'Agregar medio') }}</summary>
    <form class="cfg-form" method="post" action="{{ $destino }}" enctype="multipart/form-data">
        @csrf
        @if($actual) @method('PUT') <input type="hidden" name="version" value="{{ $actual->version }}"> @endif
        <div class="cfg-fields">
            <div class="erp-campo"><label for="cfg-tipo">Tipo</label>
                <select id="cfg-tipo" name="tipo">
                    @foreach(['banco' => 'Cuenta bancaria', 'yape' => 'Yape', 'plin' => 'Plin'] as $valor => $texto)
                        <option value="{{ $valor }}" @selected(old('tipo', $actual->tipo ?? 'banco') === $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
            <label>Nombre para identificarlo<input name="alias" maxlength="80" required placeholder="Ej. Cuenta principal" value="{{ old('alias', $actual->alias ?? '') }}"></label>
            <label class="cfg-wide">Titular<input name="titular" maxlength="100" required value="{{ old('titular', $actual->titular ?? '') }}"></label>
            <div class="cfg-wide cfg-bank">
                <label>Banco<input name="banco" maxlength="80" value="{{ old('banco', $actual->banco ?? '') }}"></label>
                <label>Número de cuenta<input name="numero_cuenta" inputmode="numeric" pattern="[0-9]{1,30}" maxlength="30" value="{{ old('numero_cuenta', $actual->numero_cuenta ?? '') }}"></label>
                <label class="cfg-wide">CCI<input name="cci" inputmode="numeric" pattern="[0-9]{20}" maxlength="20" value="{{ old('cci', $actual->cci ?? '') }}"></label>
                <p class="cfg-help cfg-wide">Completa el número de cuenta o el CCI. No ingreses números completos de tarjeta, PIN ni CVV.</p>
            </div>
            <label class="cfg-wide cfg-billetera">Teléfono de Yape o Plin<input type="tel" name="telefono" inputmode="numeric" pattern="[0-9]{9}" maxlength="9" value="{{ old('telefono', $actual->telefono ?? '') }}"></label>
            <section class="cfg-qr cfg-wide cfg-billetera">
                <h3>Imagen del QR <span>Opcional</span></h3>
                <label>Subir o reemplazar QR<input type="file" name="qr" accept="image/png,image/jpeg"></label>
                <p class="cfg-help">Sube el QR que ya te proporciona tu banco o billetera. PNG o JPEG, hasta 5 MB.</p>
                @if($actual?->qr_version)
                    <img class="cfg-qrImage" src="{{ route('tesoreria.qr', [$actual->id, $actual->qr_version]) }}" alt="QR actual">
                    <label class="cfg-check"><input type="checkbox" name="quitar_qr" value="1"> Quitar QR</label>
                @endif
            </section>
            <label class="cfg-check cfg-wide"><input type="checkbox" name="activo" value="1" @checked(old('activo', $errors->isEmpty() && ($actual->activo ?? true)))> Medio activo</label>
            <p class="cfg-help cfg-wide">Desactiva un medio para dejar de utilizarlo. Su historial de pagos se conserva.</p>
        </div>
        <div class="cfg-actions">
            <button type="button" data-cerrar-dialogo hidden>Cancelar</button>
            <button class="cfg-primary" type="submit">{{ $empleado ? 'Guardar destino' : 'Guardar medio' }}</button>
        </div>
    </form>
</details>
