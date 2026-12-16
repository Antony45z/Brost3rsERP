<?php

namespace App\Http\Controllers;

use App\Domain\Caja\Caja;
use App\Domain\Decimal;
use App\Http\Requests\Carrito;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CajaController extends Controller
{
    public function index(Request $request, Caja $caja)
    {
        abort_unless($request->user()->esOperador(), 403);
        $abierta = $caja->abierta();
        $sesiones = DB::table('caja_sesiones')->orderByDesc('id')->paginate(15);
        $metodos = $caja->medios();
        $esperado = $abierta ? Decimal::sql($caja->efectivo($abierta), 2) : null;
        $filtro = $request->query('metodo', 'todos');
        $filtro = in_array($filtro, ['efectivo', 'yape', 'plin'], true) ? $filtro : 'todos';
        $movimientos = null;
        $metricas = $ingresosMetodo = $resumenCierre = [];
        if ($abierta) {
            $consulta = DB::table('movimientos_caja')->where('caja_sesion_id', $abierta->id);
            $totales = (clone $consulta)->select('tipo', 'metodo')->selectRaw('SUM(monto) as monto')->groupBy('tipo', 'metodo')->get();
            $ingresos = $totales->where('tipo', 'ingreso');
            $sumar = fn ($filas) => $filas->sum(fn ($fila) => Decimal::entero($fila->monto, 2));
            $entradas = $sumar($ingresos);
            $salidas = $sumar($totales->where('tipo', 'egreso'));
            $neto = $entradas - $salidas;
            $metricas = [
                ['Total ingresos', Decimal::sql($entradas, 2), 'ingreso'],
                ['Total egresos', Decimal::sql($salidas, 2), 'egreso'],
                ['Ganancia neta', Decimal::sql($neto, 2), $neto < 0 ? 'egreso' : 'neto'],
                ['Efectivo en caja', $esperado, 'normal'],
            ];
            foreach (['efectivo', 'yape', 'plin'] as $metodo) {
                $ingresosMetodo[$metodo] = Decimal::sql($sumar($ingresos->where('metodo', $metodo)), 2);
            }
            $resumenCierre = [
                ['Fondo inicial', 'S/ '.$abierta->monto_apertura, 'normal'],
                ['Ingresos efectivo', '+ S/ '.$ingresosMetodo['efectivo'], 'ingreso'],
                ['Egresos efectivo', '− S/ '.Decimal::sql($sumar($totales->where('tipo', 'egreso')->where('metodo', 'efectivo')), 2), 'egreso'],
                ['Yape recibido', 'S/ '.$ingresosMetodo['yape'], 'normal'],
                ['Plin recibido', 'S/ '.$ingresosMetodo['plin'], 'normal'],
            ];
            $movimientos = $consulta->when($filtro !== 'todos', fn ($q) => $q->where('metodo', $filtro))
                ->orderByDesc('id')->paginate(20, pageName: 'movimientos');
        }

        return view('caja.index', compact('abierta', 'sesiones', 'metodos', 'esperado', 'movimientos', 'filtro', 'metricas', 'ingresosMetodo', 'resumenCierre'));
    }

    public function abrir(Request $request, Caja $caja)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate(['fondo' => ['required', Carrito::IMPORTE]]);
        $caja->abrir($datos['fondo'], $request->user());

        return back()->with('estado', 'Caja abierta.');
    }

    public function cerrar(Request $request, Caja $caja, int $sesion)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate(['contado' => ['required', Carrito::IMPORTE]]);
        $caja->cerrar($sesion, $datos['contado'], $request->user());

        return back()->with('estado', 'Caja cerrada.');
    }

    public function movimiento(Request $request, Caja $caja, int $sesion)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(['ingreso', 'egreso'])],
            'metodo' => ['required', Rule::in($caja->medios()->pluck('codigo'))],
            'monto' => ['required', Carrito::IMPORTE, 'numeric', 'gt:0'],
            'descripcion' => ['required', 'string', 'max:255'],
        ]);
        DB::transaction(function () use ($datos, $request, $caja, $sesion) {
            abort_unless($caja->exigirAbierta()->id == $sesion, 409);
            $caja->registrar($sesion, $datos['tipo'], $datos['metodo'], $datos['monto'], $datos['descripcion'], $request->user());
        }, 3);

        return back()->with('estado', 'Movimiento de caja registrado.');
    }
}
