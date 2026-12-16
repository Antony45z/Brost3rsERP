<section class="em-horario">
    <h2>Horario semanal</h2>
    <p class="mg-note">Marca los días de trabajo. Las horas son de Lima. Si la salida es anterior a la entrada, el turno termina al día siguiente.</p>
    <form method="post" action="{{ route('personal.horario', $usuario->id) }}" data-em-horario>
        @csrf
        @method('PUT')
        <input type="hidden" name="seleccionar_dias" value="1">
        <table class="em-horario-tabla">
            <thead><tr><th scope="col">Día laboral</th><th scope="col">Entrada</th><th scope="col">Salida</th></tr></thead>
            <tbody>
                @foreach($dias as $numero => $dia)
                    @php($turno = $horarios->get($numero))
                    <tr data-em-turno>
                        <th scope="row">
                            <label><input type="checkbox" name="dias_activos[]" value="{{ $numero }}"
                                @checked(old('seleccionar_dias') ? in_array($numero, (array) old('dias_activos', [])) : $turno)> {{ $dia }}</label>
                        </th>
                        <td><input aria-label="Entrada del {{ $dia }}" type="time" name="dias[{{ $numero }}][entrada]"
                            value="{{ old('dias.'.$numero.'.entrada', $turno ? substr($turno->entrada, 0, 5) : '09:00') }}"></td>
                        <td><input aria-label="Salida del {{ $dia }}" type="time" name="dias[{{ $numero }}][salida]"
                            value="{{ old('dias.'.$numero.'.salida', $turno ? substr($turno->salida, 0, 5) : '18:00') }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <button class="mg-primary" type="submit">Guardar horario</button>
    </form>
</section>
