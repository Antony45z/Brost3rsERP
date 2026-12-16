<div class="pos-pago-control" data-metodos-pago>
<label for="metodo-pago">Método de pago</label>
<select id="metodo-pago" name="metodo" required>
    @foreach($metodos as $metodo)
        <option value="{{ $metodo->codigo }}" @selected(old('metodo', 'efectivo') === $metodo->codigo)>{{ $metodo->nombre }}</option>
    @endforeach
</select>
<div class="pos-payMethodRow" data-pago-botones aria-label="Métodos de pago" hidden>
    @foreach($metodos as $metodo)
        <button class="pos-payBtn" type="button" data-metodo="{{ $metodo->codigo }}" aria-pressed="false">
            @if(in_array($metodo->codigo, ['yape', 'plin'], true))
                <img class="pago-logo" src="{{ asset('assets/payments/'.$metodo->codigo.'.png') }}" width="22" height="22" alt="">
            @endif
            {{ $metodo->nombre }}
        </button>
    @endforeach
</div>
@foreach($qrMedios ?? [] as $medio)
    <details>
        <summary>
            @if(in_array($medio->tipo, ['yape', 'plin'], true))
                <img class="pago-logo" src="{{ asset('assets/payments/'.$medio->tipo.'.png') }}" width="22" height="22" alt="">
            @endif
            QR {{ ucfirst($medio->tipo) }} · {{ $medio->alias }}
        </summary>
        <img src="{{ route('tesoreria.qr', [$medio->id, $medio->qr_version]) }}" width="160" height="160" alt="Código QR de {{ ucfirst($medio->tipo) }} para {{ $medio->alias }}" loading="lazy">
    </details>
@endforeach
<label for="efectivo-recibido">Efectivo recibido (S/)</label>
<input id="efectivo-recibido" type="number" name="recibido" min="0" step="0.01" value="{{ old('recibido') }}" aria-describedby="efectivo-ayuda">
<small id="efectivo-ayuda">Completa este importe si pagaron en efectivo.</small>
<div class="np-numpad" data-teclado-pago aria-label="Teclado de efectivo" hidden>
    @foreach([7,8,9,4,5,6,1,2,3,'.',0] as $tecla)
        <button type="button" data-tecla="{{ $tecla }}" @if($tecla === '.') aria-label="Separador decimal" @endif>{{ $tecla }}</button>
    @endforeach
    <button class="np-clearBtn" type="button" data-tecla="borrar" aria-label="Borrar importe">C</button>
</div>
<label for="referencia-pago">Referencia de pago (opcional)</label>
<input id="referencia-pago" name="referencia" maxlength="50" value="{{ old('referencia') }}">
@if($facturacion ?? false)
    @include('facturacion.receptor')
@endif
</div>
