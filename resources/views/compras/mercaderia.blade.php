<details data-dialogo-panel="ab-dialog" class="form-panel">
    <summary>{{ $titulo }}</summary>
    <form method="post" action="{{ route('compras.mercaderia', [$actual->id, $accion]) }}">
        @csrf
        <input type="hidden" name="solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="version" value="{{ $actual->version }}">
        @foreach($lineas->where($saldo, '>', 0) as $linea)
            <label for="{{ $accion }}-{{ $linea->id }}">{{ $linea->nombre }} · Hasta {{ $linea->$saldo }} {{ $linea->abreviatura }}</label>
            <input id="{{ $accion }}-{{ $linea->id }}" name="cantidad[{{ $linea->id }}]" type="number" min="0" max="{{ $linea->$saldo }}" step="{{ $linea->indivisible ? '1' : '0.001' }}">
        @endforeach
        <label for="{{ $accion }}-notas">{{ $accion === 'devolucion' ? 'Motivo' : 'Notas (opcional)' }}</label>
        <textarea id="{{ $accion }}-notas" name="{{ $accion === 'devolucion' ? 'motivo' : 'notas' }}" maxlength="500" @required($accion === 'devolucion')></textarea>
        <button class="action" type="submit">{{ $titulo }}</button>
    </form>
</details>
