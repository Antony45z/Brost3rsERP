@extends('layouts.erp')
@section('title', 'Mesas')
@section('content')
<div class="ms-page erp-vista">
    <header class="ms-header"><div><p class="ms-eyebrow">ATENCIÓN EN EL LOCAL</p><h1>Mesas</h1><p class="ms-help">Organiza los pedidos y cobra cuando tus clientes terminen.</p></div>
        <div class="ms-actions">
            @if(auth()->user()->esOperador())<a class="ab-control" href="{{ route('ventas') }}">Venta directa</a>@endif
            <a class="ab-control" href="{{ route('mesas', ['mostrar' => $filtro]) }}">Actualizar</a>
    @if(auth()->user()->esAdministrador())
        <details class="form-panel seccion" data-dialogo-panel="ms-dialog" data-dialogo-boton="ms-primary">
            <summary>Agregar mesa</summary>
            <form method="post" action="{{ route('mesas.crear') }}">
                @csrf
                @include('mesas.datos', ['actual' => null, 'prefijo' => 'mesa-nueva'])
            </form>
        </details>
    @endif
        </div>
    </header>
    <p role="status" data-aviso-cocina="{{ route('cocina.avisos') }}"></p>
    <script src="{{ asset('js/cocina-avisos.js') }}" integrity="{{ config('assets.js.cocina-avisos') }}" crossorigin="anonymous" defer></script>
    <section class="ms-metrics" aria-label="Estado del salón">
        <div><span>Mesas libres</span><strong>{{ $mesas->filter(fn ($mesa) => $mesa->activo && !$mesa->pedido_id)->count() }}</strong></div>
        <div><span>Mesas ocupadas</span><strong>{{ $mesas->whereNotNull('pedido_id')->count() }}</strong></div>
        <div><span>Consumo pendiente · subtotal</span><strong>S/ {{ number_format($mesas->sum('subtotal'), 2) }}</strong></div>
    </section>
    <p class="ms-help">Guardar un pedido reserva sus ingredientes. La venta y el ingreso a caja se registran al cobrar. Los pedidos siguen guardados aunque se cierre sesión o caja.</p>
    <form method="get" action="{{ route('mesas') }}" class="ms-toolbar">
        <label>Mostrar<select name="mostrar">
            @foreach(['todas' => 'Todas las mesas', 'libres' => 'Libres', 'ocupadas' => 'Ocupadas'] as $clave => $texto)
                <option value="{{ $clave }}" @selected($filtro === $clave)>{{ $texto }}</option>
            @endforeach
        </select></label>
        <button type="submit">Filtrar</button>
    </form>
    <div class="ms-grid">
        @forelse($visibles as $mesa)
            <section class="ms-card" data-estado="{{ $mesa->pedido_id ? 'ocupada' : ($mesa->activo ? 'libre' : 'inactiva') }}">
                <header class="ms-cardHeader">
                    <h2>{{ $mesa->nombre }}</h2>
                    <span class="ms-pill" data-estado="{{ $mesa->pedido_id ? 'ocupada' : ($mesa->activo ? 'libre' : 'inactiva') }}">{{ $mesa->pedido_id ? 'Ocupada' : ($mesa->activo ? 'Libre' : 'Inactiva') }}</span>
                </header>
                <svg class="ms-seatIcon" width="106" height="76" viewBox="0 0 106 76" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <rect x="23" y="17" width="60" height="42" rx="10"/>
                    <path d="M39 10V5h28v5M39 66v5h28v-5M15 28H8v20h7M91 28h7v20h-7"/>
                    <circle cx="44" cy="38" r="8"/><circle cx="66" cy="38" r="8"/>
                </svg>
                <dl>
                    <div><dt>Capacidad</dt><dd>{{ $mesa->capacidad }} {{ (int) $mesa->capacidad === 1 ? 'persona' : 'personas' }}</dd></div>
                    @if($mesa->pedido_id)
                        <div><dt>Cliente</dt><dd>{{ $mesa->cliente }}</dd></div>
                        <div><dt>Personas</dt><dd>{{ $mesa->personas }}</dd></div>
                        @php($abierto = \Illuminate\Support\Carbon::parse($mesa->pedido_creado_en, 'America/Lima'))
                        <div><dt>Abierto</dt><dd><time datetime="{{ $abierto->toIso8601String() }}">{{ $abierto->format('d/m/Y H:i') }}</time></dd></div>
                        <div><dt>Subtotal</dt><dd>S/ {{ number_format((float) $mesa->subtotal, 2) }}</dd></div>
                    @endif
                </dl>
                @if($mesa->pedido_id)
                    @php($rutaPedido = route('mesas.pedido', $mesa->id))
                    @php($entregaCompleta = $entregas[$mesa->pedido_id]['completa'])
                    <div class="ms-actions ms-pedido-acciones">
                        <a href="{{ $rutaPedido }}" aria-haspopup="dialog" data-dialogo-ruta="ms-dialog ms-detail" data-dialogo-fragmento="pedido">Ver pedido <span class="sr-only">de {{ $mesa->nombre }}</span></a>
                        @if($entregaCompleta && $cajaAbierta)
                            <a href="{{ route('mesas.cobro', $mesa->pedido_id) }}" class="ms-primary">Cobrar</a>
                        @else
                            <button class="ms-primary" type="button" disabled>Cobrar</button>
                        @endif
                        @if($hayMesaLibre)
                            <a href="{{ $rutaPedido }}#trasladar-pedido" aria-haspopup="dialog" data-dialogo-ruta="ms-dialog" data-dialogo-fragmento="traslado">Cambiar mesa</a>
                        @else
                            <button type="button" disabled title="No hay mesas libres">Cambiar mesa</button>
                        @endif
                        <a href="{{ $rutaPedido }}#cancelar-pedido" aria-haspopup="dialog" data-dialogo-ruta="ms-dialog" data-dialogo-fragmento="cancelacion">Cancelar pedido</a>
                    </div>
                    <small>Pedido #{{ $mesa->pedido_id }} ·
                        @if(!$entregaCompleta) Confirma la entrega de todos los productos en Cocina para cobrar.
                        @elseif(!$cajaAbierta) Entrega completa. Abre Caja para cobrar.
                        @else Entrega completa.
                        @endif
                        El beneficio se valida al cobrar.
                    </small>
                @elseif($mesa->activo)
                    <a class="ms-primary" href="{{ route('mesas.pedido', $mesa->id) }}">Abrir pedido <span class="sr-only">de {{ $mesa->nombre }}</span></a>
                @endif
                @if(!$mesa->pedido_id && auth()->user()->esAdministrador())
                    <details data-dialogo-panel="ms-dialog">
                        <summary>Editar mesa <span class="sr-only">{{ $mesa->nombre }}</span></summary>
                        <form method="post" action="{{ route('mesas.actualizar', $mesa->id) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="version" value="{{ $mesa->version }}">
                            @include('mesas.datos', ['actual' => $mesa, 'prefijo' => 'mesa-'.$mesa->id])
                        </form>
                    </details>
                @endif
            </section>
        @empty
            <p>No hay mesas para este filtro.</p>
        @endforelse
    </div>
    <section class="seccion ms-history">
        <header class="ms-historyHeader"><div><h2>Pedidos finalizados</h2><p>Las ventas anuladas conservan su historial.</p></div><a class="ab-control" href="{{ route('mesas', ['mostrar' => $filtro]) }}">Actualizar historial</a></header>
        <div class="table-scroll ms-scroll" tabindex="0" role="region" aria-label="Historial de pedidos">
            <table>
                <thead><tr><th scope="col">Mesa / pedido</th><th scope="col">Cliente</th><th scope="col">Estado</th><th scope="col">Importe</th><th scope="col">Responsable</th><th scope="col">Acciones</th></tr></thead>
                <tbody>
                    @forelse($historial as $registro)
                        <tr><th scope="row">{{ $registro->mesa_nombre }} · #{{ $registro->id }}<small class="erp-tabla-secundario">{{ $registro->cerrado_en }}</small></th>
                            <td>{{ $registro->cliente }}</td><td>{{ $registro->estado_venta === 'anulada' ? 'Venta anulada' : ucfirst($registro->estado) }}</td>
                            <td>{{ $registro->total === null ? '—' : 'S/ '.$registro->total }}</td><td>{{ $registro->responsable ?? '—' }}</td>
                            <td>@if($registro->venta_id && (auth()->user()->esOperador() || (int) $registro->vendedor_id === auth()->id()))<a href="{{ route('ventas.detalle', $registro->venta_id) }}">Ver venta</a>@endif</td></tr>
                    @empty
                        <tr><td colspan="6">Sin pedidos cerrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('layouts.paginacion', ['paginas' => $historial])
    </section>
</div>
@endsection
