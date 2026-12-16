<article class="cfg-card">
    <header class="cfg-cardHeader">
        <div>
            <p class="cfg-kind">
                @if(in_array($medio->tipo, ['yape', 'plin'], true))
                    <img class="pago-logo" src="{{ asset('assets/payments/'.$medio->tipo.'.png') }}" width="22" height="22" alt="">
                @endif
                {{ ['banco' => 'Cuenta bancaria', 'yape' => 'Yape', 'plin' => 'Plin'][$medio->tipo] }}
            </p>
            <h3>{{ $medio->alias }}</h3>
        </div>
        <span class="cfg-pill" data-active="{{ $medio->activo ? 'true' : 'false' }}">{{ $medio->activo ? 'Activo' : 'Inactivo' }}</span>
    </header>
    <dl>
        @foreach(['Titular' => $medio->titular, 'Banco' => $medio->banco, 'Cuenta' => $medio->numero_cuenta ? '•••• '.substr($medio->numero_cuenta, -4) : null, 'CCI' => $medio->cci ? '•••• '.substr($medio->cci, -4) : null, 'Teléfono' => $medio->telefono] as $etiqueta => $valor)
            @if($valor)<div><dt>{{ $etiqueta }}</dt><dd>{{ $valor }}</dd></div>@endif
        @endforeach
    </dl>
    <div class="cfg-cardActions">
        <a class="ab-control" aria-haspopup="dialog" data-dialogo-ruta="cfg-dialog" data-dialogo-fragmento="medio"
            href="{{ $empleado ? route('personal.destino.editar', [$empleado, $medio->id]) : route('configuracion.medio.editar', $medio->id) }}">Editar <span class="sr-only">{{ $medio->alias }}</span></a>
        @if($medio->qr_version)
            <details data-dialogo-panel="cfg-dialog cfg-qrDialog">
                <summary>Ver QR</summary>
                <img class="cfg-qrImage" src="{{ route('tesoreria.qr', [$medio->id, $medio->qr_version]) }}" alt="QR de {{ $medio->alias }}" loading="lazy">
                <p class="cfg-help">Verifica el titular y el monto en tu aplicación antes de confirmar una operación.</p>
                <button type="button" data-cerrar-dialogo hidden>Cerrar</button>
            </details>
        @endif
    </div>
</article>
