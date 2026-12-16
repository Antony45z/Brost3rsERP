    <form id="preparar" class="ab-panel ab-block ab-lote" data-lote method="post" action="{{ route('preparacion.ejecutar', $actual->id) }}">
        @csrf
        <input type="hidden" name="version" value="{{ $actual->version }}">
        <input type="hidden" name="solicitud" value="{{ old('solicitud', $solicitud) }}">
        @unless($encabezadoExterno ?? false)<h2>{{ $actual->nombre }}</h2>@endunless
        <div class="ab-consumo-resultado">
            <label for="lotes">Cantidad de tandas
                <input id="lotes" name="cantidad" type="number" min="0.001" step="0.001" value="{{ old('cantidad', 1) }}" required>
            </label>
            <label for="notas">Notas / motivo de merma
                <textarea id="notas" name="notas" maxlength="500" rows="3" placeholder="Describe cualquier pérdida o diferencia obtenida">{{ old('notas') }}</textarea>
            </label>
        </div>
        <div class="ab-consumo-resultado">
        <fieldset>
            <legend>Se utilizará</legend>
            <ul class="ab-lote-insumos">
                @foreach($lineas->where('rol', 'origen') as $linea)
                    <li>
                        <strong><span data-origen-lote="{{ $linea->cantidad }}">{{ $linea->cantidad }}</span> {{ $linea->abreviatura }} · {{ $linea->nombre }}</strong>
                        <small class="ab-help">Disponible: {{ $linea->disponible + 0 }} {{ $linea->abreviatura }}</small>
                    </li>
                @endforeach
            </ul>
        </fieldset>
        <fieldset class="campos">
            <legend>Resultado obtenido</legend>
            <p class="ab-help">Confirma las cantidades reales. Si obtuviste menos, indica el motivo en las notas.</p>
            @foreach($lineas->where('rol', 'resultado') as $linea)
                <label for="resultado-{{ $linea->insumo_id }}">{{ $linea->nombre }} · {{ $linea->cantidad }} {{ $linea->abreviatura }} previstos por lote</label>
                <input id="resultado-{{ $linea->insumo_id }}" name="resultados[{{ $linea->insumo_id }}]" data-resultado-lote="{{ $linea->cantidad }}" @if(old('resultados.'.$linea->insumo_id) !== null) data-editado @endif type="number" min="0"
                    step="{{ $linea->indivisible ? '1' : '0.001' }}" value="{{ old('resultados.'.$linea->insumo_id, $linea->cantidad) }}" required>
            @endforeach
        </fieldset>
        </div>
        <button class="ab-primary" type="submit">Confirmar preparación realizada</button>
    </form>
