<details data-dialogo-panel="ab-dialog" class="form-panel">
    <summary>Registrar comprobante del proveedor</summary>
    <form method="post" enctype="multipart/form-data" action="{{ route('compras.documento', $actual->id) }}">
        @csrf
        <input type="hidden" name="version" value="{{ $actual->version }}">
        <label for="documento-tipo">Tipo</label>
        <select id="documento-tipo" name="tipo" required>
            @foreach(\App\Domain\Compras\Compras::DOCUMENTOS as $tipo)
                <option value="{{ $tipo }}">{{ ucfirst(str_replace('_', ' ', $tipo)) }}</option>
            @endforeach
        </select>
        <label for="documento-serie">Serie</label>
        <input id="documento-serie" name="serie" maxlength="10" required>
        <label for="documento-numero">Número</label>
        <input id="documento-numero" name="numero" maxlength="20" required>
        <label for="documento-fecha">Fecha de emisión</label>
        <input id="documento-fecha" name="fecha" type="date" max="{{ now('America/Lima')->toDateString() }}" required>
        @foreach(['base' => 'Base', 'impuesto' => 'Impuesto', 'total' => 'Total'] as $campo => $texto)
            <label for="documento-{{ $campo }}">{{ $texto }} (S/)</label>
            <input id="documento-{{ $campo }}" name="{{ $campo }}" type="number" min="{{ $campo === 'total' ? '0.01' : '0' }}" step="0.01" required>
        @endforeach
        <label for="documento-archivo">Copia del comprobante (opcional)</label>
        <input id="documento-archivo" name="archivo" type="file" accept="application/pdf,image/png,image/jpeg">
        <label for="documento-notas">Notas (opcional)</label>
        <textarea id="documento-notas" name="notas" maxlength="500"></textarea>
        <button class="action" type="submit">Registrar comprobante</button>
    </form>
</details>
