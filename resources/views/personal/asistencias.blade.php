<section class="em-panelSection">
<h3>{{ $tituloAsistencia ?? 'Historial de asistencia' }}</h3>
@if(isset($notaAsistencia))<p class="mg-note">{{ $notaAsistencia }}</p>@endif
@if($historial->isEmpty())
    <p class="em-empty">Aún no hay marcaciones de asistencia.</p>
@else
<div class="table-scroll" tabindex="0" role="region" aria-label="Historial de asistencias">
    <table>
        <thead><tr><th scope="col">Turno</th><th scope="col">Entrada</th><th scope="col">Salida</th><th scope="col">Estado</th><th scope="col">Salida anticipada</th></tr></thead>
        <tbody>
            @forelse($historial as $marca)
                <tr>
                    <th scope="row">{{ $marca->fecha_turno }}</th>
                    <td>{{ $marca->ingreso->format('d/m/Y H:i') }}</td>
                    <td>{{ $marca->egreso?->format('d/m/Y H:i') ?? 'Pendiente' }}</td>
                    <td>{{ $marca->estado }}</td>
                    <td>{{ $marca->anticipacion === null ? '—' : $marca->anticipacion.' min' }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Sin marcaciones.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@include('layouts.paginacion', ['paginas' => $historial])
@endif
</section>
