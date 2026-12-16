<?php

namespace App\Http\Controllers;

use App\Domain\Caja\Caja;
use App\Domain\Clientes\Fidelizacion;
use App\Domain\Fiscal\Comprobantes;
use App\Domain\Ventas\CatalogoVenta;
use App\Domain\Ventas\Ventas;
use App\Http\Requests\Carrito;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class VentasController extends Controller
{
    public function index(Request $request, Caja $caja, CatalogoVenta $catalogo, Comprobantes $comprobantes)
    {
        abort_unless($request->user()->esOperador(), 403);
        $abierta = $caja->abierta();
        $metodos = $caja->medios();
        $qrMedios = $caja->qrNegocio();
        $facturacion = $comprobantes->activo();
        $catalogoPos = $abierta ? $catalogo->paraVentaDirecta() : collect();
        $productos = $catalogoPos->whereNull('motivo')->values();
        $recetasPos = $productos->mapWithKeys(fn ($p) => [$catalogo->clave($p->id, $p->pieza) => $p->receta]);
        $clienteId = filter_var($request->old('cliente_id', 1), FILTER_VALIDATE_INT);
        $clienteSeleccionado = $clienteId > 1 ? DB::table('clientes')->where('activo', 1)->where('id', $clienteId)
            ->first(['id', 'nombre', 'numero_documento']) : null;
        $solicitud = (string) Str::uuid();
        $ventas = DB::table('ventas')->orderByDesc('id')->paginate(25);

        return view('ventas.index', compact('abierta', 'metodos', 'productos', 'catalogoPos', 'recetasPos', 'clienteSeleccionado', 'solicitud', 'ventas', 'qrMedios', 'facturacion'));
    }

    public function beneficio(Request $request, Fidelizacion $fidelizacion, int $cliente)
    {
        abort_unless($request->user()->esOperador(), 403);
        $cliente = DB::table('clientes')->where('id', $cliente)->where('activo', 1)->first();
        abort_unless($cliente, 404);
        $estado = $fidelizacion->estado($cliente);

        return response()->json([
            'disponible' => $estado['disponible'],
            'porcentaje' => $estado['disponible'] ? $estado['config']->porcentaje : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function guardar(Request $request, Ventas $ventas)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate(Carrito::pago([
            'cliente_id' => ['required', 'integer', 'min:1'], 'beneficio' => ['nullable', Carrito::OPCION],
            'esperado' => ['nullable', Carrito::IMPORTE],
            'solicitud' => ['required', 'uuid'], 'tipo' => ['required', Rule::in(['local', 'llevar', 'delivery'])],
        ]));
        $id = $ventas->directa(Carrito::lineas($request), $datos, $request->user());

        return redirect()->route('ventas.detalle', $id)->with(['estado' => 'Venta registrada.', 'cobro_confirmado' => $datos['solicitud']]);
    }

    public function recuperarCobro(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor->puedeAtenderMesas(), 403);
        $datos = $request->validate([
            'solicitud' => ['required_without:pedido', 'prohibits:pedido', 'uuid'],
            'pedido' => ['required_without:solicitud', 'prohibits:solicitud', 'integer', 'min:1'],
        ]);

        if (isset($datos['solicitud'])) {
            abort_unless($actor->esOperador(), 403);
            $id = DB::table('ventas_solicitudes')->where('id', $datos['solicitud'])
                ->where('actor_id', $actor->id)->value('venta_id');
        } else {
            $id = DB::table('ventas')->where('pedido_mesa_id', $datos['pedido'])
                ->where('usuario_id', $actor->id)->value('id');
        }

        return response()->json(['venta' => $id ? route('ventas.detalle', $id) : null])->header('Cache-Control', 'private, no-store');
    }

    public function detalle(Request $request, Caja $caja, int $venta)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $registro = DB::table('ventas')->where('id', $venta)->first();
        abort_unless($registro, 404);
        abort_unless($request->user()->esOperador() || ($registro->pedido_mesa_id && $registro->usuario_id == $request->user()->id), 403);
        $lineas = DB::table('detalle_venta as d')->join('productos as p', 'p.id', '=', 'd.producto_id')
            ->where('d.venta_id', $venta)->get(['d.*', 'p.nombre']);
        $pagos = DB::table('pagos')->where('venta_id', $venta)->get();
        $abierta = $caja->abierta();
        $comprobante = DB::table('documentos_fiscales')->where('venta_id', $venta)->whereNull('original_id')->where('vigente', 1)->value('id');
        $anulable = $registro->estado === 'pagada' && $abierta?->id == $registro->caja_sesion_id
            && $request->user()->esOperador() && ($request->user()->esAdministrador() || $registro->usuario_id == $request->user()->id);

        return view('ventas.detalle', compact('registro', 'lineas', 'pagos', 'anulable', 'comprobante'));
    }

    public function anular(Request $request, Ventas $ventas, int $venta)
    {
        abort_unless($request->user()->esOperador(), 403);
        $ventas->anular($venta, $request->user());

        return back()->with('estado', 'Venta anulada y consumos devueltos al inventario.');
    }
}
