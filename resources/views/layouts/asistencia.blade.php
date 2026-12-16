<section class="attendance-bar" aria-label="Asistencia" data-turno="{{ route('personal.turno') }}" data-dialogo-omitir>
    <div class="attendance-info">
        <p data-turno-horario aria-live="polite">Consultando el próximo turno…</p>
        <p data-turno-status></p>
    </div>
    <form class="attendance-actions" method="post" action="{{ route('personal.asistencia') }}">
        @csrf
        <button type="submit" disabled name="accion" value="entrada">Marcar entrada</button>
        <button type="submit" disabled name="accion" value="salida">Marcar salida</button>
    </form>
    <noscript><a href="{{ route('perfil') }}">Consultar horario y marcar asistencia en Mi perfil</a></noscript>
</section>
