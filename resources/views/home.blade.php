@extends('layouts.publico', ['estilos' => ['InicioPage'], 'claseCuerpo' => 'home-body'])
@section('title', 'Del pedido al cobro')
@section('content')
<a class="ui-skip" href="#contenido">Saltar al contenido</a>
<header class="home-nav home-wrap">
  <a class="home-brand" href="{{ route('home') }}" aria-label="Brostería, inicio"><img src="{{ asset('assets/brand/brosters-logo.webp') }}" width="48" height="48" alt=""><span>Brostería<small>BROST3RS ERP</small></span></a>
  <nav aria-label="Navegación principal">
    <a href="#sistema">El sistema</a>
    <a href="#flujo">Cómo funciona</a>
    <a href="#equipo">El equipo</a>
    <a href="{{ route('menu') }}">Ver carta</a>
  </nav>
  <div class="home-navActions">
    <button type="button" class="home-theme ui-icon-action" data-theme-toggle aria-label="Activar modo claro">
      <span class="ui-icon ui-icon-sun" aria-hidden="true"></span>
      <span class="ui-icon ui-icon-moon" aria-hidden="true"></span>
      <span data-theme-label>Modo claro</span>
    </button>
    <a class="home-button home-buttonSmall" href="{{ route(auth()->check() ? 'dashboard' : 'login') }}">
      <span class="home-accessLong">{{ auth()->check() ? 'Ir a mi espacio' : 'Acceso al personal' }}</span>
      <span class="home-accessShort">{{ auth()->check() ? 'Mi espacio' : 'Ingresar' }}</span>
      <span class="ui-icon ui-icon-arrow-up-right" aria-hidden="true"></span>
    </a>
  </div>
