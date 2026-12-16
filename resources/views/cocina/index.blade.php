@extends('layouts.erp')
@section('title', 'Cocina')
@section('content')
<div class="ck-page erp-vista">
    <header class="ck-header"><div><p class="ck-eyebrow">DEL PEDIDO A LA MESA</p><h1>Cocina</h1><p class="ck-muted">Controla las unidades de cada producto. Atención confirma la entrega satisfactoria antes del cobro.</p></div>
        <div class="ck-tools"><button type="button" aria-pressed="false" data-cocina-sonido hidden>Activar sonido</button><a class="ab-control" data-cocina-actualizar href="{{ route('cocina', ['buscar'=>$buscar]) }}">Actualizar</a></div>
    </header>
    <form class="ck-toolbar" action="{{ route('cocina') }}" method="get">
        <label>Buscar mesa o plato<input type="search" maxlength="100" name="buscar" value="{{ $buscar }}" placeholder="Ej. Mesa 01 o pollo" autocomplete="off"></label>
        <button type="submit">Buscar</button><p class="ck-muted" role="status" data-cocina-sync></p>
    </form>
    <div data-cocina-tablero>
    <div class="ck-board" aria-label="Tandas de cocina">
    @php
        $fases = [
            'pendiente' => ['Pendientes', 'No hay unidades pendientes.', 'preparando', 'Preparar unidades', auth()->user()->puedePreparar()],
            'preparando' => ['En preparación', 'No hay unidades en preparación.', 'listo', 'Marcar unidades listas', auth()->user()->puedePreparar()],
            'listo' => ['Listos para servir', 'No hay unidades listas para servir.', 'entregado', 'Confirmar entrega', auth()->user()->puedeAtenderMesas()],
        ];
    @endphp
    @foreach($fases as $fase => [$tituloFase, $vacio, $accion, $texto, $permiso])
    <section class="ck-column" data-state="{{ $fase }}" aria-label="{{ $tituloFase }}">
        <header><h2>{{ $tituloFase }}</h2><span>{{ $unidades[$fase] }} u.</span></header>
        <div class="ck-list">
        @forelse($tandas->filter(fn ($tanda) => isset($columnas[$fase][$tanda->id])) as $tanda)
            @php
                $recibida = \Illuminate\Support\Carbon::parse($tanda->creado_en, 'America/Lima')->locale('es');
                $minutos = (int) max(0, $recibida->diffInMinutes(now('America/Lima'), false));
            @endphp
            <article class="ck-ticket" data-tanda="{{ $tanda->id }}" aria-labelledby="tanda-{{ $tanda->id }}-{{ $fase }}">
                <header class="ck-ticketHead">
                    <div><h3 id="tanda-{{ $tanda->id }}-{{ $fase }}">{{ $tanda->mesa_nombre }}</h3>
                        <small>Pedido #{{ $tanda->pedido_id }} · tanda #{{ $tanda->id }} · {{ $tanda->personas }} {{ (int) $tanda->personas === 1 ? 'persona' : 'personas' }}</small>
                    </div>
                    <span class="ck-age">{{ $minutos }} min de espera</span>
                </header>
                <ul class="ck-food">
                    @foreach($columnas[$fase][$tanda->id] as [$linea, $cantidad])
                        <li><span class="ck-quantity" aria-label="{{ $cantidad }} unidades en esta etapa">{{ $cantidad }}</span>
                            <div class="ck-lineBody">
                                <strong>{{ $linea->nombre }}</strong>
                                @if($linea->pieza_nombre)<span class="ck-piece">{{ $linea->pieza_nombre }}</span>@endif
                                <small class="ck-progress">Vigentes: {{ $linea->cantidad - $linea->cancelada }} · Preparados: {{ $linea->preparada }} · Entregados: {{ $linea->entregada }}</small>
                                @if($linea->cancelada)<span class="ck-cancelled">{{ $linea->cancelada }} {{ (int) $linea->cancelada === 1 ? 'unidad retirada' : 'unidades retiradas' }}</span>@endif
                                @if($permiso)
                                    <details data-dialogo-panel="mg-dialog ck-dialog" data-dialogo-boton="ck-primary">
                                        <summary>{{ $texto }} <span class="sr-only">de {{ $linea->nombre }}{{ $linea->pieza_nombre ? ' · '.$linea->pieza_nombre : '' }}</span></summary>
                                        <form class="form-panel" method="post" action="{{ route('cocina.actualizar', [$tanda->id, $linea->id]) }}">
                                            @csrf
                                            <input type="hidden" name="version" value="{{ $tanda->version }}">
                                            <input type="hidden" name="accion" value="{{ $accion }}">
                                            <label for="cocina-{{ $linea->id }}-{{ $accion }}">Cantidad</label>
                                            <input id="cocina-{{ $linea->id }}-{{ $accion }}" name="cantidad" type="number" min="1" max="{{ $cantidad }}" value="{{ $cantidad }}" required>
                                            @if($accion === 'entregado')
                                                <label><input type="checkbox" name="conforme" value="1" required> Confirmo la entrega satisfactoria</label>
                                            @endif
                                            <button class="action" type="submit">{{ $texto }}</button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if($tanda->notas)<p class="ck-note">{{ $tanda->notas }}</p>@endif
                <small>Recibido: <time datetime="{{ $recibida->toIso8601String() }}">{{ $recibida->isoFormat('DD/MM, hh:mm a') }}</time></small>
                @if($tanda->responsable_nombre)<p class="ck-muted ck-owner">Último estado: {{ $tanda->responsable_nombre }}</p>@endif
                @if($fase === 'listo' && !$permiso)<p class="ck-muted">Atención confirma las unidades entregadas.</p>@endif
                <a class="ck-activity" href="{{ route('cocina.actividad', $tanda->id) }}" aria-haspopup="dialog" data-dialogo-ruta="mg-dialog ck-dialog ck-actividad-dialogo" data-dialogo-fragmento="actividad" data-dialogo-cierre="Cerrar">Ver actividad <span class="sr-only">de tanda {{ $tanda->id }}</span></a>
            </article>
        @empty
            <p class="ck-empty">{{ $buscar === '' ? $vacio : 'Sin coincidencias en esta columna.' }}</p>
        @endforelse
        </div>
    </section>
    @endforeach
    </div>
    <section class="ck-history"><h2>Últimas entregas y cancelaciones</h2><p class="ck-muted">Hasta 30 tandas. El cobro se controla por separado en Ventas.</p>
        <div class="ck-recent">
            @forelse($recientes as $tanda)
                <article><strong>{{ $tanda->mesa_nombre }} · Tanda {{ $tanda->id }}</strong><p>{{ $estados[$tanda->estado] }} · {{ $tanda->actualizado_en }}</p>
                    <a class="ab-control" data-dialogo-ruta="mg-dialog ck-dialog ck-actividad-dialogo" data-dialogo-fragmento="actividad" data-dialogo-cierre="Cerrar" aria-haspopup="dialog" href="{{ route('cocina.actividad', $tanda->id) }}">Ver actividad <span class="sr-only">de tanda {{ $tanda->id }}</span></a></article>
            @empty <p class="ck-empty">Aún no hay entregas o cancelaciones.</p> @endforelse
        </div>
    </section>
    </div>
</div>
@endsection
@push('scripts')
    @include('layouts.script', ['script'=>'cocina-tablero'])
@endpush
