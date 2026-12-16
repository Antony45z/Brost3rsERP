@extends('layouts.publico', ['estilos' => ['MenuPublico']])
@section('title', 'Carta')
@section('content')
<div class="menu-page">
    <a class="ui-skip" href="#contenido">Saltar al contenido</a>
    <div class="menu-topbar">
        <a class="menu-homeLink" href="{{ route('home') }}">← Brostería · Inicio</a>
        <button class="menu-theme" type="button" data-theme-toggle>Modo claro</button>
    </div>
    <main id="contenido" tabindex="-1">
        <header class="menu-cover">
            <img class="menu-coverLogo" src="{{ asset('assets/brand/brosters-logo.webp') }}" alt="" width="88" height="88">
            <h1 class="menu-coverTitle">Brost<span>3</span>ría</h1>
            <p class="menu-coverTagline">Carta de precios · {{ now()->year }}</p>
            <div class="menu-dots" aria-hidden="true"></div>
        </header>
        @if($productos->isNotEmpty())
            <nav class="menu-categories" aria-label="Categorías de la carta">
                @foreach($productos as $categoria => $items)
                    <a href="#menu-category-{{ $loop->index }}">{{ $categoria }}</a>
                @endforeach
            </nav>
        @endif
        @php
            $estilosCategoria = ['oscura', 'naranja', 'crema', 'oscura', 'naranja'];
        @endphp
        @forelse($productos as $categoria => $items)
            @php
                $estilo = $estilosCategoria[$loop->index % count($estilosCategoria)];
                $foto = $items->map(fn ($item) => \App\Http\Controllers\CatalogoController::idImagen($item->imagen_url))->filter()->first();
            @endphp
            <section class="menu-section menu-section--{{ $estilo }}" id="menu-category-{{ $loop->index }}" aria-labelledby="menu-title-{{ $loop->index }}">
                <header class="menu-secHead">
                    <h2 class="menu-secTitle" id="menu-title-{{ $loop->index }}">{{ $categoria }}</h2>
                    @if($items->first()->subtitulo)<p class="menu-secSub">{{ $items->first()->subtitulo }}</p>@endif
                    <div class="menu-dots" aria-hidden="true"></div>
                </header>
                <div class="menu-secBody{{ $loop->even ? ' menu-secBody--fotoDerecha' : '' }}">
                    <div class="menu-secFoto">
                        <img src="{{ $foto ? route('productos.imagen', $foto) : asset('assets/brand/home-servicio.webp') }}" alt="" width="480" height="360" loading="lazy" decoding="async">
                    </div>
                    <ul class="menu-items">
                        @foreach($items as $item)
                            <li class="menu-item">
                                <div class="menu-itemLeft">
                                    <h3 class="menu-itemName">{{ $item->nombre }}</h3>
                                    @if($item->descripcion)<p class="menu-itemDesc">{{ $item->descripcion }}</p>@endif
                                </div>
                                <p class="menu-itemPrice">S/ {{ number_format((float) $item->precio, 2) }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @empty
            <p class="menu-empty">Estamos preparando nuestra carta. Consulta los productos disponibles con el personal.</p>
        @endforelse
    </main>
    <footer class="menu-footer">
        <strong>Brost<span>3</span>ría</strong>
        <div class="menu-dots" aria-hidden="true"></div>
        <p>Precios en soles · Consulta disponibilidad con el personal.</p>
    </footer>
</div>
@endsection
