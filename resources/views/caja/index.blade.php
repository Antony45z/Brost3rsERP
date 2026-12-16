@extends('layouts.erp')
@section('title', 'Caja')
@section('content')
@php
    $fecha = ucfirst(now('America/Lima')->locale('es')->translatedFormat('l, d \\d\\e F \\d\\e Y'));
    $metodosVista = ['efectivo' => 'Efectivo', 'yape' => 'Yape', 'plin' => 'Plin'];
@endphp
@if(!$abierta)
    <div class="caja-closedPage">
        <h1 class="caja-pageTitle">Caja</h1>
        <p class="caja-pageDate">{{ $fecha }}</p>
        <section class="caja-closedCard" aria-labelledby="caja-cerrada">
            <div class="caja-closedIcon" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2M12 12v4M10 14h4"/>
                </svg>
            </div>
            <h2 class="caja-closedTitle" id="caja-cerrada">Caja cerrada</h2>
            <p class="caja-closedSub">Ingresa el fondo inicial para abrir la caja del día</p>
            <form method="post" action="{{ route('caja.abrir') }}">
                @csrf
                <div class="caja-fondoWrap">
                    <label class="caja-label" for="fondo">Fondo inicial (S/)</label>
                    <div class="caja-inputWrap">
                        <span class="caja-inputPrefix" aria-hidden="true">S/</span>
                        <input class="caja-inputLarge" id="fondo" name="fondo" type="number" min="0" max="99999999.99" step="0.01" inputmode="decimal" required value="{{ old('fondo', '100.00') }}">
                    </div>
                </div>
                <button class="caja-btnPrimaryFull" type="submit">Abrir caja del día</button>
            </form>
        </section>
    </div>
