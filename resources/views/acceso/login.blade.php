@extends('layouts.publico', ['estilos' => ['sweetalert2-v11', 'LoginForm', 'AccesoPage'], 'claseCuerpo' => 'auth-body'])
@section('title', 'Iniciar sesión')
@section('content')
<a class="ui-skip" href="#contenido">Saltar al contenido</a>
<a class="login-back" href="{{ route('home') }}">← Volver al inicio</a>

<button type="button" class="login-theme" data-theme-toggle><span class="ui-icon ui-icon-sun" aria-hidden="true"></span><span class="ui-icon ui-icon-moon" aria-hidden="true"></span><span data-theme-label>Modo claro</span></button>
<div class="login-page">

  <!-- Panel izquierdo hero — solo visible en desktop -->
  <div class="login-hero">
    <div class="login-heroBg">
      <img src="{{ asset('assets/brand/equipo-brosters.webp') }}" alt="">
    </div>
    <div class="login-heroContent">
      <div class="login-heroTag">Sistema ERP</div>
      <h2 class="login-heroTitle">
        Gestiona tu<br><span>Brostería</span><br>con orden
      </h2>
      <p class="login-heroDesc">Controla pedidos, inventario y ventas desde un solo lugar.</p>
      <div class="login-heroStats">
        <div><span class="login-statNum">Mesas</span><span class="login-statLabel">Atención conectada</span></div>
        <div><span class="login-statNum">Cocina</span><span class="login-statLabel">Cada plato cuenta</span></div>
        <div><span class="login-statNum">Ventas</span><span class="login-statLabel">Todo en orden</span></div>
      </div>
    </div>
  </div>

  <!-- Panel derecho — login -->
  <main class="login-right" id="contenido" tabindex="-1">
    <div class="login-card">

      <div class="login-logoRow">
        <div class="login-logoIcon">
          <img src="{{ asset('assets/brand/brosters-logo.webp') }}" alt="logo">
        </div>
        <span class="login-logoName">Brostería</span>
      </div>

      <h1 class="login-title">Bienvenido de nuevo</h1>
      <p class="login-subtitle">Ingresa tus credenciales para continuar</p>

      <form id="loginForm" method="post" action="{{ route('login.submit') }}" data-retry-seconds="{{ session('espera', 0) }}" @if(config('services.recaptcha.enabled')) data-recaptcha @endif>
        @csrf
        <div class="login-fields">
          <div class="login-fieldGroup">
            <label class="login-label" for="dniInput">DNI</label>
            <div class="login-inputWrapper">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                <circle cx="8" cy="10" r="2"/><path d="M5 16a3 3 0 0 1 6 0M14 9h4M14 13h4"/>
              </svg>
              <input type="text" name="dni" id="dniInput" placeholder="8 dígitos" pattern="[0-9]{8}" maxlength="8" inputmode="numeric"
                     value="{{ old('dni') }}" class="login-input" autocomplete="username" required @if($errors->has('dni')) aria-invalid="true" aria-describedby="loginError" @endif>
            </div>
          </div>

          <div class="login-fieldGroup">
            <label class="login-label" for="passwordInput">Contrase&ntilde;a</label>
            <div class="login-inputWrapper">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                <path d="M7 11V7a5 5 0 0110 0v4"/>
              </svg>
              <input type="password" name="password" id="passwordInput" placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;"
                     class="login-input" autocomplete="current-password" maxlength="128" required @if($errors->has('password')) aria-invalid="true" aria-describedby="loginError" @endif>
              <button type="button" class="login-eyeBtn" id="eyeBtn" aria-label="Mostrar contraseña" aria-pressed="false">
                <svg id="eyeOpen" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                  <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                </svg>
                <svg id="eyeClosed" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" hidden>
                  <path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94"/>
                  <path d="M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/>
                  <line x1="1" y1="1" x2="23" y2="23"/>
                </svg>
              </button>
            </div>
          </div>
        </div>

        @if($errors->any())
        <div class="login-errorBox" id="loginError" role="alert" tabindex="-1">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
          </svg>
          <div>@foreach($errors->all() as $mensaje)<p>{{ $mensaje }}</p>@endforeach</div>
        </div>
        @endif

        <p id="loginRetryStatus" class="login-retry" role="status" hidden></p>

        @if(config('services.recaptcha.enabled'))
          <div id="loginCaptcha" class="login-captcha">
            <p data-mensaje role="status">{{ config('services.recaptcha.site_key') ? 'Cargando la verificación de seguridad…' : 'La verificación de seguridad aún no está configurada.' }}</p>
            <div data-verificacion data-sitio="{{ config('services.recaptcha.site_key') }}"></div>
            <input type="hidden" name="captcha">
            <noscript>Este navegador tiene JavaScript desactivado. Actívalo para poder ingresar.</noscript>
          </div>
        @endif
        <button type="submit" class="login-loginBtn" id="loginBtn" @disabled(config('services.recaptcha.enabled') || session('espera', 0) > 0)>
          Ingresar
        </button>
        <p id="loginProgress" class="login-retry" role="status" hidden></p>

        <p class="login-hint">Solicita tu cuenta al administrador.</p>
      </form>

    </div>
  </main>
</div>
@endsection

@push('scripts')
    @include('layouts.script', ['script' => 'sweetalert2-v11'])
    @include('layouts.script', ['script' => 'acceso'])
@endpush