</header>
<main id="contenido" tabindex="-1">
  <div class="home-heroBand">
  <section class="home-hero home-wrap" aria-labelledby="homeTitle">
    <div class="home-heroCopy">
      <h1 id="homeTitle">Coordina tu brostería, <em>del pedido al cobro.</em></h1>
      <p class="home-lead">Registra los pedidos de tus mesas, sigue cada tanda en Cocina y cobra con el consumo a la vista.</p>
      <div class="home-heroActions"><a class="home-button" href="{{ route(auth()->check() ? 'dashboard' : 'login') }}">{{ auth()->check() ? 'Ir a mi espacio' : 'Ingresar al sistema' }} <span class="ui-icon ui-icon-arrow-right" aria-hidden="true"></span></a><a class="home-textLink" href="#sistema">Conoce el sistema <span class="ui-icon ui-icon-arrow-down" aria-hidden="true"></span></a></div>
      @guest
      <p class="home-accessNote"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>Ingresa con tu DNI y tu cuenta de personal.</p>
      @endguest
    </div>
    <div class="home-showcase" role="region" aria-roledescription="carrusel" aria-label="Conoce Brost3rs ERP">
      <div class="home-slides" aria-live="polite" aria-atomic="true">
        <figure class="home-heroArt home-slide" data-slide role="group" aria-roledescription="diapositiva" aria-label="1 de 3: El equipo">
          <img src="{{ asset('assets/brand/equipo-brosters.webp') }}" width="1536" height="1024" fetchpriority="high" alt="Los tres gallos de Brost3rs coordinan un pedido, preparan el pollo y se alistan para servirlo.">
          <figcaption>Un mismo pedido para Atención, Cocina y Caja</figcaption>
        </figure>
        <figure class="home-heroArt home-slide" data-slide hidden role="group" aria-roledescription="diapositiva" aria-label="2 de 3: La operación">
          <img src="{{ asset('assets/brand/carrusel-operacion.webp') }}" width="960" height="640" alt="Un gallo toma nota del pedido mientras Cocina le entrega un plato de pollo broaster.">
          <figcaption>De la mesa a Cocina y al cobro</figcaption>
        </figure>
        <figure class="home-heroArt home-slide" data-slide hidden role="group" aria-roledescription="diapositiva" aria-label="3 de 3: El negocio">
          <img src="{{ asset('assets/brand/carrusel-gestion.webp') }}" width="960" height="640" alt="Un gallo revisa sus apuntes junto a los insumos y la caja registradora.">
          <figcaption>Organiza la caja, el inventario y al equipo</figcaption>
        </figure>
      </div>
      <div class="home-carouselControls" hidden>
        <div class="ui-flex ui-items-center ui-gap-2" role="group" aria-label="Elegir diapositiva"><button type="button" data-slide-to="0" aria-label="Ver el equipo" aria-pressed="true"></button><button type="button" data-slide-to="1" aria-label="Ver la operación" aria-pressed="false"></button><button type="button" data-slide-to="2" aria-label="Ver el negocio" aria-pressed="false"></button></div>
        <span class="home-slideCount" aria-hidden="true">01 / 03</span>
        <div class="ui-flex ui-gap-2">
          <button type="button" data-slide-play aria-label="Pausar avance automático">
            <span class="ui-icon ui-icon-pause" aria-hidden="true"></span>
            <span class="ui-icon ui-icon-play" aria-hidden="true" hidden></span>
          </button>
          <button type="button" data-slide-prev aria-label="Diapositiva anterior"><span class="ui-icon ui-icon-arrow-left" aria-hidden="true"></span></button>
          <button type="button" data-slide-next aria-label="Diapositiva siguiente"><span class="ui-icon ui-icon-arrow-right" aria-hidden="true"></span></button>
        </div>
      </div>
    </div>
  </section>
  </div>
  <section class="home-section home-wrap" id="sistema" aria-labelledby="systemTitle">
    <div class="home-sectionHead">
      <h2 id="systemTitle">Herramientas para cada área</h2>
      <p>Atiende pedidos, organiza tus insumos y coordina al equipo durante el turno.</p>
    </div>
    <div class="home-featureGrid">
      <article class="home-feature">
        <img class="home-featureMedia" src="{{ asset('assets/brand/home-servicio.webp') }}" width="760" height="475" alt="" loading="lazy" decoding="async">
        <div class="home-featureCopy">
          <h3>De la mesa a la caja</h3>
          <p>Registra pedidos y confirma qué platos se entregaron antes de cobrar. Consulta el consumo sin volver a abrir el pedido.</p>
          <a class="home-textLink" href="#flujo">Ver cómo avanza un pedido <span class="ui-icon ui-icon-arrow-down" aria-hidden="true"></span></a>
        </div>
      </article>
      <article class="home-feature">
        <img class="home-featureMedia" src="{{ asset('assets/brand/home-inventario.webp') }}" width="760" height="475" alt="" loading="lazy" decoding="async">
        <div class="home-featureCopy">
          <h3>Compras e inventario</h3>
          <p>Consulta qué insumos recibiste, cuánto stock queda disponible y qué cantidades están reservadas para los pedidos.</p>
        </div>
      </article>
      <article class="home-feature">
        <img class="home-featureMedia" src="{{ asset('assets/brand/home-equipo.webp') }}" width="760" height="475" alt="" loading="lazy" decoding="async">
        <div class="home-featureCopy">
          <h3>El equipo y tus clientes</h3>
          <p>Organiza los accesos, horarios y asistencia del personal. Consulta las compras y los beneficios de tus clientes.</p>
          <a class="home-textLink" href="#equipo">Conocer los roles <span class="ui-icon ui-icon-arrow-down" aria-hidden="true"></span></a>
        </div>
      </article>
    </div>
  </section>
  <section class="home-process home-wrap" id="flujo" aria-labelledby="flowTitle">
    <div><h2 id="flowTitle">Así avanza un pedido</h2><p class="home-processIntro">Cada paso deja el pedido listo para el siguiente. Cocina y atención trabajan con el mismo detalle.</p></div>
    <ol class="home-steps"><li><b>01</b><div><h3>Abre la mesa y toma el pedido</h3><p>Añade productos, piezas, notas y el cliente si desea identificarse.</p></div></li><li><b>02</b><div><h3>Cocina prepara por cantidades</h3><p>Sigue cada tanda y las unidades listas de cada producto.</p></div></li><li><b>03</b><div><h3>Atención confirma la entrega</h3><p>Comprueba que todos los productos llegaron satisfactoriamente.</p></div></li><li><b>04</b><div><h3>Concreta la venta y el cobro</h3><p>Conserva el pedido al pasar al pago y registra el movimiento en caja.</p></div></li></ol>
  </section>
  <section class="home-team home-wrap" id="equipo" aria-labelledby="teamTitle">
    <div>
      <h2 id="teamTitle">Un espacio para cada rol</h2>
      <dl class="home-rolesDetalle">
        <div><dt>Camareros</dt><dd>Abren mesas, toman pedidos y confirman entregas.</dd></div>
        <div><dt>Cocineros</dt><dd>Revisan tandas y marcan las unidades listas.</dd></div>
        <div><dt>Operación</dt><dd>Gestiona ventas, caja, compras e inventario.</dd></div>
        <div><dt>Superadministración</dt><dd>Administra personal, accesos y configuración.</dd></div>
      </dl>
    </div>
    <div class="home-accessCard">
      <h3>Acceso al personal</h3>
      @guest<p>Si todavía no tienes una cuenta, solicítala al administrador del local.</p>@endguest
      <a class="home-button" href="{{ route(auth()->check() ? 'dashboard' : 'login') }}">{{ auth()->check() ? 'Ir a mi espacio' : 'Ingresar al sistema' }} <span class="ui-icon ui-icon-arrow-right" aria-hidden="true"></span></a>
    </div>
  </section>
</main>
<footer class="home-footer home-wrap"><span><strong>Brostería</strong> · Brost3rs ERP</span><a href="{{ route(auth()->check() ? 'dashboard' : 'login') }}">{{ auth()->check() ? 'Ir a mi espacio' : 'Acceso al personal' }} <span class="ui-icon ui-icon-arrow-up-right" aria-hidden="true"></span></a></footer>
@endsection

@push('scripts')
    @include('layouts.script', ['script' => 'inicio'])
@endpush
