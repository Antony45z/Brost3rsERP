<section class="em-panelSection">
    <div class="em-panelHeader">
        <h3>Seguridad del acceso</h3>
        <div class="em-recordActions">
            <a class="ab-control" data-em-actualizar href="{{ route('personal.empleado', $usuario->id) }}">Actualizar estado</a>
            @if($bloqueo > 0)
                <details data-dialogo-panel="mg-dialog">
                    <summary>Desbloquear acceso</summary>
                    <p>Quedan {{ (int) ceil($bloqueo / 60) }} min de bloqueo.</p>
                    <form method="post" action="{{ route('personal.desbloquear', $usuario->id) }}">
                        @csrf
                        <label>Motivo<input name="motivo" minlength="5" maxlength="300" required></label>
                        <button class="mg-primary" type="submit">Desbloquear acceso</button>
                    </form>
                </details>
            @else
                <button type="button" disabled>Desbloquear acceso</button>
            @endif
        </div>
    </div>
    <p><span class="em-badge" data-state="{{ $bloqueo > 0 ? 'danger' : 'success' }}">{{ $bloqueo > 0 ? 'Bloqueado por intentos · '.(int) ceil($bloqueo / 60).' min' : 'Sin bloqueo por intentos' }}</span></p>
</section>
<section class="em-panelSection">
    <h3>Historial de desbloqueos</h3>
    <p class="mg-note">Hasta 100 registros. Se conserva quién autorizó cada desbloqueo y su motivo.</p>
    @if($desbloqueos->isEmpty())
        <p class="em-empty">Aún no se han realizado desbloqueos manuales.</p>
    @else
        <div class="mg-scroll" tabindex="0" role="region" aria-label="Historial de desbloqueos">
            <table><thead><tr><th scope="col">Fecha y hora</th><th scope="col">Autorizado por</th><th scope="col">Motivo</th></tr></thead>
                <tbody>@foreach($desbloqueos as $evento)
                    <tr><td>{{ \Illuminate\Support\Carbon::parse($evento->fecha, 'UTC')->setTimezone('America/Lima')->format('d/m/Y H:i') }}</td><td>{{ $evento->administrador_nombre }}</td><td>{{ $evento->motivo }}</td></tr>
                @endforeach</tbody>
            </table>
        </div>
    @endif
</section>
<section class="em-panelSection">
    <h3>Accesos recientes</h3>
    <p class="mg-note">Hasta 100 eventos. El acceso al sistema y la vigencia del contrato se controlan por separado.</p>
    @if($accesos->isEmpty())
        <p class="em-empty">Aún no hay accesos registrados.</p>
    @else
        <div class="mg-scroll" tabindex="0" role="region" aria-label="Accesos recientes">
            <table><thead><tr><th scope="col">Acción</th><th scope="col">Fecha y hora</th></tr></thead>
                <tbody>@foreach($accesos as $evento)
                    <tr><td>{{ ucfirst($evento->evento) }}</td><td>{{ \Illuminate\Support\Carbon::parse($evento->fecha, 'UTC')->setTimezone('America/Lima')->format('d/m/Y H:i') }}</td></tr>
                @endforeach</tbody>
            </table>
        </div>
    @endif
</section>
