<?php

namespace App\Http\Controllers;

use App\Domain\Compras\Compras;
use App\Http\Requests\Carrito;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ComprasController extends Controller
{
    private const CANTIDAD = 'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,3})?\z/';
    private const ARCHIVO = ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'];

    public function index(Request $request, Compras $servicio)
    {
        abort_unless($request->user()->esOperador(), 403);
        $estados = ['pendiente' => 'Borrador', 'pedido' => 'Pedido', 'parcial' => 'Recepción parcial',
            'recibida' => 'Recibida', 'cerrada' => 'Pendiente cancelado', 'anulada' => 'Cancelada'];
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'], 'estado' => ['nullable', Rule::in(array_keys($estados))],
            'vista' => ['nullable', Rule::in(['proveedores'])],
        ]);
        $buscar = $filtros['buscar'] ?? '';
        $estado = $filtros['estado'] ?? '';
        $verProveedores = ($filtros['vista'] ?? null) === 'proveedores';
        $base = DB::table('compras as c')->join('proveedores as p', 'p.id', '=', 'c.proveedor_id')
            ->when($buscar !== '', fn ($q) => $q->where(function ($filtro) use ($buscar) {
                $filtro->where('p.razon_social', 'like', '%'.$buscar.'%');
                $numero = ltrim($buscar, '#');
                if (ctype_digit($numero) && strlen($numero) <= 10) {
                    $filtro->orWhere('c.id', (int) $numero);
                }
            }))->when($estado !== '', fn ($q) => $q->where('c.estado', $estado));
        $pagos = DB::table('pagos_compra')->groupBy('compra_id')->select('compra_id')
            ->selectRaw("SUM(CASE WHEN tipo = 'pago' THEN monto ELSE -monto END) AS neto");
        $devoluciones = DB::table('devoluciones_compra')->groupBy('compra_id')->select('compra_id')->selectRaw('SUM(total) AS total');
        $vigente = 'GREATEST(0, c.total - c.importe_cancelado - COALESCE(d.total, 0))';
        $neto = 'COALESCE(pc.neto, 0)';
        $metricas = (clone $base)->where('c.flujo_etapas', 1)
            ->leftJoinSub($pagos, 'pc', 'pc.compra_id', '=', 'c.id')->leftJoinSub($devoluciones, 'd', 'd.compra_id', '=', 'c.id')
            ->selectRaw("COALESCE(SUM(c.total), 0) AS previsto, COALESCE(SUM(GREATEST(0, $vigente - $neto)), 0) AS pendiente,
                COALESCE(SUM(GREATEST(0, $neto - $vigente)), 0) AS recuperar")->first();
        $compras = $base->orderByDesc('c.id')->paginate(25, ['c.*', 'p.razon_social'])->withQueryString();
        $proveedores = $verProveedores ? DB::table('proveedores')->orderBy('razon_social')->paginate(25)->withQueryString() : null;

        $documentos = DB::table('comprobantes_compra')->whereIn('compra_id', $compras->pluck('id'))
            ->orderByDesc('id')->get(['compra_id', 'serie', 'numero'])->groupBy('compra_id');
        $compras->through(function ($compra) use ($servicio, $documentos) {
            $compra->saldos = $compra->flujo_etapas ? $servicio->saldos($compra) : null;
            $compra->documentos = $documentos->get($compra->id, collect())->count();

            return $compra;
        });

        return view('compras.index', compact('compras', 'proveedores', 'metricas', 'estados', 'buscar', 'estado', 'verProveedores'));
    }

    public function editar(Request $request, ?int $compra = null)
    {
        abort_unless($request->user()->esOperador(), 403);
        $actual = $compra ? DB::table('compras')->where('id', $compra)->first() : null;
        abort_if($compra && !$actual, 404);
        abort_if($actual && (!$actual->flujo_etapas || $actual->estado !== 'pendiente'), 409);
        $proveedores = DB::table('proveedores')->where('activo', 1)->orderBy('razon_social')->get();
        $insumos = DB::table('insumos as i')->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')
            ->where('i.activo', 1)->orderBy('i.nombre')->get(['i.id', 'i.nombre', 'u.abreviatura']);
        $lineas = $actual ? DB::table('detalle_compra')->where('compra_id', $compra)->get()->map(fn ($fila) => [
            'insumo_id' => $fila->insumo_id, 'cantidad' => (string) BigDecimal::of($fila->cantidad)->dividedBy($fila->factor, 3, RoundingMode::HalfUp),
            'factor' => $fila->factor, 'presentacion' => $fila->presentacion, 'precio' => $fila->precio_presentacion,
        ])->all() : [[]];
        $solicitud = (string) Str::uuid();

        return view('compras.editar', compact('actual', 'proveedores', 'insumos', 'lineas', 'solicitud'));
    }

    public function guardar(Request $request, Compras $compras, ?int $compra = null)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate([
            'proveedor_id' => ['required', 'integer', 'min:1'], 'observacion' => ['nullable', 'string', 'max:255'],
            'solicitud' => ['required', 'uuid'], 'version' => [$compra ? 'required' : 'nullable', 'integer', 'min:1'],
            'confirmar' => ['required', 'boolean'],
            'lineas' => ['required', 'array', 'max:100'], 'lineas.*' => ['array:insumo_id,cantidad,factor,presentacion,precio'],
        ]);
        $filas = array_filter($datos['lineas'], fn ($fila) => isset($fila['insumo_id']) || isset($fila['cantidad']) || isset($fila['precio']));
        if (!$filas) {
            throw ValidationException::withMessages(['lineas' => 'Agrega un insumo para guardar el pedido.']);
        }
        $reglas = [
            'lineas.*.insumo_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lineas.*.cantidad' => ['required', self::CANTIDAD, 'numeric', 'gt:0'],
            'lineas.*.factor' => ['nullable', self::CANTIDAD, 'numeric', 'gt:0'],
            'lineas.*.presentacion' => ['nullable', 'string', 'max:80'],
            'lineas.*.precio' => ['required', 'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,4})?\z/'],
        ];
        $lineas = Validator::make(['lineas' => $filas], $reglas)->validate()['lineas'];
        unset($datos['lineas']);
        $id = $compras->guardar($compra, $datos, $lineas, $request->user());

        return redirect()->route('compras.detalle', $id)->with('estado', 'Compra guardada.');
    }

    public function detalle(Request $request, Compras $compras, int $compra)
    {
        abort_unless($request->user()->esOperador(), 403);
        $actual = DB::table('compras as c')->join('proveedores as p', 'p.id', '=', 'c.proveedor_id')
            ->where('c.id', $compra)->first(['c.*', 'p.razon_social']);
        abort_unless($actual, 404);
        $lineas = DB::table('detalle_compra as d')->join('insumos as i', 'i.id', '=', 'd.insumo_id')
            ->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')->where('d.compra_id', $compra)->get([
                'd.*', 'i.nombre', 'i.indivisible', 'u.abreviatura', DB::raw('d.cantidad - d.recibida AS por_recibir'),
                DB::raw('d.recibida - d.devuelta AS por_devolver'),
            ]);
        $saldos = $compras->saldos($actual);
        $historial = DB::table('compras_eventos')->where('compra_id', $compra)->latest('id')->limit(50)->get();
        $pagos = DB::table('pagos_compra')->where('compra_id', $compra)->latest('id')->get();
        $documentos = DB::table('comprobantes_compra')->where('compra_id', $compra)->latest('id')->get();
        $medios = DB::table('medios_tesoreria')->whereNull('propietario_id')->where('activo', 1)->orderBy('alias')->get(['id', 'alias', 'tipo']);

        $recepciones = DB::table('recepciones_compra')->where('compra_id', $compra)->latest('id')->get();
        $devoluciones = DB::table('devoluciones_compra')->where('compra_id', $compra)->latest('id')->get();

        return view('compras.detalle', compact('actual', 'lineas', 'saldos', 'historial', 'pagos', 'documentos', 'medios', 'recepciones', 'devoluciones'));
    }

    public function mercaderia(Request $request, Compras $compras, int $compra, string $accion)
    {
        abort_unless($request->user()->esOperador(), 403);
        $devolucion = $accion === 'devolucion';
        $datos = $request->validate([
            'solicitud' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:1'], 'cantidad' => ['required', 'array', 'max:100'],
            'cantidad.*' => ['nullable', self::CANTIDAD], 'motivo' => [$devolucion ? 'required' : 'nullable', 'string', 'max:500'],
            'notas' => ['nullable', 'string', 'max:500'],
        ]);
        $cantidades = array_filter($datos['cantidad'], fn ($cantidad) => $cantidad !== null && (float) $cantidad > 0);
        if (!$cantidades || count(array_filter(array_keys($cantidades), fn ($id) => is_int($id) && $id > 0)) !== count($cantidades)) {
            throw ValidationException::withMessages(['cantidad' => 'Ingresa la cantidad de al menos un insumo de esta compra.']);
        }
        ksort($cantidades);
        unset($datos['cantidad']);
        $compras->mercaderia($compra, $datos, $cantidades, $devolucion, $request->user());

        return back()->with('estado', $devolucion ? 'Devolución registrada.' : 'Recepción registrada.');
    }

    public function cerrar(Request $request, Compras $compras, int $compra)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate(['version' => 'required|integer|min:1', 'motivo' => 'required|string|max:500']);
        $compras->cerrar($compra, $datos['version'], $datos['motivo'], $request->user());

        return back()->with('estado', 'Compra cerrada.');
    }

    public function pago(Request $request, Compras $compras, int $compra)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'solicitud' => ['required', 'uuid'],
            'tipo' => ['required', Rule::in(['pago', 'reembolso'])], 'monto' => ['required', Carrito::IMPORTE, 'numeric', 'gt:0'],
            'metodo' => ['required', Rule::in(Compras::PAGOS)], 'fecha' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'origen_id' => ['nullable', 'integer', 'min:1'], 'referencia' => ['nullable', 'string', 'max:100'],
            'archivo' => self::ARCHIVO,
        ]);
        unset($datos['archivo']);
        $compras->pagar($compra, $datos, $request->file('archivo'), $request->user());

        return back()->with('estado', 'Movimiento de dinero registrado.');
    }

    public function documento(Request $request, Compras $compras, int $compra)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'tipo' => ['required', Rule::in(Compras::DOCUMENTOS)],
            'serie' => ['required', 'regex:/\A[A-Za-z0-9-]{1,10}\z/'], 'numero' => ['required', 'regex:/\A[A-Za-z0-9-]{1,20}\z/'],
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.now('America/Lima')->toDateString()],
            'base' => ['required', Carrito::IMPORTE], 'impuesto' => ['required', Carrito::IMPORTE], 'total' => ['required', Carrito::IMPORTE, 'numeric', 'gt:0'],
            'notas' => ['nullable', 'string', 'max:500'], 'archivo' => self::ARCHIVO,
        ]);
        unset($datos['archivo']);
        $compras->documento($compra, $datos, $request->file('archivo'), $request->user());

        return back()->with('estado', 'Comprobante de proveedor registrado.');
    }

    public function archivo(Request $request, string $archivo)
    {
        abort_unless($request->user()->esOperador(), 403);
        $registro = DB::table('archivos_compra')->where('id', $archivo)->first();
        abort_unless($registro, 404);
        $ext = match ($registro->tipo) {
            'application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg',
            default => abort(404),
        };

        return response($registro->datos, 200, [
            'Content-Type' => $registro->tipo, 'Content-Disposition' => "attachment; filename=\"compra-{$archivo}.{$ext}\"",
        ]);
    }

    public function proveedores(Request $request, ?int $proveedor = null)
    {
        abort_unless($request->user()->esOperador(), 403);
        $proveedores = DB::table('proveedores')->orderBy('razon_social')->paginate(25);
        $registro = $proveedor ? DB::table('proveedores')->where('id', $proveedor)->first() : null;
        abort_if($proveedor && !$registro, 404);

        return view('compras.proveedores', compact('proveedores', 'registro'));
    }

    public function proveedor(Request $request, ?int $proveedor = null)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate([
            'razon_social' => ['required', 'string', 'max:150', Rule::unique('proveedores')->ignore($proveedor)],
            'ruc' => ['nullable', 'digits:11', Rule::unique('proveedores')->ignore($proveedor)],
            'telefono' => ['nullable', 'string', 'max:20'], 'direccion' => ['nullable', 'string', 'max:200'],
            'email' => ['nullable', 'email', 'max:100'], 'activo' => ['sometimes', 'accepted'],
        ]);
        $datos['activo'] = $request->boolean('activo');
        if ($proveedor) {
            $registro = DB::table('proveedores')->where('id', $proveedor);
            abort_unless($registro->exists(), 404);
            $registro->update($datos);
        } else {
            DB::table('proveedores')->insert($datos);
        }

        return redirect()->route('compras', ['vista' => 'proveedores'])->with('estado', 'Proveedor guardado.');
    }
}
