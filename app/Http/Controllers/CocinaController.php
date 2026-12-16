<?php

namespace App\Http\Controllers;

use App\Domain\Mesas\Cocina;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CocinaController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->puedePreparar() || $request->user()->puedeAtenderMesas(), 403);
        $buscar = trim($request->validate(['buscar' => ['nullable', 'string', 'max:100']])['buscar'] ?? '');
        $base = DB::table('cocina_tandas as t')->join('pedidos_mesa as p', 'p.id', '=', 't.pedido_id')
            ->when($buscar !== '', fn ($q) => $q->where(fn ($filtro) => $filtro->where('p.mesa_nombre', 'like', '%'.$buscar.'%')
                ->orWhereExists(fn ($linea) => $linea->selectRaw('1')->from('cocina_lineas as l')
                    ->whereColumn('l.tanda_id', 't.id')->where('l.nombre', 'like', '%'.$buscar.'%'))))
            ->orderByDesc('t.id')->select('t.*', 'p.mesa_nombre', 'p.notas', 'p.personas');
        $tandas = (clone $base)->where('p.estado', 'abierto')->whereIn('t.estado', ['pendiente', 'preparando', 'listo'])->get();
        $recientes = (clone $base)->whereIn('t.estado', ['entregado', 'cancelado'])->limit(30)->get();
        $lineas = DB::table('cocina_lineas')->whereIn('tanda_id', $tandas->pluck('id'))->orderBy('id')->get()->groupBy('tanda_id');
        $columnas = ['pendiente' => [], 'preparando' => [], 'listo' => []];
        $unidades = array_fill_keys(array_keys($columnas), 0);
        foreach ($tandas as $tanda) {
            foreach ($lineas->get($tanda->id, collect()) as $plato) {
                foreach ([
                    'pendiente' => $plato->cantidad - $plato->cancelada - $plato->iniciada,
                    'preparando' => $plato->iniciada - $plato->preparada,
                    'listo' => $plato->preparada - $plato->entregada,
                ] as $fase => $cantidad) {
                    if ($cantidad > 0) {
                        $columnas[$fase][$tanda->id][] = [$plato, $cantidad];
                        $unidades[$fase] += $cantidad;
                    }
                }
            }
        }
        $estados = Cocina::ESTADOS;

        return view('cocina.index', compact('tandas', 'recientes', 'columnas', 'unidades', 'estados', 'buscar'));
    }

    public function actividad(Request $request, int $tanda)
    {
        abort_unless($request->user()->puedePreparar() || $request->user()->puedeAtenderMesas(), 403);
        $registro = DB::table('cocina_tandas as t')->join('pedidos_mesa as p', 'p.id', '=', 't.pedido_id')
            ->where('t.id', $tanda)->first(['t.id', 't.estado', 't.creado_en', 'p.mesa_nombre']);
        abort_unless($registro, 404);
        $actividad = DB::table('cocina_eventos as e')->where('e.tanda_id', $tanda);
        $recibido = (clone $actividad)->where('e.accion', 'agregado')->oldest('e.id')->first(['e.usuario_nombre']);
        $eventos = $actividad->leftJoin('cocina_lineas as l', 'l.id', '=', 'e.linea_id')
            ->where('e.accion', '<>', 'agregado')->latest('e.id')->limit(100)
            ->get(['e.accion', 'e.usuario_nombre', 'e.detalle', 'e.fecha', 'e.cantidad', 'l.nombre as plato', 'l.pieza_nombre']);

        return view('cocina.actividad', compact('registro', 'recibido', 'eventos'));
    }

    public function actualizar(Request $request, Cocina $cocina, int $tanda, int $linea)
    {
        $datos = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'cantidad' => ['required', 'integer', 'between:1,1000'],
            'accion' => ['required', Rule::in(['preparando', 'listo', 'entregado'])],
            'conforme' => ['required_if:accion,entregado', 'sometimes', 'accepted'],
        ]);
        $cocina->registrar($tanda, $datos['version'], $linea, $datos['accion'], $datos['cantidad'], $request->boolean('conforme'), $request->user());

        return back()->with('estado', 'Avance de Cocina registrado.');
    }
}
