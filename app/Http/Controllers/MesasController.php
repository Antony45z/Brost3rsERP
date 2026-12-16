<?php

namespace App\Http\Controllers;

use App\Domain\Caja\Caja;
use App\Domain\Clientes\Fidelizacion;
use App\Domain\Decimal;
use App\Domain\Fiscal\Comprobantes;
use App\Domain\Mesas\Cocina;
use App\Domain\Mesas\PedidoMesa;
use App\Domain\Ventas\CatalogoVenta;
use App\Http\Requests\Carrito;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MesasController extends Controller
{
    public function index(Request $request, Cocina $cocina, CatalogoVenta $catalogo, Caja $caja)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $filtro = $request->validate(['mostrar' => ['nullable', Rule::in(['todas', 'libres', 'ocupadas'])]])['mostrar'] ?? 'todas';
        $mesas = DB::table('mesas as m')->leftJoin('pedidos_mesa as p', 'p.mesa_abierta_id', '=', 'm.id')
            ->leftJoin('clientes as c', 'c.id', '=', 'p.cliente_id')
            ->select('m.*', 'p.id as pedido_id', 'p.personas', 'p.creado_en as pedido_creado_en', 'c.nombre as cliente')
            ->selectSub(DB::table('pedido_mesa_lineas as l')->whereColumn('l.pedido_id', 'p.id')
                ->selectRaw('COALESCE(SUM(l.cantidad * l.precio), 0)'), 'subtotal')
            ->orderBy('m.nombre')->get();
        $historial = DB::table('pedidos_mesa as p')->join('clientes as c', 'c.id', '=', 'p.cliente_id')
            ->leftJoin('ventas as v', 'v.id', '=', 'p.venta_id')
            ->leftJoin('usuarios as u', 'u.id', '=', 'p.cerrado_por')
            ->where('p.estado', '<>', 'abierto')->orderByDesc('p.cerrado_en')
            ->paginate(20, ['p.*', 'c.nombre as cliente', 'v.total', 'v.estado as estado_venta', 'v.usuario_id as vendedor_id', 'u.nombre as responsable'])->withQueryString();

        $visibles = match ($filtro) {
            'libres' => $mesas->where('activo', 1)->whereNull('pedido_id'),
            'ocupadas' => $mesas->whereNotNull('pedido_id'),
            default => $mesas,
        };

        $pedidos = $visibles->pluck('pedido_id')->filter()->all();
        $lineasPorPedido = array_fill_keys($pedidos, []);
        if ($pedidos !== []) {
            foreach (DB::table('pedido_mesa_lineas')->whereIn('pedido_id', $pedidos)
                ->get(['pedido_id', 'producto_id', 'pieza', 'cantidad']) as $linea) {
                $lineasPorPedido[$linea->pedido_id][$catalogo->clave($linea->producto_id, $linea->pieza)] = [
                    'cantidad' => (int) $linea->cantidad,
                ];
            }
        }
        $entregas = $cocina->entregas($lineasPorPedido, $catalogo);
        $cajaAbierta = $pedidos !== [] && $caja->abierta() !== null;
        $hayMesaLibre = $mesas->contains(fn ($mesa) => $mesa->activo && !$mesa->pedido_id);

        return view('mesas.index', compact('mesas', 'historial', 'filtro', 'visibles', 'entregas', 'cajaAbierta', 'hayMesaLibre'));
    }

    public function mesa(Request $request, ?int $mesa = null)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:50', Rule::unique('mesas')->ignore($mesa)],
            'capacidad' => ['required', 'integer', 'between:1,100'],
            'activo' => ['sometimes', 'accepted'], 'version' => [$mesa ? 'required' : 'nullable', 'integer', 'min:1'],
        ]);
        DB::transaction(function () use ($request, $mesa, $datos) {
            $actor = $request->user()->id;
            $fecha = now('America/Lima');
            $valores = [
                'nombre' => $datos['nombre'], 'capacidad' => $datos['capacidad'], 'activo' => $request->boolean('activo'),
                'actualizado_por' => $actor, 'actualizado_en' => $fecha,
            ];
            if (!$mesa) {
                DB::table('mesas')->insert($valores + ['creado_por' => $actor, 'creado_en' => $fecha]);
                return;
            }
            $actual = DB::table('mesas')->where('id', $mesa)->lockForUpdate()->first();
            abort_unless($actual, 404);
            if ($actual->version != $datos['version'] || (!$valores['activo'] && DB::table('pedidos_mesa')->where('mesa_abierta_id', $mesa)->exists())) {
                throw ValidationException::withMessages(['mesa' => 'La mesa cambió o tiene un pedido abierto.']);
            }
            DB::table('mesas')->where('id', $mesa)->increment('version', 1, $valores);
        }, 3);

        return back()->with('estado', 'Mesa guardada.');
    }

    public function pedido(Request $request, PedidoMesa $servicio, CatalogoVenta $catalogo, Cocina $cocina, Caja $caja, Fidelizacion $beneficios, int $mesa)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $mesa = DB::table('mesas')->where('id', $mesa)->where('activo', 1)->first();
        abort_unless($mesa, 404);
        $pedido = DB::table('pedidos_mesa')->where('mesa_abierta_id', $mesa->id)->first();
        $lineas = $pedido ? $servicio->lineas($pedido->id) : [];
        $catalogoPos = $catalogo->paraVentaDirecta();
        $productos = $catalogoPos->whereNull('motivo')->keyBy(fn ($p) => $catalogo->clave($p->id, $p->pieza));
        $recetasPos = $productos->map(fn ($producto) => $producto->receta);
        $reservas = array_map(fn ($linea) => $linea['reservas'], $lineas);
        foreach ($lineas as $clave => $linea) {
            $productos->put($clave, (object) array_replace($linea, ['id' => $linea['producto_id']]));
        }
        $clienteId = filter_var($request->old('cliente_id', $pedido->cliente_id ?? 1), FILTER_VALIDATE_INT);
        $clienteSeleccionado = $clienteId > 1 ? DB::table('clientes')->where('activo', 1)->where('id', $clienteId)
            ->first(['id', 'nombre', 'numero_documento']) : null;
        $otrasMesas = DB::table('mesas')->where('activo', 1)->whereNotIn('id', DB::table('pedidos_mesa')->where('estado', 'abierto')->select('mesa_id'))
            ->orderBy('nombre')->get(['id', 'nombre']);
        $beneficio = $this->beneficioPedido($pedido, $catalogo);
        $importes = $pedido ? $this->importesPedido($beneficios, $pedido, $lineas, $beneficio) : null;
        $importe = $importes === null ? null : Decimal::sql($importes['total'], 2);
        $entrega = $pedido ? $cocina->entrega($pedido->id, $lineas, $catalogo) : null;
        $formulario = array_values(array_map(fn ($linea) => ['opcion' => $catalogo->clave($linea['producto_id'], $linea['pieza']), 'cantidad' => $linea['cantidad']], $lineas));
        $solicitud = (string) Str::uuid();
        $abierta = $entrega && $entrega['completa'] && $caja->abierta() !== null;

        return view('mesas.pedido', compact('mesa', 'pedido', 'productos', 'catalogoPos', 'recetasPos', 'reservas', 'clienteSeleccionado', 'otrasMesas', 'beneficio', 'importe', 'entrega', 'formulario', 'solicitud', 'abierta'));
    }

    public function cobro(Request $request, PedidoMesa $servicio, CatalogoVenta $catalogo, Cocina $cocina, Caja $caja, Fidelizacion $beneficios, Comprobantes $comprobantes, int $pedido)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $registro = DB::table('pedidos_mesa as p')->leftJoin('clientes as c', 'c.id', '=', 'p.cliente_id')
            ->where('p.id', $pedido)->where('p.estado', 'abierto')->first(['p.*', 'c.nombre as cliente']);
        if (!$registro) {
            return redirect()->route('mesas');
        }
        $lineas = $servicio->lineas($pedido);
        $entrega = $cocina->entrega($pedido, $lineas, $catalogo);
        $importes = $this->importesPedido($beneficios, $registro, $lineas, $this->beneficioPedido($registro, $catalogo));
        $abierta = $caja->abierta() !== null;
        $habilitado = $entrega['completa'] && $abierta && $importes !== null;
        $metodos = $habilitado ? $caja->medios() : collect();
        $qrMedios = $habilitado ? $caja->qrNegocio() : collect();
        $facturacion = $habilitado && $comprobantes->activo();

        return view('mesas.cobro', compact('registro', 'lineas', 'entrega', 'importes', 'abierta', 'metodos', 'qrMedios', 'facturacion', 'habilitado'));
    }

    private function beneficioPedido(?object $pedido, CatalogoVenta $catalogo): ?string
    {
        return $pedido?->beneficio_producto_id ? $catalogo->clave($pedido->beneficio_producto_id, $pedido->beneficio_pieza) : null;
    }

    private function importesPedido(Fidelizacion $beneficios, object $pedido, array $lineas, ?string $beneficio): ?array
    {
        try {
            return $beneficios->calcular($pedido->cliente_id, $lineas, $beneficio);
        } catch (ValidationException) {
            return null;
        }
    }

    public function guardar(Request $request, PedidoMesa $pedido, int $mesa)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $datos = $request->validate([
            'pedido_id' => ['nullable', 'integer', 'min:1'], 'version' => ['required_with:pedido_id', 'nullable', 'integer', 'min:1'],
            'cliente_id' => ['required', 'integer', 'min:1'], 'personas' => ['required', 'integer', 'between:1,100'],
            'notas' => ['nullable', 'string', 'max:500'], 'solicitud' => ['required', 'uuid'],
            'beneficio' => ['nullable', Carrito::OPCION], 'motivo' => ['nullable', 'string', 'max:300'],
            'preparacion' => ['nullable', Rule::in(['sin_preparar', 'preparado'])],
        ]);
        $id = $pedido->guardar($mesa, $datos['pedido_id'] ?? null, $datos, Carrito::lineas($request), $request->user());

        return redirect()->route('mesas.pedido', $mesa)->with('pedido_mesa_guardado', $id);
    }

    public function cancelar(Request $request, PedidoMesa $servicio, int $pedido)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $datos = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'motivo' => ['required', 'string', 'max:300'],
            'preparacion' => ['required', Rule::in(['sin_preparar', 'preparado'])],
        ]);
        $servicio->cancelar($pedido, $datos['version'], $datos['motivo'], $datos['preparacion'], $request->user());

        return redirect()->route('mesas')->with('estado', 'Pedido cancelado.');
    }

    public function trasladar(Request $request, PedidoMesa $servicio, int $pedido)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $datos = $request->validate(['version' => ['required', 'integer', 'min:1'], 'destino' => ['required', 'integer', 'min:1']]);
        $servicio->trasladar($pedido, $datos['version'], $datos['destino'], $request->user());

        return redirect()->route('mesas.pedido', $datos['destino'])->with('estado', 'Pedido trasladado.');
    }

    public function cobrar(Request $request, PedidoMesa $servicio, int $pedido)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $datos = $request->validate(Carrito::pago(['version' => ['required', 'integer', 'min:1'], 'esperado' => ['required', Carrito::IMPORTE]]));
        $id = $servicio->cobrar($pedido, $datos['version'], $datos, $request->user());

        return redirect()->route('ventas.detalle', $id)->with(['estado' => 'Pedido cobrado.', 'cobro_confirmado' => 'mesa-'.$pedido]);
    }
}
