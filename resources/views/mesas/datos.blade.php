<label for="{{ $prefijo }}-nombre">Nombre</label>
<input id="{{ $prefijo }}-nombre" name="nombre" value="{{ $actual->nombre ?? '' }}" maxlength="50" required>
<label for="{{ $prefijo }}-capacidad">Capacidad de referencia</label>
<input id="{{ $prefijo }}-capacidad" type="number" name="capacidad" min="1" max="100" value="{{ $actual->capacidad ?? 4 }}" required>
<label><input type="checkbox" value="1" name="activo" @checked($actual->activo ?? true)> Mesa activa</label>
<button type="submit" class="action">Guardar mesa</button>