@else
    <div class="caja-page">
        <header class="caja-header">
            <div class="caja-headerLeft">
                <div class="caja-titleRow">
                    <h1 class="caja-pageTitle">Caja</h1><span class="caja-openBadge">● Abierta</span>
                </div>
                <p class="caja-pageDateInline">Fondo inicial: <strong>S/ {{ $abierta->monto_apertura }}</strong> · {{ $fecha }}</p>
            </div>
            <div class="caja-headerBtns">
                <details data-dialogo-panel="caja-modal caja-mov-dialogo" data-dialogo-boton="caja-btnGhost">
                    <summary><span class="ui-icon ui-icon-plus" aria-hidden="true"></span> Registrar movimiento</summary>
                    <form method="post" action="{{ route('caja.movimiento', $abierta->id) }}" class="caja-formulario">
                        @csrf
                        <fieldset class="caja-opciones">
                            <legend class="caja-label">Tipo</legend>
                            <div class="caja-opcionFila">
                                @foreach(['ingreso' => 'Ingreso', 'egreso' => 'Egreso'] as $tipo => $nombre)
                                    <label class="caja-radio">
                                        <input class="sr-only" type="radio" name="tipo" value="{{ $tipo }}" required @checked(old('tipo', 'ingreso') === $tipo)>
                                        <span class="caja-tipoBtn caja-tono-{{ $tipo }}">{{ $nombre }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <fieldset class="caja-opciones">
                            <legend class="caja-label">Método de pago</legend>
                            <div class="caja-opcionFila">
                                @foreach($metodos as $metodo)
                                    <label class="caja-radio">
                                        <input class="sr-only" type="radio" name="metodo" value="{{ $metodo->codigo }}" required @checked(old('metodo', $metodos->first()?->codigo) === $metodo->codigo)>
                                        <span class="caja-metodBtn caja-medio-{{ $metodo->codigo }}">
                                            @if(in_array($metodo->codigo, ['yape', 'plin'], true))<img class="pay-logo" src="{{ asset('assets/payments/'.$metodo->codigo.'.png') }}" width="24" height="24" alt="">@endif
                                            {{ $metodo->nombre }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <label class="caja-label" for="monto">Monto (S/)</label>
                        <input class="caja-inputFull" id="monto" name="monto" type="number" min="0.01" max="99999999.99" step="0.01" inputmode="decimal" placeholder="0.00" value="{{ old('monto') }}" required>
                        <label class="caja-label" for="descripcion">Descripción</label>
                        <input class="caja-inputFull" id="descripcion" name="descripcion" maxlength="255" placeholder="Ej: Venta #0095 / Compra carbón" value="{{ old('descripcion') }}" required>
                        <div class="caja-modalBtns">
                            <button class="caja-btnPrimary" type="submit">Guardar</button>
                            <button class="caja-btnSecondary" type="button" data-cerrar-dialogo hidden>Cancelar</button>
                        </div>
                    </form>
                </details>
                <details data-dialogo-panel="caja-modal caja-cierre-dialogo" data-dialogo-boton="caja-btnDanger" data-dialogo-titulo="Cierre de caja">
                    <summary>Cerrar caja</summary>
                    <form method="post" action="{{ route('caja.cerrar', $abierta->id) }}" class="caja-formulario" data-caja-cierre="{{ $esperado }}">
                        @csrf
                        <dl class="caja-cierreResumen">
                            @foreach($resumenCierre as [$concepto, $monto, $tono])
                                <div class="caja-cierreRow"><dt class="caja-cierreRowLabel">{{ $concepto }}</dt><dd class="caja-tono-{{ $tono }}">{{ $monto }}</dd></div>
                            @endforeach
                        </dl>
                        <div class="caja-arqueo">
                        <p>Efectivo esperado <strong>S/ {{ $esperado }}</strong></p>
                        <label class="caja-label" for="contado">Efectivo contado en caja (S/)</label>
                        <div class="caja-inputWrap">
                            <span class="caja-inputPrefix" aria-hidden="true">S/</span>
                            <input class="caja-inputLarge" id="contado" name="contado" type="number" min="0" max="99999999.99" step="0.01" inputmode="decimal" placeholder="0.00" value="{{ old('contado') }}" required>
                        </div>
                        <div class="caja-difBox" aria-live="polite" data-diferencia hidden>
                            <p class="caja-difLabel"></p><p class="caja-difValue"></p>
                        </div>
                        </div>
                        <div class="caja-modalBtns">
                            <button class="caja-btnDangerFull" type="submit">Confirmar cierre</button>
                            <button class="caja-btnSecondary" type="button" data-cerrar-dialogo hidden>Cancelar</button>
                        </div>
                    </form>
                </details>
            </div>
        </header>

        <div class="caja-metricsGrid">
            @foreach($metricas as [$nombre, $monto, $tono])
                <section class="caja-card"><h2 class="caja-metricLabel">{{ $nombre }}</h2>
                    <p class="caja-metricValue caja-tono-{{ $tono }}" @if($loop->last) aria-label="Efectivo esperado S/ {{ $monto }}" @endif>S/ {{ $monto }}</p>
                </section>
            @endforeach
        </div>
        <div class="caja-metodosGrid">
            @foreach($metodosVista as $codigo => $nombre)
                <div class="caja-metodoCard caja-medio-{{ $codigo }}">
                    <div class="caja-metodoIcon" aria-hidden="true">
                        @if($codigo === 'efectivo')<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="12" cy="12" r="3"/></svg>
                        @else<img class="pay-logo" src="{{ asset('assets/payments/'.$codigo.'.png') }}" width="24" height="24" alt="">@endif
                    </div>
                    <div><h2 class="caja-metodoLabel">{{ $nombre }}</h2><p class="caja-metodoMonto">S/ {{ $ingresosMetodo[$codigo] }}</p></div>
                </div>
            @endforeach
        </div>

        <section class="caja-tableWrap" aria-labelledby="caja-movimientos">
            <header class="caja-tableHeader">
                <h2 class="caja-tableTitle" id="caja-movimientos">Movimientos del día</h2>
                <nav class="caja-filterBtns" aria-label="Filtrar movimientos por método">
                    @foreach(['todos' => 'Todos', ...$metodosVista] as $codigo => $nombre)
                        <a href="{{ route('caja', $codigo === 'todos' ? [] : ['metodo' => $codigo]) }}" @if($filtro === $codigo) aria-current="true" @endif class="caja-filtro caja-medio-{{ $codigo }}">
                            @if(in_array($codigo, ['yape', 'plin'], true))<img class="pay-logo" src="{{ asset('assets/payments/'.$codigo.'.png') }}" width="20" height="20" alt="">@endif
                            {{ $nombre }}
                        </a>
                    @endforeach
                </nav>
            </header>
            <div class="caja-tableScroll table-scroll" tabindex="0" role="region" aria-label="Movimientos de caja">
                <table class="caja-table">
                    <thead>
                        <tr>@foreach(['Hora','Descripción','Método','Tipo','Monto'] as $columna)<th class="caja-th" scope="col">{{ $columna }}</th>@endforeach</tr>
                    </thead>
                    <tbody>
                        @forelse($movimientos as $movimiento)
                            @php($tono = $movimiento->tipo === 'ingreso' ? 'ingreso' : 'egreso')
                            <tr>
                                <td class="caja-td caja-tdHora">{{ substr($movimiento->hora, 0, 5) }}</td>
                                <td class="caja-td caja-tdDesc">{{ $movimiento->descripcion }}
                                    <span class="caja-actor">{{ $movimiento->usuario_nombre ? 'Realizado por: '.$movimiento->usuario_nombre.($movimiento->usuario_dni ? ' · DNI '.$movimiento->usuario_dni : '') : 'Sin usuario registrado' }}</span>
                                </td>
                                <td class="caja-td"><span class="caja-badge caja-medio-{{ $movimiento->metodo }}">
                                    @if(in_array($movimiento->metodo, ['yape','plin'], true))<img class="pay-logo" src="{{ asset('assets/payments/'.$movimiento->metodo.'.png') }}" width="20" height="20" alt="">@endif
                                    {{ $metodosVista[$movimiento->metodo] ?? ucfirst($movimiento->metodo) }}
                                </span></td>
                                <td class="caja-td"><span class="caja-badge caja-tono-{{ $tono }}">{{ ucfirst($movimiento->tipo) }}</span></td>
                                <td class="caja-td caja-tono-{{ $tono }}"><strong>{{ $tono === 'ingreso' ? '+' : '−' }} S/ {{ $movimiento->monto }}</strong></td>
                            </tr>
                        @empty
                            <tr><td class="caja-emptyMsg" colspan="5">Sin movimientos</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('layouts.paginacion', ['paginas' => $movimientos->withQueryString()])
        </section>
    </div>
@endif
<details class="caja-historial">
    <summary>Historial de sesiones</summary>
    <div class="caja-tableScroll table-scroll" tabindex="0" role="region" aria-label="Sesiones de caja">
        <table class="caja-table">
            <thead><tr>@foreach(['Fecha','Fondo','Esperado','Contado','Diferencia'] as $columna)<th class="caja-th" scope="col">{{ $columna }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($sesiones as $sesion)
                    <tr><th scope="row" class="caja-td">{{ $sesion->fecha }} · {{ $sesion->hora_apertura }}</th><td class="caja-td">{{ $sesion->monto_apertura }}</td><td class="caja-td">{{ $sesion->monto_esperado }}</td><td class="caja-td">{{ $sesion->monto_cierre }}</td><td class="caja-td">{{ $sesion->diferencia }}</td></tr>
                @empty
                    <tr><td colspan="5">Sin sesiones registradas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('layouts.paginacion', ['paginas' => $sesiones->withQueryString()])
</details>
@endsection
@push('scripts')
    @include('layouts.script', ['script' => 'caja'])
@endpush
