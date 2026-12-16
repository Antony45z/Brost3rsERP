@if($resultado['filas'] === [])
    <p>No se encontraron registros para estos filtros.</p>
@else
    @php($metrica = $resultado['metricas'][0])
    @php($dimension = collect($resultado['columnas'])->first(fn ($columna) => !in_array($columna, $resultado['metricas'], true)))
    @if($dimension && count($resultado['filas']) > 1)
        @php($puntos = collect($resultado['filas'])->take(15)->filter(fn ($fila) => is_numeric($fila[$metrica] ?? null))->map(fn ($fila) => [(string) ($fila[$dimension] ?? '—'), (float) $fila[$metrica]])->values())
        @if($puntos->count() > 1)
            <section class="rp-chart" data-reporte-grafico="{{ $puntos->toJson() }}" data-metrica="{{ $etiquetas[$metrica] ?? $metrica }}" hidden>
                <header class="rp-resultHead"><h4>{{ $etiquetas[$metrica] ?? $metrica }} · filas visibles</h4>
                    <label>Tipo de gráfico
                        <select><option value="barras">Barras</option><option value="lineas">Líneas</option></select>
                    </label>
                </header>
                <div data-area-grafico></div>
            </section>
        @endif
    @endif
    <div class="rp-tableWrap" tabindex="0" role="region" aria-label="Resultados de la consulta">
        <table class="rp-table">
            <thead>
                <tr>
                    @foreach($resultado['columnas'] as $columna)<th scope="col">{{ $etiquetas[$columna] ?? $columna }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($resultado['filas'] as $fila)
                    <tr>
                        @foreach($resultado['columnas'] as $columna)
                            <td>
                                {{ $fila[$columna] ?? '—' }}
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
