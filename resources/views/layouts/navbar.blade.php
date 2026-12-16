<header class="nb-navbar">
  <div class="nb-left"><span class="nb-context">Brost3rs ERP</span>
    <p class="nb-title">@yield('title')</p>
  </div>

  <div class="nb-right">
    <button class="nb-iconBtn" id="nbThemeBtn" type="button" data-theme-toggle aria-label="Cambiar tema" title="Cambiar tema">
      <svg id="nbThemeSun" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
        <circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/>
        <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
        <line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/>
        <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
      </svg>
      <svg id="nbThemeMoon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" hidden>
        <path d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/>
      </svg>
    </button>

    @if($cuenta->puedeAtenderMesas())
    <div class="nb-notifWrapper" data-notif>
      <button class="nb-iconBtn" id="nbNotifBtn" type="button" aria-label="Notificaciones" aria-expanded="false" aria-controls="nbDropdown" data-notif>
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
          <path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/>
        </svg>
        <span class="nb-badge" id="nbBadge" hidden>0</span>
      </button>

      <div class="nb-dropdown" id="nbDropdown" hidden data-notif>
        <div class="nb-dropdownHeader">
          <span>Notificaciones</span>
          @if($cuenta->esOperador())<a class="nb-clearBtn" href="{{ route('alertas') }}">Ver alertas</a>@endif
        </div>
        <div id="nbKitchenList" class="nb-notifEmpty" data-avisos="{{ route('cocina.avisos') }}" aria-live="polite"><a href="{{ route('mesas') }}">Ver pedidos de mesa</a></div>
      </div>
    </div>
    @endif
  </div>
</header>
