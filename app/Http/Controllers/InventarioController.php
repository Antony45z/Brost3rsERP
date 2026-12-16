<?php

namespace App\Http\Controllers;

use App\Domain\Inventario\Kardex;
use App\Http\Responses\DescargaCsv;
use FPDF;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class InventarioController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate([
            'vista' => ['nullable', Rule::in(['stock', 'movimientos'])],
            'buscar' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'integer', 'min:1'],
            'formato' => ['nullable', Rule::in(['csv', 'pdf'])],
        ]);
        $vista = $datos['vista'] ?? 'stock';
        $buscar = $datos['buscar'] ?? '';
        $soloAlertas = $request->boolean('alertas');
        $activos = DB::table('insumos')->where('activo', 1);
        $resumen = (clone $activos)->selectRaw('COUNT(*) AS total,
            COALESCE(SUM(stock * costo_unitario), 0) AS valor,
            COALESCE(SUM(CASE WHEN stock_minimo > 0 AND stock - reservado <= stock_minimo THEN 1 ELSE 0 END), 0) AS alertas,
            COALESCE(SUM(CASE WHEN stock_minimo > 0 AND stock - reservado <= stock_minimo / 2 THEN 1 ELSE 0 END), 0) AS critico')->first();
        $categoria = $datos['categoria'] ?? null;
        $categorias = DB::table('categorias_insumo')->orderBy('nombre')->pluck('nombre', 'id');
        $consulta = DB::table('insumos as i')->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')
            ->leftJoin('categorias_insumo as ci', 'ci.id', '=', 'i.categoria_insumo_id')
            ->leftJoin('proveedores as p', 'p.id', '=', 'i.proveedor_id')
            ->select('i.id', 'i.nombre', 'i.emoji', 'i.stock', 'i.reservado', 'i.stock_minimo',
                'i.costo_unitario', 'u.abreviatura', 'ci.nombre as categoria', 'p.razon_social as proveedor')
            ->selectRaw('i.stock * i.costo_unitario AS valor_total')
            ->selectRaw('i.stock - i.reservado AS disponible')->where('i.activo', 1)
            ->when($buscar !== '', fn ($q) => $q->where('i.nombre', 'like', '%'.$buscar.'%'))
            ->when($categoria, fn ($q) => $q->where('i.categoria_insumo_id', $categoria))
            ->when($soloAlertas, fn ($q) => $q->where('i.stock_minimo', '>', 0)->whereRaw('i.stock - i.reservado <= i.stock_minimo'))
            ->orderBy('i.nombre');
        if (isset($datos['formato'])) {
            $filas = $consulta->cursor();
            if ($datos['formato'] === 'csv') {
                return DescargaCsv::crear('inventario.csv', ['Insumo', 'Categoría', 'Stock', 'Reservado', 'Disponible', 'Mínimo', 'Unidad', 'Costo unitario', 'Valor total'],
                    $filas->map(fn ($i) => [$i->nombre, $i->categoria, $i->stock, $i->reservado, $i->disponible,
                        $i->stock_minimo, $i->abreviatura, $i->costo_unitario, $i->valor_total]));
            }

            return $this->pdf($filas);
        }
        $insumos = $vista === 'stock' ? $consulta->paginate(25)->withQueryString() : null;
        $movimientos = $vista === 'movimientos' ? DB::table('movimientos_inventario as m')
            ->join('insumos as i', 'i.id', '=', 'm.insumo_id')->leftJoin('usuarios as u', 'u.id', '=', 'm.usuario_id')
            ->orderByDesc('m.id')->paginate(25, ['m.*', 'i.nombre as insumo', 'u.nombre as responsable'])->withQueryString() : null;

        return view('inventario.index', compact('insumos', 'vista', 'buscar', 'soloAlertas', 'resumen', 'movimientos', 'categorias', 'categoria'));
    }

    private function pdf(iterable $filas)
    {
        $pdf = new FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 18);
        $pdf->Cell(0, 11, 'Inventario', 0, 1);
        $pdf->SetFont('Helvetica', '', 10);
        $reservado = 'Reservado';
        foreach ($filas as $insumo) {
            $nombre = mb_convert_encoding($insumo->nombre, 'Windows-1252', 'UTF-8');
            $pdf->MultiCell(0, 5, $nombre.' | Stock: '.$insumo->stock.' '.$insumo->abreviatura
                .' | '.$reservado.': '.$insumo->reservado.' | Disponible: '.$insumo->disponible, 0);
        }

        return response($pdf->Output('S'), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="inventario.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function editar(Request $request, ?int $insumo = null)
    {
        abort_unless($request->user()->esOperador(), 403);
        if ($insumo !== null) {
            $insumo = DB::table('insumos')->where('id', $insumo)->first();
            abort_unless($insumo, 404);
        }
        $unidades = DB::table('unidades_medida')->orderBy('nombre')->get();
        $categorias = DB::table('categorias_insumo')->orderBy('nombre')->get();

        $proveedores = DB::table('proveedores')->where('activo', 1)
            ->when($insumo?->proveedor_id, fn ($q, $id) => $q->orWhere('id', $id))
            ->orderBy('razon_social')->pluck('razon_social', 'id');

        return view('inventario.formulario', compact('insumo', 'unidades', 'categorias', 'proveedores'));
    }

    public function kardex(Request $request, int $insumo)
    {
        abort_unless($request->user()->esOperador(), 403);
        $registro = DB::table('insumos as i')->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')
            ->where('i.id', $insumo)->first(['i.*', 'u.abreviatura']);
        abort_unless($registro, 404);
        $movimientos = DB::table('movimientos_inventario as m')->leftJoin('usuarios as u', 'u.id', '=', 'm.usuario_id')
            ->where('m.insumo_id', $insumo)->orderByDesc('m.id')->paginate(30, ['m.*', 'u.nombre']);

        return view('inventario.kardex', ['insumo' => $registro, 'movimientos' => $movimientos]);
    }

    public function guardar(Request $request, Kardex $kardex, ?int $insumo = null)
    {
        abort_unless($request->user()->esOperador(), 403);
        $cantidad = 'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,3})?\z/';
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120', Rule::unique('insumos', 'nombre')->ignore($insumo)],
            'emoji' => ['nullable', 'string', 'max:10'],
            'proveedor' => ['nullable', 'string', 'max:150'],
            'categoria_insumo_id' => ['nullable', 'integer', 'exists:categorias_insumo,id'],
            'stock_minimo' => ['required', $cantidad],
            'costo_unitario' => ['required', 'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/'],
        ] + ($insumo === null ? [
            'unidad_id' => ['required', 'integer', 'exists:unidades_medida,id'],
            'stock_inicial' => ['required', $cantidad],
            'indivisible' => ['sometimes', 'accepted'],
        ] : []));

        DB::transaction(function () use ($datos, $request, $kardex, $insumo) {
            $actual = $insumo ? DB::table('insumos')->where('id', $insumo)->lockForUpdate()->first() : null;
            abort_if($insumo && !$actual, 404);
            if (array_key_exists('proveedor', $datos)) {
                $nombre = trim($datos['proveedor'] ?? '');
                unset($datos['proveedor']);
                $datos['proveedor_id'] = null;
                if ($nombre !== '') {
                    DB::table('proveedores')->upsert([['razon_social' => $nombre]], ['razon_social'], ['id' => DB::raw('id')]);
                    $proveedor = DB::table('proveedores')->where('razon_social', $nombre)->first();
                    if (!$proveedor->activo && $proveedor->id != $actual?->proveedor_id) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['proveedor' => 'El proveedor está inactivo. Actívalo en Compras o elige otro.']);
                    }
                    $datos['proveedor_id'] = $proveedor->id;
                }
            }
            if ($insumo !== null) {
                DB::table('insumos')->where('id', $insumo)->update($datos);
                return;
            }
            $inicial = $datos['stock_inicial'];
            unset($datos['stock_inicial']);
            $id = DB::table('insumos')->insertGetId(array_merge($datos, ['indivisible' => $request->boolean('indivisible')]));
            if ((float) $inicial > 0) {
                $kardex->registrar($id, 'entrada', $inicial, 'Stock inicial del insumo', $request->user()->id);
            }
        }, 3);

        return redirect()->route('inventario')->with('estado', 'Insumo guardado.');
    }

    public function registrar(Request $request, Kardex $kardex, int $insumo)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(['entrada', 'salida', 'merma', 'ajuste'])],
            'cantidad' => ['required', 'string', 'regex:/\A-?[0-9]{1,9}(?:\.[0-9]{1,3})?\z/'],
            'motivo' => ['required', 'string', 'max:255'],
        ]);
        $kardex->registrar($insumo, $datos['tipo'], $datos['cantidad'], $datos['motivo'], $request->user()->id);

        return redirect()->route('inventario')->with('estado', 'Movimiento registrado.');
    }
}
