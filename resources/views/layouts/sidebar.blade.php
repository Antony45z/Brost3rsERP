<button class="sb-menuBtn" id="sbMenuBtn" type="button" aria-controls="sbSidebar" aria-expanded="false" aria-label="Abrir menú">&#9776;</button>
<div class="sb-overlay" id="sbOverlay" hidden></div>

<aside class="sb-sidebar" id="sbSidebar">
  <button class="sb-closeBtn" id="sbCloseBtn" type="button" aria-label="Cerrar menú">&#10005;</button>

  <a class="sb-logo" href="{{ route('dashboard') }}" aria-label="Brostería, inicio">
    <span class="sb-logoIcon"><img src="{{ asset('assets/brand/brosters-logo.webp') }}" width="46" height="46" alt=""></span>
    <span class="sb-brandName">Broster&iacute;a<small>Tu negocio, en orden</small></span>
  </a>

  <nav class="sb-nav" aria-label="Navegación principal">
<div class="sb-section"><button class="sb-sectionHeader" data-section="Operacion" aria-expanded="true" aria-controls="sbOperacion"><span>Operación</span><svg class="sb-chevron" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button><div class="sb-items" data-section-items="Operacion" id="sbOperacion">
<a href="{{ route('dashboard') }}" class="sb-navItem{{ request()->routeIs('dashboard', 'dashboard.*') ? ' sb-active' : '' }}" @if(request()->routeIs('dashboard', 'dashboard.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
          <span class="sb-itemLabel">Resumen</span>@if(request()->routeIs('dashboard', 'dashboard.*'))<span class="sb-dot"></span>@endif</a>
@if($cuenta->esOperador())
<a href="{{ route('reportes') }}" class="sb-navItem{{ request()->routeIs('reportes', 'reportes.*') ? ' sb-active' : '' }}" @if(request()->routeIs('reportes', 'reportes.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 3v18h17M8 16v-4M13 16V8M18 16V5"/></svg><span class="sb-itemLabel">Reportes</span></a>
<a href="{{ route('ventas') }}" class="sb-navItem{{ request()->routeIs('ventas', 'ventas.*') ? ' sb-active' : '' }}" @if(request()->routeIs('ventas', 'ventas.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3h2l2.4 12h11.8l2-8H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg>
          <span class="sb-itemLabel">Ventas</span>@if(request()->routeIs('ventas', 'ventas.*'))<span class="sb-dot"></span>@endif</a>
@endif
@if($cuenta->puedeAtenderMesas())
<a href="{{ route('mesas') }}" class="sb-navItem{{ request()->routeIs('mesas', 'mesas.*') ? ' sb-active' : '' }}" @if(request()->routeIs('mesas', 'mesas.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="6" width="14" height="12" rx="3"/><path d="M9 2h6M9 22h6M2 10v4M22 10v4"/></svg><span class="sb-itemLabel">Mesas</span></a>
@endif
<a href="{{ route('cocina') }}" class="sb-navItem{{ request()->routeIs('cocina', 'cocina.*') ? ' sb-active' : '' }}" @if(request()->routeIs('cocina', 'cocina.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M7 14a5 5 0 0 1-1-10 6 6 0 0 1 12 0 5 5 0 0 1-1 10v7H7zM7 17h10"/></svg><span class="sb-itemLabel">Cocina</span></a>@if($cuenta->esOperador())
<a href="{{ route('caja') }}" class="sb-navItem{{ request()->routeIs('caja', 'caja.*') ? ' sb-active' : '' }}" @if(request()->routeIs('caja', 'caja.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="15" rx="3"/><path d="M4 5V4a1 1 0 0 1 1-1h13"/><path d="M21 11h-6v5h6"/><path d="M17 13.5h.01"/></svg>
          <span class="sb-itemLabel">Caja</span>@if(request()->routeIs('caja', 'caja.*'))<span class="sb-dot"></span>@endif</a>
@endif
@if($cuenta->puedeAtenderMesas())
<a href="{{ route('facturacion') }}" class="sb-navItem{{ request()->routeIs('facturacion', 'facturacion.*') ? ' sb-active' : '' }}" @if(request()->routeIs('facturacion', 'facturacion.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 7h6M9 11h6M9 15h3"/></svg><span class="sb-itemLabel">Comprobantes</span></a>
@endif

@if($cuenta->puedeConsultarProductos())
<a href="{{ route('preparacion') }}" class="sb-navItem{{ request()->routeIs('preparacion', 'preparacion.*') ? ' sb-active' : '' }}" @if(request()->routeIs('preparacion', 'preparacion.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 20 20 4M4 4l16 16M4 4c-3 4 1 8 5 5M15 15l5 5"/></svg><span class="sb-itemLabel">Preparación</span></a>
@endif
</div></div>
<div class="sb-section"><button class="sb-sectionHeader" data-section="Catalogo" aria-expanded="true" aria-controls="sbCatalogo"><span>Catálogo y clientes</span><svg class="sb-chevron" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button><div class="sb-items" data-section-items="Catalogo" id="sbCatalogo">
@if($cuenta->puedeConsultarProductos())
<a href="{{ route($cuenta->esOperador() ? 'productos' : 'recetas') }}" class="sb-navItem{{ request()->routeIs('productos', 'productos.*') || (!$cuenta->esOperador() && request()->routeIs('recetas','recetas.*')) ? ' sb-active' : '' }}" @if(request()->routeIs('productos', 'productos.*') || (!$cuenta->esOperador() && request()->routeIs('recetas','recetas.*'))) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 3v6a3 3 0 0 0 6 0V3M7 3v18M19 3c-4 0-5 8-1 10h1M19 3v18"/></svg>
          <span class="sb-itemLabel">{{ $cuenta->esOperador() ? 'Productos' : 'Productos y recetas' }}</span>@if(request()->routeIs('productos', 'productos.*') || (!$cuenta->esOperador() && request()->routeIs('recetas','recetas.*')))<span class="sb-dot"></span>@endif</a>
@if($cuenta->esOperador())
<a href="{{ route('recetas') }}" class="sb-navItem{{ request()->routeIs('recetas','recetas.*') ? ' sb-active' : '' }}" @if(request()->routeIs('recetas','recetas.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/></svg><span class="sb-itemLabel">Recetas</span></a>
@endif
@endif
@if($cuenta->esOperador())
<a href="{{ route('inventario') }}" class="sb-navItem{{ request()->routeIs('inventario', 'inventario.*') ? ' sb-active' : '' }}" @if(request()->routeIs('inventario', 'inventario.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5ZM3 8v9l9 5 9-5V8M12 13v9M7.5 5.5l9 5"/></svg>
          <span class="sb-itemLabel">Inventario</span>@if(request()->routeIs('inventario', 'inventario.*'))<span class="sb-dot"></span>@endif</a>
<a href="{{ route('compras') }}" class="sb-navItem{{ request()->routeIs('compras', 'compras.*') ? ' sb-active' : '' }}" @if(request()->routeIs('compras', 'compras.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 3h2l2 12h12l2-9H6M9 20h.01M18 20h.01"/></svg><span class="sb-itemLabel">Compras</span></a>
@endif
@if($cuenta->puedeAtenderMesas())
<a href="{{ route('clientes') }}" class="sb-navItem{{ request()->routeIs('clientes', 'clientes.*') ? ' sb-active' : '' }}" @if(request()->routeIs('clientes', 'clientes.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3M16 5a3 3 0 0 1 0 6M18 15a5 5 0 0 1 3 4v2"/></svg><span class="sb-itemLabel">Clientes</span></a>
@endif

</div></div>
@if($cuenta->esAdministrador())
<div class="sb-section"><button class="sb-sectionHeader" data-section="Administracion" aria-expanded="true" aria-controls="sbAdministracion"><span>Administración</span><svg class="sb-chevron" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button><div class="sb-items" data-section-items="Administracion" id="sbAdministracion">
<a href="{{ route('personal.empleados') }}" class="sb-navItem{{ request()->routeIs('personal.empleado*', 'personal.nuevo', 'laboral.ficha', 'laboral.editar') ? ' sb-active' : '' }}" @if(request()->routeIs('personal.empleado*', 'personal.nuevo', 'laboral.ficha', 'laboral.editar')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="5" width="16" height="16" rx="3"/><path d="M9 5V3h6v2"/><circle cx="12" cy="11" r="2"/><path d="M8 18a4 4 0 0 1 8 0"/></svg><span class="sb-itemLabel">Empleados</span></a><a href="{{ route('configuracion') }}" class="sb-navItem{{ request()->routeIs('configuracion', 'configuracion.*') ? ' sb-active' : '' }}" @if(request()->routeIs('configuracion', 'configuracion.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M4 17h16M8 4v6M16 14v6"/><circle cx="8" cy="7" r="2"/><circle cx="16" cy="17" r="2"/></svg><span class="sb-itemLabel">Configuraci&oacute;n</span></a>
</div></div>

@endif

</nav>

  <div class="sb-footer">
    <a href="{{ route('laboral.constancias') }}" class="sb-profileLink{{ request()->routeIs('laboral.constancias', 'laboral.constancias.*') ? ' sb-active' : '' }}" @if(request()->routeIs('laboral.constancias', 'laboral.constancias.*')) aria-current="page" @endif>Constancias de pago</a>
    <div class="sb-account">
      <div class="sb-avatar" aria-hidden="true">
        <span data-account-initial>{{ mb_substr($cuenta->nombre, 0, 1) }}</span>
        @if($fotoCuenta)
        <img data-account-photo src="{{ route('perfil.foto', $fotoCuenta) }}" alt="">
        @endif
      </div>
      <div class="sb-userInfo">
        <span class="sb-userName" data-account-name>{{ $cuenta->nombre }}</span>
        <span class="sb-userRole">{{ match($cuenta->rol?->nombre) { 'admin' => 'Superadministrador', 'empleado' => 'Operación', 'cocinero' => 'Cocinero', 'camarero' => 'Camarero', default => '' } }}</span>
      </div>
    </div>
    <div class="sb-accountActions">
      <a href="{{ route('perfil') }}" class="sb-profileLink{{ request()->routeIs('perfil', 'perfil.*') ? ' sb-active' : '' }}" @if(request()->routeIs('perfil', 'perfil.*')) aria-current="page" @endif><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg><span>Mi perfil</span></a>
      <form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="sb-logout" aria-label="Cerrar sesión" title="Cerrar sesión"><svg class="sb-navIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M14 8l4 4-4 4M9 12h12"/></svg><span>Salir</span></button></form>
    </div>
  </div>
</aside>
