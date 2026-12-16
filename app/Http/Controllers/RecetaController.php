<?php

namespace App\Http\Controllers;

use App\Domain\Catalogo\ConfiguracionReceta;
use App\Domain\Catalogo\CosteoRecetas;
use App\Http\Responses\DescargaCsv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RecetaController extends Controller
{
    public function index(Request $request, CosteoRecetas $costeo)
    {
        abort_unless($request->user()->puedeConsultarProductos(), 403);
        $datos = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'filtro' => ['nullable', Rule::in(['todos', 'con', 'sin', 'bajo'])],
            'formato' => ['nullable', Rule::in(['csv'])],
            'crear' => ['nullable', 'boolean'],
        ]);
        $operador = $request->user()->esOperador();
        $buscar = trim($datos['buscar'] ?? '');
        $filtro = $datos['filtro'] ?? 'todos';
        $catalogo = $operador ? $costeo->filas() : DB::table('productos as p')->join('categorias as c', 'c.id', '=', 'p.categoria_id')
            ->orderBy('p.nombre')->get(['p.id', 'p.nombre', 'p.emoji', 'p.disponible', 'p.descripcion', 'p.tipo_producto', 'c.nombre as categoria']);
        $recetas = $catalogo->filter(function ($producto) use ($buscar, $filtro, $operador) {
            if ($buscar !== '' && !str_contains(mb_strtolower($producto->nombre.' '.$producto->categoria), mb_strtolower($buscar))) {
                return false;
            }

            return !$operador || match ($filtro) {
                'con' => $producto->tieneReceta, 'sin' => !$producto->tieneReceta,
                'bajo' => $producto->margen !== null && $producto->margen < 30,
                default => true,
            };
        });
        if (isset($datos['formato'])) {
            abort_unless($operador, 403);
            $filas = $recetas->flatMap(fn ($p) => $p->tieneReceta
                ? $p->opciones->map(fn ($o) => [$p->nombre, $o['nombre'], $o['cantidad'], number_format($o['costo'], 2, '.', ''), $p->precio, $o['porciones'], $o['limitante']])
                : [[$p->nombre, '', 0, '', $p->precio, '', '']]);

            return DescargaCsv::crear('recetas.csv', ['Producto', 'Opción', 'Insumos', 'Costo', 'Precio', 'Porciones', 'Limitante'], $filas);
        }

        return view('catalogo.recetas', compact('operador', 'buscar', 'filtro', 'catalogo', 'recetas'));
    }

    public function elegir(Request $request)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate(['producto' => ['required', 'integer', 'exists:productos,id']]);

        return redirect()->route('productos.receta', $datos['producto']);
    }

    public function mostrar(Request $request, int $producto)
    {
        $actor = $request->user();
        abort_unless($actor->puedeConsultarProductos(), 403);
        $producto = DB::table('productos')->where('id', $producto)->first();
        abort_unless($producto, 404);
        $tipo = $producto->tipo_producto === 'combo' ? 'combo' : ($producto->requiere_pieza ? 'variantes' : 'simple');
        $opciones = $tipo === 'variantes'
            ? DB::table('producto_opciones')->where('producto_id', $producto->id)->where('activo', 1)
                ->orderBy('codigo')->get(['codigo', 'nombre'])->map(fn ($fila) => (array) $fila)->all()
            : [];
        $lineas = $tipo === 'combo' ? [] : DB::table($tipo === 'variantes' ? 'receta_pieza' : 'receta_producto')
            ->where('producto_id', $producto->id)->orderBy('insumo_id')->get()->map(fn ($fila) => (array) $fila)->all();
        $componentes = DB::table('combo_producto')->where('producto_id', $producto->id)->orderBy('componente_id')
            ->get(['componente_id', 'cantidad'])->map(fn ($fila) => (array) $fila)->all();
        $insumos = DB::table('insumos as i')->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')
            ->orderBy('i.nombre')->get(['i.id', 'i.nombre', 'i.activo', 'i.indivisible', 'u.abreviatura'])->keyBy('id');
        $productos = DB::table('productos')->where('id', '<>', $producto->id)->orderBy('nombre')
            ->get(['id', 'nombre', 'tipo_producto', 'disponible'])->keyBy('id');

        return view('catalogo.receta', compact('producto', 'tipo', 'opciones', 'lineas', 'componentes', 'insumos', 'productos'));
    }

    public function guardar(Request $request, ConfiguracionReceta $servicio, int $producto)
    {
        abort_unless($request->user()->esOperador(), 403);
        $tipo = $request->validate(['tipo' => ['required', Rule::in(['simple', 'variantes', 'combo'])]])['tipo'];
        $opciones = ['' => ''];
        $lineas = $componentes = [];

        if ($tipo === 'combo') {
            $filas = $this->validarFilas($request, 'componentes', 30, [
                'componente_id' => ['required', 'integer', 'min:1', 'distinct'],
                'cantidad' => ['required', 'integer', 'between:1,1000'],
            ]);
            $componentes = array_column($filas, 'cantidad', 'componente_id');
        } else {
            if ($tipo === 'variantes') {
                $variantes = $this->validarFilas($request, 'opciones', 12, [
                    'codigo' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,64}\z/', 'distinct'],
                    'nombre' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
                ]);
                $opciones = array_column($variantes, 'nombre', 'codigo');
            }
            $lineas = $this->validarFilas($request, 'lineas', 150, [
                'pieza' => $tipo === 'variantes' ? ['required', Rule::in(array_keys($opciones))] : ['nullable'],
                'insumo_id' => ['required', 'integer', 'min:1'],
                'cantidad' => ['required', 'regex:/\A[0-9]{1,7}(?:\.[0-9]{1,3})?\z/', 'numeric', 'gt:0'],
                'merma_pct' => ['nullable', 'regex:/\A[0-9]{1,3}(?:\.[0-9]{1,2})?\z/', 'numeric', 'between:0,100'],
            ]);
        }

        $servicio->guardar($producto, $tipo, $opciones, $lineas, $componentes);

        return redirect()->route('productos.receta', $producto)->with('estado', 'Receta guardada.');
    }

    public function eliminar(Request $request, ConfiguracionReceta $servicio, int $producto)
    {
        abort_unless($request->user()->esOperador(), 403);
        $servicio->eliminar($producto);

        return redirect()->route('recetas')->with('estado', 'Receta eliminada. El producto sigue en el catálogo.');
    }

    private function validarFilas(Request $request, string $campo, int $maximo, array $reglas): array
    {
        $datos = $request->validate([$campo => ['required', 'array', 'max:'.$maximo], "$campo.*" => ['array']]);
        $filas = array_filter($datos[$campo], fn ($fila) => array_filter($fila, fn ($valor) => $valor !== null && $valor !== '') !== []);
        if ($filas === []) {
            throw ValidationException::withMessages([$campo => "Completa al menos una fila de {$campo}."]);
        }
        $validacion = ["$campo.*" => ['array:'.implode(',', array_keys($reglas))]];
        foreach ($reglas as $nombre => $regla) {
            $validacion["$campo.*.$nombre"] = $regla;
        }

        return Validator::make([$campo => $filas], $validacion, [], [
            "$campo.*.codigo" => 'código de opción', "$campo.*.nombre" => 'nombre de opción',
            "$campo.*.cantidad" => 'cantidad', "$campo.*.pieza" => 'código de opción del insumo',
            "$campo.*.insumo_id" => 'insumo', "$campo.*.merma_pct" => 'merma', "$campo.*.componente_id" => 'componente',
        ])->validate()[$campo];
    }
}
