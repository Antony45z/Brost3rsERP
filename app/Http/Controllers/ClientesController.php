<?php

namespace App\Http\Controllers;

use App\Domain\Clientes\Fidelizacion;
use App\Http\Requests\Carrito;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ClientesController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $datos = $request->validate(['buscar' => ['nullable', 'string', 'max:100']]);
        $buscar = $datos['buscar'] ?? '';
        $pagadas = DB::table('ventas')->where('estado', 'pagada')
            ->where('cliente_id', '<>', 1)->groupBy('cliente_id')
            ->select('cliente_id')->selectRaw('COUNT(*) AS compras, SUM(total) AS acumulado');
        $clientes = DB::table('clientes')->leftJoinSub($pagadas, 'pagadas', 'pagadas.cliente_id', '=', 'clientes.id')
            ->select('clientes.*', 'pagadas.compras', 'pagadas.acumulado')->where('clientes.id', '<>', 1)
            ->when($buscar !== '', fn ($q) => $q->where(fn ($c) => $c->where('nombre', 'like', '%'.$buscar.'%')->orWhere('numero_documento', 'like', '%'.$buscar.'%')))
            ->orderBy('nombre')->paginate(25)->withQueryString();

        $fidelizacion = $request->user()->esAdministrador() ? DB::table('fidelizacion_config')->where('id', 1)->first() : null;

        return view('clientes.index', compact('clientes', 'buscar', 'fidelizacion'));
    }

    public function buscar(Request $request)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $texto = trim($request->validate(['q' => ['required', 'string', 'max:100']])['q']);
        $patron = '%'.addcslashes($texto, '%_\\').'%';
        $clientes = DB::table('clientes')->where('activo', 1)->where('id', '<>', 1)
            ->where(fn ($q) => $q->where('nombre', 'like', $patron)->orWhere('numero_documento', 'like', $patron))
            ->orderByRaw('CASE WHEN numero_documento = ? THEN 0 ELSE 1 END', [$texto])
            ->orderBy('nombre')->orderBy('id')->limit(10)->get(['id', 'nombre', 'numero_documento']);

        return response()->json($clientes)->header('Cache-Control', 'private, no-store');
    }

    public function fidelizacion(Request $request)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate([
            'compras' => ['required', 'integer', 'between:1,10000'],
            'monto' => ['required', Carrito::IMPORTE, 'numeric', 'gt:0'],
            'porcentaje' => ['required', Carrito::IMPORTE, 'numeric', 'gt:0', 'max:100'],
        ]);
        DB::table('fidelizacion_config')->where('id', 1)->update($datos);

        return redirect()->route('clientes')->with('estado', 'Beneficio actualizado.');
    }

    public function editar(Request $request, Fidelizacion $fidelizacion, ?int $cliente = null)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        abort_if($cliente === 1, 404);
        $registro = $cliente ? DB::table('clientes')->where('id', $cliente)->first() : null;
        abort_if($cliente && !$registro, 404);
        $historial = $cliente ? DB::table('ventas as v')->leftJoin('usuarios as u', 'u.id', '=', 'v.usuario_id')
            ->leftJoin('beneficios_cliente as b', 'b.venta_id', '=', 'v.id')->leftJoin('productos as p', 'p.id', '=', 'b.producto_id')
            ->where('v.cliente_id', $cliente)->latest('v.id')->paginate(20, ['v.*', 'u.nombre as atendido_por', 'p.nombre as plato_beneficio'])->withQueryString() : null;
        $productosVenta = $historial ? DB::table('detalle_venta as d')->join('productos as p', 'p.id', '=', 'd.producto_id')
            ->whereIn('d.venta_id', $historial->pluck('id'))->get(['d.venta_id', 'd.cantidad', 'd.pieza_nombre', 'p.nombre'])->groupBy('venta_id') : collect();
        $beneficio = $registro ? $fidelizacion->estado($registro) : null;

        return view('clientes.formulario', compact('registro', 'historial', 'beneficio', 'productosVenta'));
    }

    public function guardar(Request $request, ?int $cliente = null)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        abort_if($cliente === 1, 404);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'numero_documento' => ['nullable', 'digits:8', Rule::unique('clientes', 'numero_documento')->where('tipo_documento', 'DNI')->ignore($cliente)],
            'telefono' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:200'], 'activo' => ['sometimes', 'accepted'],
        ]);
        $datos['activo'] = $request->boolean('activo');
        $datos['tipo_documento'] = empty($datos['numero_documento']) ? 'NINGUNO' : 'DNI';
        if ($cliente) {
            $consulta = DB::table('clientes')->where('id', $cliente);
            abort_unless($consulta->exists(), 404);
            $consulta->update($datos);
        } else {
            $cliente = DB::table('clientes')->insertGetId($datos);
        }

        return redirect()->route('clientes.editar', $cliente)->with('estado', 'Cliente guardado.');
    }
}
