@php($campoCorreo = $maxCorreo ?? 150)
<label class="erp-campo" for="telefono">Teléfono
    <input id="telefono" type="tel" name="telefono" value="{{ old('telefono', $registro->telefono ?? '') }}" maxlength="20">
</label>
<label class="erp-campo" for="direccion">Dirección
    <input id="direccion" name="direccion" value="{{ old('direccion', $registro->direccion ?? '') }}" maxlength="200">
</label>
<label class="erp-campo" for="email">Correo
    <input id="email" type="email" name="email" value="{{ old('email', $registro->email ?? '') }}" maxlength="{{ $campoCorreo }}">
</label>
