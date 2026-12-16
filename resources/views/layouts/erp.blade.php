@php
    $cuenta = auth()->user();
    $familia = explode('.', request()->route()?->getName() ?? '')[0];
    $estilosPorModulo = ['dashboard' => ['DashboardPage'],
        'ventas' => ['POSLayout','ClientePOS','Numpad','PedidosPOS','FacturacionPage'],
        'mesas' => ['MesasPage','FacturacionPage','POSLayout','ClientePOS','Numpad','PedidosPOS'],
        'cocina' => ['CocinaPage'],
        'productos' => ['ProductosPage','InventarioPage','RecetasPage'],
        'recetas' => ['InventarioPage','RecetasPage','CocinaPage'],
        'caja' => ['CajaPage'],
        'compras' => ['AbastecimientoPage','ComprasPage'],
        'preparacion' => ['AbastecimientoPage'],
        'inventario' => ['InventarioPage'],
        'alertas' => ['InventarioPage'],
        'personal' => ['EmpleadosPage','ConfiguracionPage'],
        'perfil' => ['PerfilPage'],
        'laboral' => ['EmpleadosPage','ConfiguracionPage','FacturacionPage'],
        'configuracion' => ['ConfiguracionPage'],
        'facturacion' => ['ConfiguracionPage','FacturacionPage'],
        'reportes' => ['ReportesPage']];
    $estilos = ['erp', 'layout', 'Sidebar', 'Navbar', 'sweetalert2-v11', ...($estilosPorModulo[$familia] ?? [])];
@endphp
<!doctype html>
<html lang="es-PE">
<head>@include('layouts.recursos')</head>
<body>
    <a class="ui-skip" href="#contenido">Saltar al contenido</a>
    @if($cuenta)
        @php($fotoCuenta = session('foto_perfil'))
        <div class="lay-layout">
        @include('layouts.sidebar')
        <div class="lay-main">
        @include('layouts.navbar')
    @endif
    <main class="lay-content" id="contenido" tabindex="-1">
        @if(session('estado'))
            <p class="notice" role="status" data-alerta-registro data-dialogo-omitir>{{ session('estado') }}</p>
        @endif
        @if($errors->any())
            <section class="notice error" aria-labelledby="errores" role="alert" data-dialogo-omitir>
                <h2 id="errores">Revisa los datos</h2>
                <ul>@foreach($errors->all() as $mensaje)<li>{{ $mensaje }}</li>@endforeach</ul>
            </section>
        @endif
        @if($cuenta && !$cuenta->esAdministrador() && !request()->routeIs('perfil'))
            @include('layouts.asistencia')
        @endif
        @if($cuenta?->puedeAtenderMesas())
            <section class="notice" aria-labelledby="cobro-pendiente-titulo" data-dialogo-omitir data-resultado-cobro="{{ route('ventas.recuperar') }}"
                data-usuario="{{ $cuenta->id }}" data-confirmado="{{ request()->routeIs('ventas.detalle') ? session('cobro_confirmado') : '' }}" hidden>
                <h2 id="cobro-pendiente-titulo" tabindex="-1">Cobro pendiente de confirmar</h2>
                <p data-estado-cobro role="status">Consulta el resultado antes de volver a cobrar al cliente.</p>
                <button type="button" data-consultar-cobro>Recuperar resultado</button>
                <button type="button" data-revisado-cobro hidden>Ya revisé el historial. Cerrar aviso</button>
            </section>
        @endif
        @yield('content')
    </main>
    @if($cuenta)
        </div>
        </div>
        @include('layouts.script', ['script' => 'sidebar'])
        @include('layouts.script', ['script' => 'navegacion'])
        @include('layouts.script', ['script' => 'receta'])
        @include('layouts.script', ['script' => 'carrito'])
        @if($familia === 'compras')
            @include('layouts.script', ['script' => 'compras-pedido'])
        @endif
        @if($familia === 'inventario')
            @include('layouts.script', ['script' => 'insumo-emoji'])
        @endif
        @if(in_array($familia, ['ventas', 'mesas'], true))
            @include('layouts.script', ['script' => 'cliente-pos'])
        @endif
        @include('layouts.script', ['script' => 'pagos'])
        @if($cuenta->puedeAtenderMesas())
            @include('layouts.script', ['script' => 'recuperar-cobro'])
        @endif
        @include('layouts.script', ['script' => 'dialogos'])
        @if(in_array($familia, ['productos', 'perfil'], true))
            @include('layouts.script', ['script' => 'foto-previa'])
        @endif
        @include('layouts.script', ['script' => 'sweetalert2-v11'])
        @include('layouts.script', ['script' => 'alertas-registro'])
        @if($familia === 'personal')
            @include('layouts.script', ['script' => 'empleados-ficha'])
        @endif
    @endif
    @stack('scripts')
</body>
</html>
