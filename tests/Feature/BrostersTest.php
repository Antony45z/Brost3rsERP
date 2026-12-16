<?php

namespace Tests\Feature;

use App\Domain\Acceso\Contrasena;
use App\Models\Usuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class BrostersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
        });
        Schema::create('usuarios', function (Blueprint $table) {
            $table->id();
            $table->integer('rol_id');
            $table->string('nombre');
            $table->string('numero_documento')->unique();
            $table->string('password');
            $table->boolean('activo');
            $table->integer('version_acceso');
        });
        Schema::create('accesos_usuario', function (Blueprint $table) {
            $table->id();
            $table->integer('usuario_id')->nullable();
            $table->string('dni');
            $table->string('evento');
            $table->dateTime('fecha');
        });
        Schema::create('desbloqueos_acceso', function (Blueprint $table) {
            $table->id();
            $table->string('dni');
            $table->integer('ultimo_acceso_id');
        });
        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social')->unique();
            $table->boolean('activo')->default(true);
        });
        Schema::create('insumos', function (Blueprint $table) {
            $table->string('emoji')->nullable();
            $table->unsignedBigInteger('proveedor_id')->nullable();
            $table->id();
            $table->string('nombre')->unique();
            $table->unsignedInteger('unidad_id')->default(1);
            $table->unsignedInteger('categoria_insumo_id')->nullable();
            $table->boolean('activo')->default(true);
            $table->boolean('indivisible')->default(false);
            $table->decimal('stock', 12, 3)->default(0);
            $table->decimal('reservado', 12, 3)->default(0);
            $table->decimal('stock_minimo', 12, 3)->default(0);
            $table->decimal('costo_unitario', 10, 2)->default(0);
        });
        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->id();
            $table->integer('insumo_id');
            $table->string('tipo');
            $table->decimal('cantidad', 12, 3);
            $table->decimal('stock_resultante', 12, 3);
            $table->string('motivo');
            $table->integer('usuario_id');
            $table->dateTime('fecha');
        });
        Schema::create('categorias', function (Blueprint $table) {
            $table->string('subtitle')->nullable();
            $table->id();
            $table->string('nombre')->unique();
            $table->integer('orden')->default(0);
        });
        Schema::create('unidades_medida', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('abreviatura');
        });
        Schema::create('categorias_insumo', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
        });
        Schema::create('productos', function (Blueprint $table) {
            $table->string('emoji')->nullable();
            $table->id();
            $table->integer('categoria_id')->default(1);
            $table->string('nombre');
            $table->string('descripcion')->nullable();
            $table->decimal('precio', 10, 2)->default(0);
            $table->string('imagen_url')->nullable();
            $table->boolean('disponible')->default(true);
            $table->string('tipo_producto')->default('simple');
            $table->boolean('requiere_pieza')->default(false);
        });
        Schema::create('imagenes_producto', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->binary('datos');
            $table->string('tipo');
        });
        Schema::create('productos_fiscales', function (Blueprint $table) {
            $table->integer('producto_id')->primary();
        });
        foreach (['receta_producto', 'receta_pieza'] as $receta) {
            Schema::create($receta, function (Blueprint $table) use ($receta) {
                $table->integer('producto_id');
                $table->integer('insumo_id');
                $table->decimal('cantidad', 10, 3);
                $table->decimal('merma_pct', 5, 2);
                if ($receta === 'receta_pieza') {
                    $table->string('pieza');
                }
            });
        }
        Schema::create('producto_opciones', function (Blueprint $table) {
            $table->integer('producto_id');
            $table->string('codigo');
            $table->string('nombre');
            $table->boolean('activo')->default(true);
            $table->primary(['producto_id', 'codigo']);
        });
        Schema::create('combo_producto', function (Blueprint $table) {
            $table->integer('producto_id');
            $table->integer('componente_id');
            $table->integer('cantidad');
        });
        Schema::create('combo_opcion_consumos', function (Blueprint $table) {
            $table->integer('producto_id');
            $table->string('opcion');
            $table->integer('insumo_id');
            $table->decimal('consumo', 14, 6);
        });
        Schema::create('combo_opcion_elecciones', function (Blueprint $table) {
            $table->integer('producto_id');
            $table->string('opcion');
            $table->integer('componente_id');
            $table->string('componente_opcion');
            $table->integer('cantidad');
            $table->string('nombre');
        });
        DB::table('roles')->insert([
            ['id' => 1, 'nombre' => 'admin'], ['id' => 2, 'nombre' => 'camarero'], ['id' => 3, 'nombre' => 'cocinero'],
        ]);
        DB::table('usuarios')->insert([
            'id' => 1, 'rol_id' => 1, 'nombre' => 'Cuenta de prueba', 'numero_documento' => '99990001',
            'password' => Contrasena::crear('clave de prueba'), 'activo' => true, 'version_acceso' => 1,
        ]);
        DB::table('unidades_medida')->insert(['id' => 1, 'nombre' => 'Unidad', 'abreviatura' => 'und']);
        DB::table('categorias')->insert(['id' => 1, 'nombre' => 'Pollos']);
        DB::table('insumos')->insert(['id' => 1, 'nombre' => 'Cuarto de pollo', 'indivisible' => true, 'stock' => 5, 'reservado' => 2]);
    }

    public function test_portada_incluye_salto_al_contenido_y_css_con_integridad(): void
    {
        $hash = 'sha384-'.base64_encode(hash_file('sha384', public_path('css/InicioPage.css'), true));
        $this->get('/')->assertOk()->assertSee('Saltar al contenido')->assertSee('integrity="'.$hash.'"', false)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
    }

    public function test_portada_y_qr_abren_la_misma_carta_de_productos_activos(): void
    {
        $menu = route('menu');
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.$menu.'">Ver carta</a>', false);

        DB::table('productos')->insert([
            ['categoria_id' => 1, 'nombre' => 'Plato para la carta', 'precio' => 19.5, 'disponible' => true],
            ['categoria_id' => 1, 'nombre' => 'Plato pausado de prueba', 'precio' => 20, 'disponible' => false],
        ]);
        $this->get($menu)->assertOk()
            ->assertSeeText('Plato para la carta')
            ->assertSeeText('S/ 19.50')
            ->assertDontSeeText('Plato pausado de prueba');

        $this->actingAs(Usuario::findOrFail(1))->withSession(['version_acceso' => 1]);
        $this->get(route('productos'))->assertOk()->assertSee('data-menu="'.$menu.'"', false);
    }

    public function test_formulario_sin_token_se_rechaza(): void
    {
        $this->app->instance('env', 'local');
        $this->get('/login')->assertOk()->assertSee('name="_token"', false);
        $this->post('/login', ['dni' => '99990001', 'password' => 'clave de prueba'])->assertStatus(419);
        $this->assertDatabaseCount('accesos_usuario', 0);
    }

    public function test_recaptcha_valida_el_token_y_el_dominio(): void
    {
        config([
            'app.url' => 'https://principal.example', 'services.recaptcha.enabled' => true,
            'services.recaptcha.site_key' => 'fixture-site', 'services.recaptcha.secret' => 'fixture-secret',
            'services.recaptcha.hostnames' => 'localhost',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://www.google.com/recaptcha/api/siteverify' => Http::sequence()
            ->push(['success' => true, 'hostname' => 'principal.example'])
            ->push(['success' => true, 'hostname' => 'localhost'])]);
        $this->get('http://localhost/login')->assertOk()->assertSee('data-verificacion', false);
        $datos = ['dni' => '99990001', 'password' => 'clave de prueba'];
        $this->post('http://localhost/login', $datos)->assertSessionHasErrors('captcha');
        $this->post('http://localhost/login', $datos + ['captcha' => 'otro-dominio'])->assertSessionHasErrors('captcha');
        $this->assertDatabaseCount('accesos_usuario', 0);
        $this->post('http://localhost/login', $datos + ['captcha' => 'dominio-valido'])->assertRedirect('http://localhost/dashboard');
        $this->assertAuthenticated();
    }

    public function test_acceso_auditado_y_revocacion_por_version(): void
    {
        $this->post('/login', ['dni' => '99990001', 'password' => 'clave de prueba'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs(Usuario::findOrFail(1));
        $this->assertDatabaseHas('accesos_usuario', ['evento' => 'ingreso', 'usuario_id' => 1]);
        DB::table('usuarios')->where('id', 1)->update(['version_acceso' => 2]);
        // El proceso de PHPUnit reutiliza el guard entre peticiones.
        $this->app['auth']->forgetGuards();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_bloqueo_no_prolonga_la_ventana_y_vence(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['dni' => '99990001', 'password' => 'incorrecta'])->assertSessionHasErrors('dni');
        }
        $this->post('/login', ['dni' => '99990001', 'password' => 'clave de prueba'])->assertSessionHasErrors('dni');
        $this->assertDatabaseCount('accesos_usuario', 5);
        $this->travel(16)->minutes();
        $this->post('/login', ['dni' => '99990001', 'password' => 'clave de prueba'])->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }

    public function test_stock_guarda_la_bitacora_y_rechaza_fracciones_y_reservas(): void
    {
        $this->actingAs(Usuario::findOrFail(1))->withSession(['version_acceso' => 1]);
        foreach (['0.5', '4'] as $cantidad) {
            $this->post('/dashboard/inventario/1/movimientos', ['cantidad' => $cantidad, 'tipo' => 'salida', 'motivo' => 'Prueba'])
                ->assertSessionHasErrors('cantidad');
        }
        $this->assertDatabaseCount('movimientos_inventario', 0);
        $this->assertDatabaseHas('insumos', ['id' => 1, 'stock' => 5]);
        $this->post('/dashboard/inventario/1/movimientos', ['cantidad' => '3', 'tipo' => 'salida', 'motivo' => 'Prueba'])
            ->assertRedirect('/dashboard/inventario');
        $this->assertDatabaseHas('insumos', ['id' => 1, 'stock' => 2, 'reservado' => 2]);
        $this->assertDatabaseHas('movimientos_inventario', ['insumo_id' => 1, 'stock_resultante' => 2, 'usuario_id' => 1]);
    }

    public function test_camarero_no_puede_mover_inventario(): void
    {
        DB::table('usuarios')->where('id', 1)->update(['rol_id' => 2]);
        $this->actingAs(Usuario::findOrFail(1))->withSession(['version_acceso' => 1]);
        $this->post('/dashboard/inventario/1/movimientos', ['cantidad' => '1', 'tipo' => 'salida', 'motivo' => 'Prueba'])->assertForbidden();
        $this->assertDatabaseCount('movimientos_inventario', 0);
    }

    public function test_formularios_guardan_producto_con_foto_e_insumo_con_kardex(): void
    {
        $this->actingAs(Usuario::findOrFail(1))->withSession(['version_acceso' => 1]);
        $this->get('/dashboard/inventario/nuevo')->assertOk()->assertSee('Stock inicial');
        $this->get('/dashboard/productos/nuevo')->assertOk()->assertSee('Pollos');
        $insumo = ['emoji' => '🍗', 'proveedor' => 'Distribuidora Sur', 'nombre' => 'Cuarto pierna', 'unidad_id' => 1, 'stock_minimo' => '1', 'costo_unitario' => '4.50', 'indivisible' => '1'];
        $this->post('/dashboard/inventario', $insumo + ['stock_inicial' => '0.5'])->assertSessionHasErrors('cantidad');
        $this->assertDatabaseMissing('insumos', ['nombre' => 'Cuarto pierna']);
        $this->post('/dashboard/inventario', $insumo + ['stock_inicial' => '3'])->assertRedirect('/dashboard/inventario');
        $this->assertDatabaseHas('insumos', ['nombre' => 'Cuarto pierna', 'stock' => 3, 'emoji' => '🍗', 'proveedor_id' => DB::table('proveedores')->where('razon_social', 'Distribuidora Sur')->value('id')]);
        $this->assertDatabaseCount('proveedores', 1);
        $this->assertDatabaseHas('movimientos_inventario', ['motivo' => 'Stock inicial del insumo', 'stock_resultante' => 3]);

        $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+xYp4AAAAASUVORK5CYII=');
        $producto = ['nombre' => 'Un cuarto', 'categoria_id' => 1, 'precio' => '18.50', 'disponible' => '1'];
        $this->post('/dashboard/productos', $producto + ['imagen' => UploadedFile::fake()->createWithContent('cuarto.png', $pixel)])
            ->assertRedirect('/dashboard/productos');
        $imagen = DB::table('productos')->where('id', 1)->value('imagen_url');
        $this->get($imagen)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/menu')->assertOk()->assertSee('Un cuarto')->assertSee($imagen, false);
        $this->put('/dashboard/productos/1', $producto + ['quitar_imagen' => '1'])->assertRedirect();
        $this->get($imagen)->assertNotFound();
        $this->assertDatabaseCount('imagenes_producto', 0);
    }

    public function test_variantes_y_combos_guardan_consumos_y_conservan_datos_si_la_receta_es_invalida(): void
    {
        $this->actingAs(Usuario::findOrFail(1))->withSession(['version_acceso' => 1]);
        DB::table('productos')->insert([['id' => 1, 'nombre' => 'Cuarto'], ['id' => 2, 'nombre' => 'Dúo']]);
        DB::table('insumos')->insert(['id' => 2, 'nombre' => 'Cuarto pierna', 'indivisible' => true]);
        $ruta = '/dashboard/productos/1/receta';
        $hash = 'sha384-'.base64_encode(hash_file('sha384', public_path('js/receta.js'), true));
        $this->get($ruta)->assertOk()->assertSee('integrity="'.$hash.'"', false)->assertSee('name="_token"', false);
        $variantes = [
            'tipo' => 'variantes',
            'opciones' => [['codigo' => 'pecho', 'nombre' => 'Pecho'], ['codigo' => 'pierna', 'nombre' => 'Pierna']],
            'lineas' => [
                ['pieza' => 'pecho', 'insumo_id' => '1', 'cantidad' => '1'],
                ['pieza' => 'pierna', 'insumo_id' => '2', 'cantidad' => '1'],
            ],
        ];
        $this->put($ruta, $variantes)->assertRedirect($ruta);
        $this->put('/dashboard/productos/2/receta', ['tipo' => 'combo', 'componentes' => [['componente_id' => '1', 'cantidad' => '2']]])
            ->assertRedirect('/dashboard/productos/2/receta');
        $firma = 'c_'.substr(hash('sha256', '1:pecho:1;1:pierna:1;'), 0, 32);
        $this->assertDatabaseHas('combo_opcion_consumos', ['producto_id' => 2, 'opcion' => $firma, 'insumo_id' => 2, 'consumo' => 1]);
        $this->assertDatabaseHas('combo_opcion_consumos', ['producto_id' => 2, 'opcion' => 'pecho', 'insumo_id' => 1, 'consumo' => 2]);
        $variantes['lineas'][0]['merma_pct'] = '0.01';
        $this->put($ruta, $variantes)->assertSessionHasErrors('receta');
        $this->assertDatabaseHas('receta_pieza', ['producto_id' => 1, 'pieza' => 'pecho', 'merma_pct' => 0]);
        $this->assertDatabaseHas('producto_opciones', ['producto_id' => 2, 'codigo' => $firma]);

        DB::table('usuarios')->where('id', 1)->update(['rol_id' => 3]);
        $this->actingAs(Usuario::findOrFail(1));
        $this->get($ruta)->assertOk()->assertSee('Pecho')->assertDontSee('Guardar receta');
        $this->put($ruta, $variantes)->assertForbidden();
        $this->get('/dashboard/productos/1/editar')->assertForbidden();
    }

    public function test_foto_grande_se_reduce_sin_deformarse(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('Habilita GD para probar la reducción de fotos.');
        }
        $this->actingAs(Usuario::findOrFail(1))->withSession(['version_acceso' => 1]);
        $foto = UploadedFile::fake()->image('producto.jpg', 2000, 1000);
        $datos = ['nombre' => 'Pollo al horno', 'categoria_id' => 1, 'precio' => '45', 'imagen' => $foto];
        $this->post('/dashboard/productos', $datos)->assertRedirect('/dashboard/productos');
        $foto = DB::table('imagenes_producto')->first();
        $this->assertSame([1600, 800], array_slice(getimagesizefromstring($foto->datos), 0, 2));
    }
}
