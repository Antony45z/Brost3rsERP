    <div class="em-summary">
        @foreach(['importe' => 'Importe total', 'pagado' => 'Pagado', 'saldo' => 'Saldo pendiente'] as $campo => $nombre)
            <div class="em-stat"><span>{{ $nombre }}</span><strong>S/ {{ number_format((float) (string) $resumen[$campo], 2) }}</strong></div>
        @endforeach
    </div>
    <section class="em-panelSection em-pagos-periodos">
        @php($pagables = $periodos->filter(fn ($periodo) => $periodo->saldo->isPositive()))
        <div class="em-panelHeader"><h3>Sueldo mensual y adelantos</h3><div class="em-recordActions">
            @if($contratos->isNotEmpty())
            <details class="form-panel" data-dialogo-panel="mg-dialog">
                <summary>Abrir periodo</summary>
                <form method="post" action="{{ route('laboral.periodo', $usuario->id) }}">
                    @csrf
                    <label for="periodo-contrato">Contrato</label>
                    <select id="periodo-contrato" name="contrato_id">
                        @foreach($contratos as $contrato)<option value="{{ $contrato->id }}">{{ $contrato->codigo }}</option>@endforeach
                    </select>
                    <label for="periodo-mes">Mes</label>
                    <input id="periodo-mes" name="mes" type="month" value="{{ now('America/Lima')->format('Y-m') }}" required>
                    <label for="periodo-importe">Importe del período (S/)</label>
                    <input id="periodo-importe" name="importe" type="number" min="0.01" step="0.01" required>
                    <button class="action" type="submit">Guardar período</button>
                </form>
            </details>
            @else <button type="button" disabled>Abrir periodo</button> @endif
            @if($pagables->isNotEmpty()) @include('laboral.pago', ['periodos' => $pagables])
            @else <button type="button" disabled>Registrar pago</button> @endif
        </div></div>
        <p class="mg-note">Se muestran hasta 200 periodos recientes. El resumen incluye todos los periodos registrados.</p>
        @if($periodos->isEmpty())
            <p class="em-empty">Abre un periodo mensual para registrar adelantos o el pago de sueldo.</p>
        @else
            <div class="mg-scroll" tabindex="0" role="region" aria-label="Períodos laborales">
                <table><thead><tr><th scope="col">Mes / contrato</th><th scope="col">Importe</th><th scope="col">Pagado</th><th scope="col">Saldo</th><th scope="col">Acción</th></tr></thead>
                    <tbody>@foreach($periodos->take(200) as $p)
                        <tr><td>{{ $p->mes }} <small>{{ $p->codigo }}</small></td><td>S/ {{ $p->importe }}</td><td>S/ {{ $p->pagado }}</td>
                            <td>S/ {{ $p->saldo }}</td><td>
                                @if(!$p->registros_pago)
                                    <details data-dialogo-panel="mg-dialog">
                                        <summary>Editar importe</summary>
                                        <form method="post" action="{{ route('laboral.periodo', $usuario->id) }}">
                                            @csrf
                                            <input type="hidden" name="contrato_id" value="{{ $p->contrato_id }}">
                                            <input type="hidden" name="mes" value="{{ $p->mes }}">
                                            <label>Importe del período (S/)<input type="number" name="importe" min="0.01" step="0.01" value="{{ $p->importe }}" required></label>
                                            <button class="mg-primary" type="submit">Guardar período</button>
                                        </form>
                                    </details>
                                @endif
                                @if($p->saldo->isPositive()) @include('laboral.pago', ['periodos' => collect([$p]), 'prefijoPago' => 'periodo-'.$p->id.'-'])
                                @else <span class="em-badge" data-state="success">Completado</span> @endif
                            </td>
                        </tr>
                    @endforeach</tbody>
                </table>
            </div>
        @endif
    </section>
    <section class="em-panelSection">
        <div class="em-panelHeader"><h3>Destinos del empleado</h3>
            <a class="ab-control" aria-haspopup="dialog" data-dialogo-ruta="cfg-dialog" data-dialogo-fragmento="medio" href="{{ route('personal.destino.nuevo', $usuario->id) }}">Agregar destino</a>
        </div>
        <p class="mg-note">Datos para pagar desde el banco, Yape o Plin. Los medios del negocio se gestionan en <a class="em-link" href="{{ route('configuracion') }}">Configuración</a>.</p>
        <div class="em-mediumList">
            @forelse($destinos as $medio)
                @include('configuracion.tarjeta', ['medio' => $medio, 'empleado' => $usuario->id])
            @empty
                <p class="em-empty">No hay destinos registrados. El efectivo no necesita un destino bancario.</p>
            @endforelse
        </div>
    </section>
    <section class="em-panelSection">
        <h3>Historial de pagos</h3>
        <p class="mg-note">Se muestran hasta 200 pagos recientes. Los comprobantes y datos registrados permanecen en el historial, incluso si cambian los destinos.</p>
        @if($pagos->isEmpty())
            <p class="em-empty">Aún no hay pagos registrados.</p>
        @else
        <div class="mg-scroll em-paymentHistory" tabindex="0" role="region" aria-label="Historial de pagos">
            <table><thead><tr><th scope="col">Fecha / concepto</th><th scope="col">Monto / método</th><th scope="col">Origen y destino</th><th scope="col">Estado / responsable</th><th scope="col">Acciones</th></tr></thead>
                <tbody>
                    @foreach($pagos->take(200) as $pago)
                        <tr><td>{{ $pago->fecha }}<small class="em-muted">{{ ucfirst($pago->tipo) }} · {{ $pago->referencia ?? 'Sin referencia' }}</small></td>
                            <td>S/ {{ $pago->monto }}<small class="em-muted">{{ ucfirst($pago->metodo) }}</small></td>
                            <td>{{ $pago->origen_resumen ?? '—' }}<small class="em-muted">{{ $pago->destino_resumen ?? '—' }}</small></td>
                            <td>{{ ucfirst($pago->estado) }}<small class="em-muted">{{ $pago->registrado_por_nombre ?? '—' }}</small></td>
                            <td>
                                <a href="{{ route('laboral.constancia', $pago->id) }}">Descargar constancia</a>
                                @if($pago->comprobante_id)<a href="{{ route('laboral.archivo', $pago->comprobante_id) }}">Descargar voucher</a>@endif
                @if($pago->estado === 'confirmado')
                    <details class="form-panel" data-dialogo-panel="mg-dialog">
                        <summary>Anular pago</summary>
                        <form method="post" action="{{ route('laboral.anular', [$usuario->id, $pago->id]) }}">
                            @csrf
                            <label for="motivo-{{ $pago->id }}">Motivo</label>
                            <input id="motivo-{{ $pago->id }}" name="motivo" maxlength="300" required>
                            <button class="action" type="submit">Confirmar anulación</button>
                        </form>
                    </details>
                @else
                    <p>{{ $pago->anulacion_motivo }}</p>
                    <p><a href="{{ route('laboral.constancia', ['pago' => $pago->id, 'estado' => 'confirmado']) }}">Descargar constancia anterior</a></p>
                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>
