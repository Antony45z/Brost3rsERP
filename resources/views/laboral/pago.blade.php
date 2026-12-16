<details data-dialogo-panel="mg-dialog" class="form-panel">
    <summary>Registrar pago</summary>
    <form method="post" enctype="multipart/form-data" action="{{ route('laboral.pagar', $usuario->id) }}">
        @csrf
        <input type="hidden" name="idempotencia" value="{{ \Illuminate\Support\Str::uuid() }}">
        <label for="{{ $prefijoPago ?? '' }}pago-periodo">Período</label>
        <select id="{{ $prefijoPago ?? '' }}pago-periodo" name="periodo_id" required>
            @foreach($periodos as $periodo)<option value="{{ $periodo->id }}">{{ $periodo->mes }} · {{ $periodo->codigo }}</option>@endforeach
        </select>
        <label for="{{ $prefijoPago ?? '' }}pago-tipo">Concepto</label>
        <select id="{{ $prefijoPago ?? '' }}pago-tipo" name="tipo"><option value="adelanto">Adelanto</option><option value="sueldo">Sueldo</option></select>
        <label for="{{ $prefijoPago ?? '' }}pago-monto">Monto (S/)</label>
        <input id="{{ $prefijoPago ?? '' }}pago-monto" name="monto" type="number" min="0.01" step="0.01" required>
        <label for="{{ $prefijoPago ?? '' }}pago-metodo">Método</label>
        <select id="{{ $prefijoPago ?? '' }}pago-metodo" name="metodo">
            @foreach(\App\Domain\Personal\PagosLaborales::METODOS as $metodo)<option value="{{ $metodo }}">{{ ucfirst($metodo) }}</option>@endforeach
        </select>
        <label for="{{ $prefijoPago ?? '' }}pago-origen">Origen del negocio para pago externo</label>
        <select id="{{ $prefijoPago ?? '' }}pago-origen" name="origen_id">
            <option value="">Seleccionar</option>
            @foreach($medios->whereNull('propietario_id') as $medio)<option value="{{ $medio->id }}">{{ $medio->alias }} · {{ $medio->tipo }}</option>@endforeach
        </select>
        <label for="{{ $prefijoPago ?? '' }}pago-destino">Destino del empleado para pago externo</label>
        <select id="{{ $prefijoPago ?? '' }}pago-destino" name="destino_id">
            <option value="">Seleccionar</option>
            @foreach($medios->where('propietario_id', $usuario->id) as $medio)<option value="{{ $medio->id }}">{{ $medio->alias }} · {{ $medio->tipo }}</option>@endforeach
        </select>
        <label for="{{ $prefijoPago ?? '' }}pago-referencia">Referencia de pago externo</label>
        <input id="{{ $prefijoPago ?? '' }}pago-referencia" name="referencia" maxlength="100">
        <label for="{{ $prefijoPago ?? '' }}pago-voucher">Voucher del pago externo (PDF, PNG o JPEG)</label>
        <input id="{{ $prefijoPago ?? '' }}pago-voucher" name="archivo" type="file" accept="application/pdf,image/png,image/jpeg">
        <button class="action" type="submit">Guardar pago</button>
    </form>
</details>
