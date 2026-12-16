@extends('layouts.erp')
@section('title', $insumo ? 'Editar insumo' : 'Nuevo insumo')
@section('content')
<div class="inv-editor">
    <p data-dialogo-omitir><a href="{{ route('inventario') }}">Volver a Inventario</a></p>
    <h1 class="inv-modalTitle">{{ $insumo ? 'Editar insumo' : 'Nuevo insumo' }}</h1>
    <form method="post" action="{{ $insumo ? route('inventario.actualizar', $insumo->id) : route('inventario.crear') }}">
        @csrf
        @if($insumo) @method('PUT') @endif
        <div class="inv-fieldWrap">
            <label class="inv-fieldLabel" for="emoji">Emoji</label>
            <div data-selector-emoji>
                <div class="inv-emoji-campo">
                    <input class="inv-fieldInput" id="emoji" name="emoji" maxlength="10" placeholder="📦" value="{{ old('emoji', $insumo ? $insumo->emoji : '📦') }}">
                    <button type="button" data-abrir-emoji hidden aria-label="Elegir emoji" title="Elegir emoji" aria-controls="emojis-insumo" aria-expanded="false">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2M9 9h.01M15 9h.01"/>
                        </svg>
                    </button>
                </div>
                <div id="emojis-insumo" class="inv-emojis" hidden role="group" aria-label="Emojis para el insumo">
                    @foreach([
                        'Alimentos' => ['🍗'=>'Pollo', '🥩'=>'Carne', '🥚'=>'Huevo', '🧀'=>'Queso', '🥔'=>'Papa', '🍟'=>'Papas fritas', '🥬'=>'Lechuga', '🍅'=>'Tomate', '🧅'=>'Cebolla', '🥕'=>'Zanahoria', '🧄'=>'Ajo', '🌽'=>'Maíz', '🌶️'=>'Ají', '🍋'=>'Limón', '🥑'=>'Palta', '🍚'=>'Arroz'],
                        'Bebidas y condimentos' => ['💧'=>'Agua', '🥤'=>'Gaseosa', '🧃'=>'Jugo', '🥛'=>'Leche', '🧂'=>'Sal', '🫙'=>'Frasco', '🫗'=>'Líquido', '🧴'=>'Botella'],
                        'Otros insumos' => ['📦'=>'Caja', '🛍️'=>'Bolsa', '🥡'=>'Envase', '🍴'=>'Cubiertos', '🧻'=>'Papel', '🧽'=>'Esponja', '🪵'=>'Leña', '🔥'=>'Combustible'],
                    ] as $grupo => $opciones)
                        <p>{{ $grupo }}</p>
                        <div class="inv-emojis-grupo">
                            @foreach($opciones as $emoji => $nombre)
                                <button type="button" data-emoji="{{ $emoji }}" aria-label="{{ $nombre }}" title="{{ $nombre }}">{{ $emoji }}</button>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="inv-fieldWrap">
            <label class="inv-fieldLabel" for="nombre">Nombre</label>
            <input class="inv-fieldInput" id="nombre" name="nombre" value="{{ old('nombre', $insumo->nombre ?? '') }}" placeholder="Ej. Pollo entero" maxlength="120" required>
        </div>
        @if(!$insumo)
            <div class="inv-fieldWrap">
                <label class="inv-fieldLabel" for="stock-inicial">Stock inicial</label>
                <input class="inv-fieldInput" id="stock-inicial" name="stock_inicial" type="number" min="0" step="0.001" value="{{ old('stock_inicial', 0) }}" required>
            </div>
        @else
            <p class="inv-modalSub">Para actualizar el stock, registra un movimiento en Inventario.</p>
        @endif
        <div class="inv-fieldWrap">
            <label class="inv-fieldLabel" for="stock-minimo">Stock mínimo</label>
            <input class="inv-fieldInput" id="stock-minimo" name="stock_minimo" type="number" min="0" step="0.001" value="{{ old('stock_minimo', $insumo->stock_minimo ?? 0) }}" required>
        </div>
        <div class="inv-fieldWrap">
            <label class="inv-fieldLabel" for="costo">Costo unitario (S/)</label>
            <input class="inv-fieldInput" id="costo" name="costo_unitario" type="number" min="0" step="0.01" value="{{ old('costo_unitario', $insumo->costo_unitario ?? 0) }}" required>
        </div>
        <div class="inv-fieldWrap">
            <label class="inv-fieldLabel" for="proveedor">Proveedor</label>
            <input class="inv-fieldInput" id="proveedor" list="opciones-proveedor" name="proveedor" maxlength="150" placeholder="Ej. Avícola Don Jorge" value="{{ old('proveedor', $proveedores->get($insumo?->proveedor_id)) }}" aria-describedby="ayuda-proveedor">
            <datalist id="opciones-proveedor">
                @foreach($proveedores as $nombre)<option value="{{ $nombre }}"></option>@endforeach
            </datalist>
            <small id="ayuda-proveedor">Elige un proveedor o escribe un nombre nuevo para registrarlo en Compras.</small>
        </div>
        @if(!$insumo)
            <label class="recipe-choice"><input type="checkbox" name="indivisible" value="1" @checked(old('indivisible'))> Controlar por piezas enteras (sin fracciones)</label>
        @endif
        <div class="inv-twoCol">
            <div>
                <label class="inv-fieldLabel" for="categoria">Categoría</label>
                <select class="inv-fieldSelect" id="categoria" name="categoria_insumo_id">
                    <option value="">Sin categoría</option>
                    @foreach($categorias as $categoria)
                        <option value="{{ $categoria->id }}" @selected(old('categoria_insumo_id', $insumo->categoria_insumo_id ?? '') == $categoria->id)>{{ $categoria->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="inv-fieldLabel" for="unidad">Unidad</label>
                <select class="inv-fieldSelect" id="unidad" name="unidad_id" required @disabled($insumo)>
                    @foreach($unidades as $unidad)
                        <option value="{{ $unidad->id }}" @selected(old('unidad_id', $insumo->unidad_id ?? '') == $unidad->id)>{{ $unidad->nombre }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="inv-modalBtns">
            <button type="submit" class="inv-btnModalPrimary">Guardar</button>
            <button type="button" class="inv-btnModalSecondary" data-cerrar-dialogo hidden>Cancelar</button>
        </div>
    </form>
</div>
@endsection
