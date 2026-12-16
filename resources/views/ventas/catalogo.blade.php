<section class="pos-catalogo" aria-labelledby="pos-catalogo">
    <h2 id="pos-catalogo">Productos</h2>
    @if($catalogoPos->isNotEmpty())
        <label class="pos-catalogToolbar" data-pos-busqueda hidden>Buscar productos<input type="search" maxlength="100" placeholder="Nombre del producto…" autocomplete="off"></label>
        <div class="pos-filtros" data-pos-filtros hidden aria-label="Categorías de producto">
            <button type="button" data-categoria="" aria-pressed="true">Todos</button>
            @foreach($catalogoPos->pluck('categoria', 'categoria_id')->sort() as $id => $nombre)
                <button type="button" data-categoria="{{ $id }}" aria-pressed="false">{{ $nombre }}</button>
            @endforeach
        </div>
        <div class="pos-products" data-pos-productos hidden>
            @foreach($catalogoPos->groupBy('id') as $opciones)
                @php($producto = $opciones->first())
                <article class="pos-productCard" data-grupo="{{ $producto->categoria_id }}" data-nombre="{{ $producto->nombre }}">
                    <div class="pos-productImg" aria-hidden="true">
                        @if($imagen = \App\Http\Controllers\CatalogoController::idImagen($producto->imagen_url))
                            <img src="{{ route('productos.imagen', $imagen) }}" alt="" width="240" height="160" loading="lazy">
                        @else
                            <span>{{ $producto->emoji ?: '🍽️' }}</span>
                        @endif
                    </div>
                    <h3 class="pos-productName">{{ $producto->nombre }}</h3>
                    <p class="pos-productPrice">S/ {{ number_format((float) $producto->precio, 2) }}</p>
                    @if($opciones->every(fn ($opcion) => $opcion->motivo !== null))
                        <small class="pos-stock">{{ $producto->motivo }}</small>
                    @endif
                    @if($producto->requiere_pieza && $producto->pieza !== '')
                        <details class="pos-piezas">
                            <summary class="pos-elegir-pieza">Elegir {{ $opciones->pluck('pieza')->contains(fn ($pieza) => in_array($pieza, ['pecho', 'pierna'], true)) ? 'pieza' : 'opción' }}<span class="sr-only"> de {{ $producto->nombre }}</span></summary>
                            <div class="pos-piezas-lista" role="group" aria-label="Opciones de {{ $producto->nombre }}">
                                @foreach($opciones as $opcion)
                                    <button type="button"
                                        @if($opcion->motivo === null) data-pos-opcion="{{ $opcion->id.':'.$opcion->pieza }}" @endif
                                        @disabled($opcion->motivo !== null)
                                        aria-label="{{ $opcion->motivo === null ? 'Agregar ' : 'No disponible: ' }}{{ $opcion->nombre }} · {{ $opcion->pieza_nombre }}">
                                        <span>{{ $opcion->pieza_nombre }}</span>
                                        @if($opcion->motivo !== null)<small>{{ $opcion->motivo }}</small>@endif
                                    </button>
                                @endforeach
                            </div>
                        </details>
                    @elseif($producto->motivo === null)
                        <button class="pos-addBtn" type="button" data-pos-opcion="{{ $producto->id.':' }}" aria-label="Agregar {{ $producto->nombre }}">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg>
                        </button>
                    @endif
                </article>
            @endforeach
        </div>
        <p class="sr-only" role="status" data-pos-mensaje></p>
        <p class="pos-error-stock" role="status" data-pos-rechazo hidden></p>
    @else
        <p>No hay productos activos. Puedes activarlos en Productos.</p>
    @endif
</section>
