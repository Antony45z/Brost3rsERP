@extends('layouts.erp')
@section('title', 'Pedido de mesa')
@section('content')
    <header class="pos-pedidoHeader"><div class="pos-pedidoHeading"><div><p><a href="{{ route('mesas') }}">Volver a Mesas</a></p>
    <h1>{{ $mesa->nombre }}</h1>
    <p>Capacidad de referencia: {{ $mesa->capacidad }} personas.</p></div></div></header>
    @if($pedido)
        @php($pedidoRecienGuardado = (int) session('pedido_mesa_guardado') === (int) $pedido->id)
        <section class="erp-detalle-mesa" data-dialogo-fragmento="pedido">
        <h2 class="sr-only" data-dialogo-titulo>Pedido de {{ $mesa->nombre }}</h2>
        @if($pedidoRecienGuardado)<p class="notice" role="status">Pedido guardado y enviado a Cocina.</p>@endif
        <div @if($pedidoRecienGuardado) data-aviso-pedido="{{ route('mesas') }}" @endif>
        <p>{{ $pedido->personas }} {{ (int) $pedido->personas === 1 ? 'persona' : 'personas' }}</p>
        <p role="status">
            @if($entrega['completa']) Entrega satisfactoria confirmada.
            @elseif(!$entrega['coincide']) Las cantidades de Cocina y del pedido requieren revisión.
            @else Falta confirmar la entrega de {{ $entrega['faltantes'] }} {{ $entrega['faltantes'] === 1 ? 'unidad' : 'unidades' }}.
            @endif
        </p>
        <p>Cuenta guardada: <strong>{{ $importe === null ? 'Revisa el cliente o su beneficio' : 'S/ '.$importe }}</strong></p>
        </div>
        @if($pedido->notas)<p>Notas para Cocina: {{ $pedido->notas }}</p>@endif
        <div class="erp-detalle-resumen">
            <ul>
                @foreach($formulario as $linea)
                    @php($producto = $productos->get($linea['opcion']))
                    <li>{{ $linea['cantidad'] }} × {{ $producto->nombre }}{{ $producto->pieza_nombre ? ' · '.$producto->pieza_nombre : '' }}</li>
                @endforeach
            </ul>
            <a class="ab-control" href="{{ route('mesas.pedido', $mesa->id) }}">Gestionar pedido</a>
            @if($entrega['completa'] && $abierta && $importe !== null)
                <a class="action" href="{{ route('mesas.cobro', $pedido->id) }}">Ir a cobro</a>
            @endif
        </div>
        </section>
    @endif
    <form class="pos-container laravel-pos pos-mesa" data-recetas="{{ $recetasPos->toJson() }}" data-reservas="{{ json_encode($reservas) }}" action="{{ route('mesas.guardar', $mesa->id) }}" method="post">
        @csrf
        <input type="hidden" name="solicitud" value="{{ old('solicitud', $solicitud) }}">
        @if($pedido)
            <input type="hidden" name="pedido_id" value="{{ $pedido->id }}">
            <input type="hidden" name="version" value="{{ $pedido->version }}">
        @endif
        <section class="pos-cart" aria-labelledby="pos-pedido">
            <h2 id="pos-pedido">Pedido de la mesa</h2>
            <div class="campos">
                <label for="personas">Personas</label>
                <input id="personas" name="personas" type="number" min="1" max="100" value="{{ old('personas', $pedido->personas ?? 1) }}" required>
                <label for="notas">Notas para Cocina</label>
                <textarea id="notas" name="notas" maxlength="500" rows="3">{{ old('notas', $pedido->notas ?? '') }}</textarea>
                @include('ventas.cliente')
            </div>
        @include('ventas.carrito')
        <dl class="pos-importes" data-pos-total hidden>
            <div class="pos-importe-total"><dt>Subtotal</dt><dd data-pos-importe>S/ 0.00</dd></div>
        </dl>
        @if($pedido)
            <details class="form-panel" @if(old('motivo')) open @endif>
                <summary>Motivo al reducir o quitar platos</summary>
                <label for="motivo-reduccion">Motivo</label>
                <input id="motivo-reduccion" name="motivo" maxlength="300" value="{{ old('motivo') }}">
                <label for="preparacion-reduccion">¿Hubo preparación?</label>
                <select id="preparacion-reduccion" name="preparacion">
                    <option value="">Seleccionar</option>
                    <option value="sin_preparar" @selected(old('preparacion') === 'sin_preparar')>Sin preparar</option>
                    <option value="preparado" @selected(old('preparacion') === 'preparado')>Sí, registrar merma</option>
                </select>
            </details>
        @endif
        <button class="pos-finalizeBtn" type="submit" @disabled($productos->isEmpty())>Guardar pedido</button>
        </section>
        @include('ventas.catalogo')
    </form>
    @if($pedido)
        @if($otrasMesas->isNotEmpty())
            <details class="form-panel seccion" id="trasladar-pedido" data-dialogo-panel="ms-dialog" data-dialogo-fragmento="traslado">
                <summary>Cambiar mesa</summary>
                <form action="{{ route('mesas.trasladar', $pedido->id) }}" method="post">
                    @csrf
                    <input type="hidden" name="version" value="{{ $pedido->version }}">
                    <label for="mesa-destino">Mesa de destino</label>
                    <select id="mesa-destino" name="destino">
                        @foreach($otrasMesas as $otra)<option value="{{ $otra->id }}">{{ $otra->nombre }}</option>@endforeach
                    </select>
                    <button class="action" type="submit">Confirmar traslado</button>
                </form>
            </details>
        @endif
        <details class="form-panel seccion" id="cancelar-pedido" data-dialogo-panel="ms-dialog" data-dialogo-fragmento="cancelacion">
            <summary>Cancelar pedido</summary>
            <form action="{{ route('mesas.cancelar', $pedido->id) }}" method="post">
                @csrf
                <input type="hidden" name="version" value="{{ $pedido->version }}">
                <label for="motivo-cancelacion">Motivo</label>
                <input id="motivo-cancelacion" name="motivo" maxlength="300" required>
                <label for="preparacion-cancelacion">¿Hubo preparación?</label>
                <select id="preparacion-cancelacion" name="preparacion" required>
                    <option value="">Seleccionar</option>
                    <option value="sin_preparar">Sin preparar</option>
                    <option value="preparado">Sí, registrar merma</option>
                </select>
                <button class="action" type="submit">Confirmar cancelación</button>
            </form>
        </details>
    @endif
@endsection
