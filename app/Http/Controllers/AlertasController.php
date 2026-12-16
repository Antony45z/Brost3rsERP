<?php

namespace App\Http\Controllers;

use App\Domain\Inventario\AlertasStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AlertasController extends Controller
{
    public function cocina(Request $request)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $listas = DB::table('cocina_lineas as l')->join('cocina_tandas as t', 't.id', '=', 'l.tanda_id')
            ->join('pedidos_mesa as p', 'p.id', '=', 't.pedido_id')->where('p.estado', 'abierto')
            ->whereColumn('l.preparada', '>', 'l.entregada')->distinct()->count('p.id');

        return response()->json(['listas' => $listas]);
    }

    public function index(Request $request, AlertasStock $stock)
    {
        abort_unless($request->user()->esOperador(), 403);
        $stock->sincronizar();
        $alertas = DB::table('notificaciones_stock')->where('usuario_id', $request->user()->id)->latest('id')->paginate(25);

        return view('inventario.alertas', compact('alertas'));
    }

    public function leer(Request $request)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate(['hasta' => ['required', 'integer', 'min:1']]);
        DB::table('notificaciones_stock')->where('usuario_id', $request->user()->id)->where('id', '<=', $datos['hasta'])
            ->where('leida', 0)->update(['leida' => 1]);

        return back()->with('estado', 'Alertas marcadas como leídas.');
    }
}
