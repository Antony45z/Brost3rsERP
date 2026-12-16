<details data-dialogo-panel="ab-dialog" class="form-panel">
    <summary>Registrar pago o reembolso</summary>
    <form method="post" enctype="multipart/form-data" action="{{ route('compras.pago', $actual->id) }}">
        @csrf
        <input type="hidden" name="solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="version" value="{{ $actual->version }}">
        <label for="tipo-pago-compra">Operación</label>
        <select id="tipo-pago-compra" name="tipo" required>
            @if($saldos['pendiente']->isPositive())<option value="pago">Pago</option>@endif
            @if($saldos['recuperar']->isPositive())<option value="reembolso">Reembolso</option>@endif
        </select>
        <label for="monto-pago-compra">Monto (S/)</label>
        <input id="monto-pago-compra" name="monto" type="number" min="0.01" step="0.01" required>
        <label for="metodo-pago-compra">Método</label>
        <select id="metodo-pago-compra" name="metodo">
            @foreach(\App\Domain\Compras\Compras::PAGOS as $metodo)<option value="{{ $metodo }}">{{ ucfirst($metodo) }}</option>@endforeach
        </select>
        <label for="fecha-pago-compra">Fecha y hora del movimiento</label>
        <input id="fecha-pago-compra" name="fecha" type="datetime-local" aria-describedby="ayuda-fecha-pago">
        <small id="ayuda-fecha-pago">Hora de Lima. Déjalo vacío para registrar la hora actual.</small>
        <label for="medio-pago-compra">Medio de tesorería para pago externo</label>
        <select id="medio-pago-compra" name="origen_id">
            <option value="">Seleccionar</option>
            @foreach($medios as $medio)<option value="{{ $medio->id }}">{{ $medio->alias }} · {{ ucfirst($medio->tipo) }}</option>@endforeach
        </select>
        <label for="referencia-pago-compra">Referencia de pago externo</label>
        <input id="referencia-pago-compra" name="referencia" maxlength="100">
        <label for="voucher-compra">Voucher del pago externo (PDF, PNG o JPEG)</label>
        <input id="voucher-compra" name="archivo" type="file" accept="application/pdf,image/png,image/jpeg">
        <button class="action" type="submit">Guardar movimiento</button>
    </form>
</details>
