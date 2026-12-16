<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OperacionMariaDbTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $nombre = getenv('BROSTERS_BASE_PRUEBAS');
        $puerto = getenv('BROSTERS_PUERTO_PRUEBAS');
        if (!$nombre || !$puerto || !preg_match('/\Abrosters_test_[a-f0-9]{10}\z/', $nombre)) {
            $this->markTestSkipped('Importa database/instalacion.sql en una base temporal local y especifica BROSTERS_BASE_PRUEBAS y BROSTERS_PUERTO_PRUEBAS.');
        }
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'mysql', 'database.connections.mysql.url' => null, 'database.connections.mysql.unix_socket' => '',
            'database.connections.mysql.host' => '127.0.0.1', 'database.connections.mysql.port' => (int) $puerto,
            'database.connections.mysql.database' => $nombre, 'database.connections.mysql.username' => getenv('BROSTERS_USUARIO_PRUEBAS') ?: 'root',
            'database.connections.mysql.password' => getenv('BROSTERS_PASSWORD_PRUEBAS') ?: '',
        ]);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::connection()->transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_mesas_cocina_cobro_y_anulacion(): void
    {
        $admin = $this->cuenta('admin', '99889901');
        $cocinero = $this->cuenta('cocinero', '99889902');
        $camarero = $this->cuenta('camarero', '99889903');
        $insumo = DB::table('insumos')->insertGetId(['nombre' => 'Pieza de prueba', 'unidad_id' => 1, 'indivisible' => 1, 'stock' => 20]);
        $producto = DB::table('productos')->insertGetId(['nombre' => 'Plato de prueba', 'categoria_id' => 1, 'precio' => '18.50']);
        DB::table('receta_producto')->insert(['producto_id' => $producto, 'insumo_id' => $insumo, 'cantidad' => 1]);
        $this->as($admin);
        $this->post(route('caja.abrir'), ['fondo' => '100.00'])->assertRedirect();
        $caja = DB::table('caja_sesiones')->value('id');
        $this->get(route('caja'))->assertOk()->assertSee('Efectivo esperado S/ 100.00');
        $this->get(route('ventas'))->assertOk()->assertSee('Plato de prueba');
        $this->post(route('mesas.crear'), ['nombre' => 'Mesa de prueba', 'capacidad' => 4, 'activo' => '1'])->assertRedirect();
        $mesa = DB::table('mesas')->value('id');
        $datos = ['solicitud' => (string) Str::uuid(), 'cliente_id' => '1', 'personas' => '3', 'notas' => 'Sin ají'];
        $datos['lineas'] = [['opcion' => $producto.':', 'cantidad' => '3']];
        $this->as($camarero);
        $ruta = route('mesas.guardar', $mesa);
        $this->post($ruta, $datos)->assertRedirect(route('mesas.pedido', $mesa));
        $this->post($ruta, $datos)->assertRedirect();
        $pedido = DB::table('pedidos_mesa')->first();
        $this->assertDatabaseCount('pedidos_mesa', 1);
        $this->assertDatabaseHas('insumos', ['id' => $insumo, 'stock' => 20, 'reservado' => 3]);
        $this->get(route('mesas.pedido', $mesa))->assertOk()->assertSee('S/ 55.50');
        $datos['personas'] = '5';
        $datos['lineas'][0]['cantidad'] = '5';
        $this->post($ruta, $datos + ['pedido_id' => $pedido->id, 'version' => 1])->assertRedirect();
        $this->assertDatabaseHas('pedidos_mesa', ['id' => $pedido->id, 'personas' => 5, 'version' => 2]);
        $this->assertDatabaseHas('insumos', ['id' => $insumo, 'stock' => 20, 'reservado' => 5]);
        $this->assertDatabaseHas('cocina_lineas', ['producto_id' => $producto, 'cantidad' => 2]);

        $cobro = route('mesas.cobrar', $pedido->id);
        $pago = ['version' => '2', 'metodo' => 'efectivo', 'recibido' => '95', 'esperado' => '92.50'];
        $this->post($cobro, $pago)->assertSessionHasErrors('pedido');
        $this->assertDatabaseCount('ventas', 0);
        foreach (DB::table('cocina_lineas')->get() as $linea) {
            $url = route('cocina.actualizar', [$linea->tanda_id, $linea->id]);
            $this->as($cocinero);
            $this->get(route('cocina'))->assertOk()->assertSee('Sin ají')->assertDontSee('55.50');
            foreach (['preparando', 'listo'] as $accion) {
                $this->post($url, ['accion' => $accion, 'cantidad' => $linea->cantidad, 'version' => $this->version($linea->tanda_id)])->assertRedirect()->assertSessionHasNoErrors();
            }
            $envio = ['accion' => 'entregado', 'cantidad' => $linea->cantidad, 'version' => $this->version($linea->tanda_id)];
            $this->post($url, $envio + ['conforme' => '1'])->assertForbidden();
            $this->as($camarero);
            $this->post($url, $envio)->assertSessionHasErrors('cocina');
            $this->post($url, $envio + ['conforme' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post($cobro, $pago)->assertRedirect()->assertSessionHasNoErrors();
        $venta = DB::table('ventas')->first();
        $this->assertDatabaseHas('ventas', ['id' => $venta->id, 'total' => '92.50', 'estado_pedido' => 'entregado']);
        $this->get(route('ventas.detalle', $venta->id))->assertOk()->assertSee('S/ 92.50');
        $this->post($cobro, $pago)->assertRedirect(route('ventas.detalle', $venta->id));
        $this->getJson(route('ventas.recuperar', ['pedido' => $pedido->id]))
            ->assertOk()->assertJsonPath('venta', route('ventas.detalle', $venta->id));
        $this->get(route('mesas'))->assertOk()->assertSee('Ver venta');
        $otroCamarero = $this->cuenta('camarero', '99889891');
        $this->as($otroCamarero);
        $this->get(route('mesas'))->assertOk()->assertDontSee('Ver venta');
        $this->get(route('ventas.detalle', $venta->id))->assertForbidden();
        $this->getJson(route('ventas.recuperar', ['pedido' => $pedido->id]))->assertOk()->assertJsonPath('venta', null);
        $this->assertDatabaseCount('ventas', 1);
        $this->assertDatabaseHas('insumos', ['id' => $insumo, 'stock' => 15, 'reservado' => 0]);
        $this->assertDatabaseHas('movimientos_caja', ['caja_sesion_id' => $caja, 'tipo' => 'ingreso', 'monto' => '92.50']);
        $this->as($admin);
        $this->get(route('dashboard'))->assertOk()->assertSee('Margen bruto')->assertSee('Plato de prueba');
        $this->post(route('ventas.anular', $venta->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('insumos', ['id' => $insumo, 'stock' => 20, 'reservado' => 0]);
        $this->assertDatabaseHas('movimientos_caja', ['caja_sesion_id' => $caja, 'tipo' => 'egreso', 'monto' => '92.50']);
        $this->post(route('caja.cerrar', $caja), ['contado' => 101])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('caja_sesiones', ['id' => $caja, 'estado' => 'cerrada', 'monto_esperado' => '100.00', 'diferencia' => '1.00']);
    }

    public function test_venta_respeta_reservas_y_permite_eliminar_solo_la_receta(): void
    {
        $admin = $this->cuenta('admin', '99889892');
        $cocinero = $this->cuenta('cocinero', '99889893');
        $this->as($admin);
        $this->post(route('caja.abrir'), ['fondo' => '100'])->assertRedirect();
        $insumo = DB::table('insumos')->insertGetId(['nombre' => 'Stock ajustado de prueba', 'unidad_id' => 1, 'indivisible' => 1, 'stock' => 2, 'reservado' => 1]);
        $producto = DB::table('productos')->insertGetId(['nombre' => 'Plato con una porción disponible', 'categoria_id' => 1, 'precio' => 10]);
        $combo = DB::table('productos')->insertGetId(['nombre' => 'Combo con plato', 'categoria_id' => 1, 'precio' => 12]);
        DB::table('receta_producto')->insert(['producto_id' => $producto, 'insumo_id' => $insumo, 'cantidad' => 1]);
        app(\App\Domain\Catalogo\ConfiguracionReceta::class)->guardar($combo, 'combo', [], [], [$producto => 1]);

        $solicitud = (string) Str::uuid();
        $pago = ['solicitud' => $solicitud, 'cliente_id' => 1, 'tipo' => 'local', 'metodo' => 'efectivo', 'recibido' => '30'];
        $this->post(route('ventas.guardar'), $pago + [
            'lineas' => [['opcion' => $producto.':', 'cantidad' => 1], ['opcion' => $combo.':', 'cantidad' => 1]],
        ])->assertSessionHasErrors();
        $this->assertDatabaseCount('ventas', 0);
        $this->post(route('ventas.guardar'), $pago + [
            'lineas' => [['opcion' => $producto.':', 'cantidad' => 1]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $venta = DB::table('ventas')->value('id');
        $this->getJson(route('ventas.recuperar', ['solicitud' => $solicitud]))
            ->assertOk()->assertJsonPath('venta', route('ventas.detalle', $venta));
        $this->get(route('ventas'))->assertOk()->assertSee('Insumo insuficiente o no disponible: Stock ajustado de prueba');

        $this->as($cocinero);
        $this->delete(route('productos.receta.eliminar', $producto))->assertForbidden();
        $this->as($admin);
        $this->delete(route('productos.receta.eliminar', $producto))->assertRedirect(route('recetas'));
        $this->assertDatabaseHas('productos', ['id' => $producto, 'disponible' => 1]);
        $this->assertDatabaseMissing('receta_producto', ['producto_id' => $producto]);
        $this->assertDatabaseMissing('combo_opcion_consumos', ['producto_id' => $combo]);
        $this->assertDatabaseHas('combo_producto', ['producto_id' => $combo, 'componente_id' => $producto]);
        $this->assertDatabaseHas('detalle_venta', ['venta_id' => $venta, 'producto_id' => $producto]);
        $this->get(route('ventas'))->assertOk()->assertSee('Falta configurar la receta de Combo con plato.');
    }

    private function version(int $tanda): int
    {
        return DB::table('cocina_tandas')->where('id', $tanda)->value('version');
    }

    public function test_busqueda_de_cliente_acotada_por_nombre_y_documento(): void
    {
        $camarero = $this->cuenta('camarero', '99889894');
        $cocinero = $this->cuenta('cocinero', '99889895');
        $clientes = [];
        for ($numero = 1; $numero <= 500; $numero++) {
            $clientes[] = ['nombre' => 'Cliente del salón '.$numero, 'numero_documento' => (string) (30000000 + $numero), 'activo' => $numero !== 1];
        }
        DB::table('clientes')->insert($clientes);
        $this->as($camarero);
        $this->getJson(route('clientes.buscar', ['q' => 'Cliente del salón']))->assertOk()->assertJsonCount(10);
        $this->getJson(route('clientes.buscar', ['q' => '30000500']))->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.nombre', 'Cliente del salón 500');
        $this->getJson(route('clientes.buscar', ['q' => '30000001']))->assertOk()->assertJsonCount(0);
        $this->as($cocinero);
        $this->getJson(route('clientes.buscar', ['q' => 'salón']))->assertForbidden();
    }

    public function test_asistencia_con_turno_y_tardanza_y_permisos_de_personal(): void
    {
        $administrador = $this->cuenta('admin', '99889904');
        $empleado = $this->cuenta('empleado', '99889905');
        $this->as($administrador);
        $this->post(route('clientes.guardar'), ['nombre' => 'Cliente de prueba', 'numero_documento' => '99900101', 'activo' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('clientes', ['buscar' => '99900101']))->assertOk()->assertSee('Cliente de prueba');
        $this->put(route('personal.horario', $empleado->id), ['dias' => [1 => ['entrada' => '09:00', 'salida' => '18:00']]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('personal.empleado', $empleado->id))->assertOk()->assertSee('09:00');
        $this->as($empleado);
        $this->get(route('personal.empleados'))->assertForbidden();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 08:44:00', 'America/Lima'));
        $this->get(route('perfil'))->assertOk()->assertSee('07/12/2026 09:00')->assertDontSee('Marcar entrada');
        $this->post(route('personal.asistencia'), ['accion' => 'entrada'])->assertSessionHasErrors('asistencia');
        $this->travelTo(CarbonImmutable::parse('2026-12-07 09:11:00', 'America/Lima'));
        $this->post(route('personal.asistencia'), ['accion' => 'entrada'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('asistencias', ['usuario_id' => $empleado->id, 'entrada' => '2026-12-07 14:11:00']);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 17:40:00', 'America/Lima'));
        $this->post(route('personal.asistencia'), ['accion' => 'salida'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('perfil'))->assertOk()->assertSee('Tardanza de 11 min')->assertSee('20 min');
        $this->travelBack();
    }

    public function test_compra_por_etapas_y_trozado_del_pollo_recibido(): void
    {
        $admin = $this->cuenta('admin', '99889906');
        $cocinero = $this->cuenta('cocinero', '99889907');
        $this->as($admin);
        $proveedor = DB::table('proveedores')->insertGetId(['razon_social' => 'Proveedor de prueba', 'ruc' => '20999999991']);
        $insumos = [];
        foreach (['Entero', 'Medio', 'Pecho', 'Pierna'] as $nombre) {
            $insumos[] = DB::table('insumos')->insertGetId(['nombre' => $nombre, 'unidad_id' => 1, 'indivisible' => 1]);
        }
        [$entero, , $pecho, $pierna] = $insumos;
        $this->post(route('caja.abrir'), ['fondo' => '100'])->assertRedirect();
        $solicitud = (string) Str::uuid();
        $datos = ['proveedor_id' => $proveedor, 'solicitud' => $solicitud, 'confirmar' => '1', 'lineas' => [
            ['insumo_id' => $entero, 'cantidad' => '2', 'factor' => '3', 'precio' => '30.00', 'presentacion' => 'Caja chica'],
        ]];
        $this->get(route('compras.nueva'))->assertOk()->assertSee('Proveedor de prueba');
        $this->post(route('compras.guardar'), $datos)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('compras.guardar'), $datos)->assertRedirect()->assertSessionHasNoErrors();
        $compra = DB::table('compras')->first();
        $detalle = DB::table('detalle_compra')->first();
        $this->assertDatabaseHas('compras', ['id' => $compra->id, 'estado' => 'pedido', 'total' => '60.00']);
        $this->assertDatabaseHas('insumos', ['id' => $entero, 'stock' => 0]);
        $this->assertDatabaseCount('movimientos_caja', 0);
        $this->get(route('compras.detalle', $compra->id))->assertOk()->assertSee('60.00')->assertSee('Recibir insumos');
        $recepcion = route('compras.mercaderia', [$compra->id, 'recepcion']);
        $version = fn () => DB::table('compras')->where('id', $compra->id)->value('version');
        $this->post($recepcion, ['solicitud' => (string) Str::uuid(), 'version' => $version(), 'cantidad' => [$detalle->id => '6.5']])->assertSessionHasErrors('compra');
        $this->post($recepcion, ['solicitud' => (string) Str::uuid(), 'version' => $version(), 'cantidad' => [$detalle->id => 4]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('compras', ['id' => $compra->id, 'estado' => 'parcial']);
        $this->assertDatabaseHas('insumos', ['id' => $entero, 'stock' => 4, 'costo_unitario' => '10.00']);
        $this->assertDatabaseCount('movimientos_caja', 0);
        $this->post(route('compras.pago', $compra->id), [
            'solicitud' => (string) Str::uuid(), 'version' => $version(), 'tipo' => 'pago', 'metodo' => 'efectivo', 'monto' => '40',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('movimientos_caja', ['tipo' => 'egreso', 'compra_id' => $compra->id, 'monto' => '40.00']);
        $this->post(route('compras.documento', $compra->id), [
            'version' => $version(), 'tipo' => 'factura', 'serie' => 'F001', 'numero' => '1',
            'fecha' => now('America/Lima')->toDateString(), 'base' => '35.00', 'impuesto' => '5.00', 'total' => '40.00',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('comprobantes_compra', ['compra_id' => $compra->id, 'ruc_proveedor' => '20999999991', 'total' => '40.00']);

        $this->post(route('preparacion.cortes'), ['cortes' => $insumos])->assertRedirect()->assertSessionHasNoErrors();
        $plantilla = DB::table('preparacion_plantillas')->where('nombre', 'Pollo · trozado completo')->first();
        $this->as($cocinero);
        $this->get(route('preparacion.lote', $plantilla->id))->assertOk()->assertSee('Pecho');
        $lote = ['solicitud' => (string) Str::uuid(), 'version' => $plantilla->version, 'cantidad' => 2, 'resultados' => [$pecho => 4, $pierna => 3]];
        $this->post(route('preparacion.ejecutar', $plantilla->id), $lote)->assertSessionHasErrors('preparacion');
        $this->post(route('preparacion.ejecutar', $plantilla->id), $lote + ['notas' => 'Se perdió un cuarto durante el corte'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('insumos', ['id' => $entero, 'stock' => 2]);
        $this->assertDatabaseHas('insumos', ['id' => $pecho, 'stock' => 4]);
        $this->assertDatabaseHas('insumos', ['id' => $pierna, 'stock' => 3]);
        $this->assertDatabaseHas('preparaciones_inventario', ['costo_total' => '20.0000']);
    }

    public function test_pagos_contrato_constancia_privada_y_reversion(): void
    {
        $admin = $this->cuenta('admin', '99889911');
        $empleado = $this->cuenta('empleado', '99889912');
        $otro = $this->cuenta('cocinero', '99889913');
        $this->as($admin);
        $this->post(route('caja.abrir'), ['fondo' => '300.00'])->assertRedirect();
        $contrato = ['codigo' => 'PRUEBA-001', 'cargo' => 'Camarero', 'tipo' => 'indefinido', 'inicio' => '2026-12-01', 'sueldo' => '1200.00'];
        $this->post(route('laboral.contrato', $empleado->id), $contrato)->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('contratos_empleado')->value('id');
        $this->post(route('laboral.periodo', $empleado->id), ['contrato_id' => $id, 'mes' => '2026-12', 'importe' => '1200'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $periodo = DB::table('periodos_laborales')->value('id');
        $this->get(route('laboral.ficha', $empleado->id))->assertOk()->assertSee('PRUEBA-001');
        $datos = ['periodo_id' => $periodo, 'tipo' => 'adelanto', 'metodo' => 'efectivo', 'monto' => '250.00', 'idempotencia' => (string) Str::uuid()];
        $this->post(route('laboral.pagar', $empleado->id), $datos)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('laboral.pagar', $empleado->id), $datos)->assertRedirect()->assertSessionHasNoErrors();
        $pago = DB::table('pagos_empleado')->value('id');
        $this->assertDatabaseCount('pagos_empleado', 1);
        $this->assertDatabaseHas('movimientos_caja', ['pago_empleado_id' => $pago, 'tipo' => 'egreso', 'monto' => '250.00']);
        $this->as($otro);
        $this->get(route('laboral.constancia', $pago))->assertNotFound();
        $this->as($empleado);
        $this->get(route('laboral.constancia', $pago))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->as($admin);
        $this->post(route('laboral.anular', [$empleado->id, $pago]), ['motivo' => 'Pago de prueba revertido'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pagos_empleado', ['id' => $pago, 'estado' => 'anulado']);
        $this->assertDatabaseHas('movimientos_caja', ['pago_empleado_id' => $pago, 'tipo' => 'ingreso', 'monto' => '250.00']);
        $this->assertDatabaseCount('constancias_pago', 2);
    }

    public function test_factusmart_demostracion_emite_con_idempotencia_y_factura_exige_ruc(): void
    {
        $admin = $this->cuenta('admin', '99889921');
        $this->as($admin);
        $this->post(route('caja.abrir'), ['fondo' => '20'])->assertRedirect();
        $insumo = DB::table('insumos')->insertGetId(['nombre' => 'Insumo de prueba', 'unidad_id' => 1, 'stock' => 10]);
        $producto = DB::table('productos')->insertGetId(['nombre' => 'Pollo de prueba', 'categoria_id' => 1, 'precio' => '20']);
        DB::table('receta_producto')->insert(['producto_id' => $producto, 'insumo_id' => $insumo, 'cantidad' => 1]);
        $base = 'https://s2.factusmart.pe/api/v1/issuer';
        config(['services.factusmart.key' => 'fs_test_solo_fixture', 'services.factusmart.ruc' => '20999999991', 'services.factusmart.url' => $base]);
        $documento = ['external_id' => 'demo_001', 'serie_numero' => 'FA01-1', 'estado' => '05', 'entorno' => 'prueba', 'tiene_validez_fiscal' => false];
        Http::preventStrayRequests();
        Http::fake([
            $base.'/ping' => Http::response(['tipo_llave' => 'prueba']),
            $base.'/rucs' => Http::response(['rucs' => [['ruc' => '20999999991', 'entorno' => 'demo', 'activo' => true]]]),
            $base.'/calcular' => Http::response(['items' => [['precio_unitario' => 20]], 'totales' => ['total_venta' => 20]]),
            $base.'/documents' => Http::response($documento),
            $base.'/documents/demo_001/pdf' => Http::response('%PDF-test', 200, ['Content-Type' => 'application/pdf']),
            $base.'/anulaciones/otro_ticket/status' => Http::response(['ticket' => 'otro_ticket', 'documentos' => [['external_id' => 'otro']]]),
            $base.'/anulaciones/ticket_001/status' => Http::response(['ticket' => 'ticket_001', 'documentos' => [['external_id' => 'demo_001']]]),
        ]);
        $this->put(route('facturacion.configurar'), ['habilitado' => '1', 'serie_boleta' => 'BA01', 'serie_factura' => 'FA01', 'porcentaje_igv' => '18'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $entrada = [
            'cliente_id' => 1, 'solicitud' => (string) Str::uuid(), 'tipo' => 'local', 'metodo' => 'efectivo', 'recibido' => '20',
            'lineas' => [['opcion' => $producto.':', 'cantidad' => 1]], 'fiscal_tipo' => '01',
        ];
        $this->post(route('ventas.guardar'), $entrada)->assertSessionHasErrors('comprobante');
        $this->assertDatabaseCount('ventas', 0);
        $this->post(route('ventas.guardar'), $entrada + [
            'fiscal_numero' => '20999999992', 'fiscal_nombre' => 'Comprador ficticio', 'fiscal_direccion' => 'Dirección ficticia',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('documentos_fiscales')->value('id');
        $this->assertDatabaseHas('documentos_fiscales', ['id' => $id, 'estado' => 'pendiente', 'tipo' => '01']);
        $this->get(route('facturacion.detalle', $id))->assertOk()->assertSee('Enviar a FactuSmart');
        $this->post(route('facturacion.sincronizar', $id))->assertRedirect(route('facturacion.detalle', $id));
        $this->assertDatabaseHas('documentos_fiscales', ['id' => $id, 'estado' => '05', 'serie_numero' => 'FA01-1']);
        Http::assertSent(fn ($r) => $r->url() === $base.'/documents' && $r->hasHeader('Idempotency-Key', 'brosters-'.$id));
        $this->get(route('facturacion.archivo', [$id, 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        DB::table('bajas_fiscales')->insert([
            'id' => (string) Str::uuid(), 'documento_id' => $id, 'motivo' => 'Reconciliación en pruebas',
            'estado' => 'incierta', 'intentado' => 1, 'creado_por' => $admin->id, 'creado_en' => now(), 'actualizado_en' => now(),
        ]);
        $rutaTicket = route('facturacion.baja.ticket', $id);
        $this->post($rutaTicket, ['ticket' => 'otro_ticket'])->assertSessionHasErrors('comprobante');
        $this->assertDatabaseHas('bajas_fiscales', ['documento_id' => $id, 'ticket' => null, 'estado' => 'incierta']);
        $this->post($rutaTicket, ['ticket' => 'ticket_001'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bajas_fiscales', ['documento_id' => $id, 'ticket' => 'ticket_001', 'estado' => 'enviada']);
        $this->assertDatabaseHas('eventos_fiscales', ['documento_id' => $id, 'accion' => 'ticket_recuperado']);
        Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), '/anulaciones'));
    }

    public function test_reporte_personalizado_tres_meses_sin_distinguir_mayusculas_y_recarga_del_prompt(): void
    {
        $admin = $this->cuenta('admin', '99889922');
        $otro = $this->cuenta('empleado', '99889923');
        $this->as($admin);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 13:00:00', 'America/Lima'));
        $insumo = DB::table('insumos')->insertGetId(['nombre' => 'Pollo entero insumo', 'unidad_id' => 1, 'stock' => 10, 'costo_unitario' => '14.50']);
        $producto = DB::table('productos')->insertGetId(['nombre' => 'Pollo entero', 'categoria_id' => 1, 'precio' => '48']);
        DB::table('receta_producto')->insert(['producto_id' => $producto, 'insumo_id' => $insumo, 'cantidad' => 1]);
        foreach (['2026-10-15 11:00:00', '2026-08-31 11:00:00'] as $fecha) {
            $venta = DB::table('ventas')->insertGetId(['usuario_id' => $admin->id, 'fecha' => $fecha, 'subtotal' => '48.00', 'total' => '48.00']);
            DB::table('detalle_venta')->insert(['venta_id' => $venta, 'producto_id' => $producto, 'cantidad' => 1, 'precio_unitario' => 48]);
        }
        config(['services.groq.key' => 'gsk_solo_fixture']);
        $plan = ['area' => 'productos', 'producto' => 'pollo entero', 'agrupar' => ['producto', 'vendedor'], 'indicadores' => ['unidades', 'costo_estimado']];
        Http::preventStrayRequests();
        Http::fake(['https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => json_encode($plan)]]]])
            ->push(['choices' => [['message' => ['content' => json_encode(['resumen' => 'Hubo una unidad vendida.'])]]]])]);
        $pregunta = 'Muestra pollo entero vendido y el costo de insumos';
        $this->post(route('reportes.generar'), ['solicitud' => (string) Str::uuid(), 'modo' => 'texto', 'pregunta' => $pregunta])
            ->assertRedirect()->assertSessionHasNoErrors();
        $registro = DB::table('reportes_generados')->first();
        $this->assertSame('completo', $registro->estado, $registro->mensaje ?? '');
        $reporte = json_decode($registro->resultado, true);
        $this->assertSame('2026-09-01 a 2026-12-01', $reporte['periodo']);
        $this->assertEquals(1, $reporte['filas'][0]['unidades']);
        $this->assertEquals(14.5, $reporte['filas'][0]['costo_estimado']);
        $this->get(route('reportes.detalle', $registro->id))->assertOk()->assertSee($pregunta)->assertSee('Hubo una unidad vendida.');
        $this->get(route('reportes.pdf', $registro->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->as($otro);
        $this->get(route('reportes.detalle', $registro->id))->assertNotFound();
        $this->travelBack();
    }

    private function cuenta(string $rol, string $dni): Usuario
    {
        $id = DB::table('usuarios')->insertGetId([
            'rol_id' => DB::table('roles')->where('nombre', $rol)->value('id'),
            'numero_documento' => $dni, 'nombre' => ucfirst($rol).' de pruebas', 'password' => 'fixture-sin-inicio-de-sesion',
        ]);

        return Usuario::findOrFail($id);
    }

    private function as(Usuario $usuario): void
    {
        $this->actingAs($usuario)->withSession(['version_acceso' => 1]);
    }
}
