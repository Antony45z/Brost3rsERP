<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $usuario = $request->user();
        $ahora = CarbonImmutable::now('America/Lima');
        if (!$usuario->esOperador() && ($usuario->puedePreparar() || $usuario->puedeAtenderMesas())) {
            return $this->resumenOperativo($usuario, $ahora);
        }
        $indicadores = [];
        $insumos = $pedidos = collect();
        $productosHoy = $semana = collect();
        $cajaAbierta = false;
        $mayorGanancia = null;
        if ($usuario->esOperador()) {
            $hoy = $ahora->startOfDay();
            $totales = DB::table('ventas')->where('estado', 'pagada')
                ->where('fecha', '>=', $hoy->subDays(6))->where('fecha', '<', $hoy->addDay())
                ->selectRaw('DATE(fecha) as dia, SUM(total) as total, COUNT(*) as operaciones')
                ->groupByRaw('DATE(fecha)')->get()->keyBy('dia');
            $semana = collect(range(6, 0))->map(function (int $dias) use ($hoy, $totales) {
                $dia = $hoy->subDays($dias);

                return ['dia' => $dias === 0 ? 'Hoy' : $dia->locale('es')->translatedFormat('D'), 'total' => (float) ($totales->get($dia->toDateString())->total ?? 0)];
            });
            $total = (float) ($totales->get($hoy->toDateString())->total ?? 0);
            $operaciones = (int) ($totales->get($hoy->toDateString())->operaciones ?? 0);
            $ayer = $semana->get(5)['total'];
            $cajaAbierta = DB::table('caja_sesiones')->where('estado', 'abierta')->exists();
            $stock = DB::table('insumos as i')->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')
                ->where('i.activo', 1)->where('i.stock_minimo', '>', 0)->whereRaw('i.stock - i.reservado <= i.stock_minimo');
            $criticas = (clone $stock)->whereRaw('i.stock - i.reservado <= i.stock_minimo / 2')->count();
            $insumos = (clone $stock)->orderBy('i.nombre')->limit(10)
                ->get(['i.nombre', 'i.emoji', 'u.abreviatura', DB::raw('i.stock - i.reservado AS disponible'), 'i.stock_minimo']);
            $pedidos = DB::table('ventas as v')->leftJoin('clientes as c', 'c.id', '=', 'v.cliente_id')
                ->orderByDesc('v.id')->limit(6)->get(['v.id', 'v.codigo', 'v.total', 'v.estado', 'v.estado_pedido', 'c.nombre as cliente']);
            $lineas = DB::table('detalle_venta as d')->join('productos as p', 'p.id', '=', 'd.producto_id')
                ->whereIn('d.venta_id', $pedidos->pluck('id'))->orderBy('d.id')
                ->get(['d.venta_id', 'd.cantidad', 'd.pieza_nombre', 'p.nombre'])->groupBy('venta_id');
            foreach ($pedidos as $pedido) {
                $pedido->platos = $lineas->get($pedido->id, collect())->map(fn ($l) => $l->cantidad.'× '.$l->nombre
                    .($l->pieza_nombre ? ' · '.$l->pieza_nombre : ''))->implode(', ');
            }
            $productosHoy = DB::table('detalle_venta as d')->join('ventas as v', 'v.id', '=', 'd.venta_id')
                ->join('productos as p', 'p.id', '=', 'd.producto_id')->where('v.estado', 'pagada')
                ->where('v.fecha', '>=', $hoy)->where('v.fecha', '<', $hoy->addDay())
                ->selectRaw('p.id, p.nombre, SUM(d.cantidad) as unidades, SUM(d.subtotal) as ingreso')
                ->groupBy('p.id', 'p.nombre')->orderByDesc('ingreso')->orderBy('p.nombre')->get();
            $costos = $this->costosPorProducto($productosHoy->pluck('id')->all());
            foreach ($productosHoy as $producto) {
                $producto->costo = $producto->unidades * ($costos[$producto->id] ?? 0);
                $producto->ganancia = (float) $producto->ingreso - $producto->costo;
            }
            $ganancia = $total - $productosHoy->sum('costo');
            $mayorGanancia = $productosHoy->sortByDesc('ganancia')->first();
            $indicadores = [
                ['Ventas del día', 'S/ '.number_format($total, 2), 'ventas', $ayer > 0 ? sprintf('%+.0f%% vs ayer', ($total - $ayer) * 100 / $ayer) : 'Sin ventas ayer para comparar', 'ingreso'],
                ['Margen bruto estimado', ($total > 0 ? round(100 * $ganancia / $total) : 0).'%', 'ventas', 'S/ '.number_format($ganancia, 2).' sobre costo estimado de insumos', 'margen'],
                ['Pedidos hoy', $operaciones, 'ventas', 'Ticket promedio S/ '.number_format($operaciones ? $total / $operaciones : 0, 2), 'pedidos'],
                ['Alertas stock', $stock->count(), 'inventario', $criticas.' en estado crítico', 'stock'],
            ];
        }
        return view('dashboard', compact('usuario', 'indicadores', 'insumos', 'productosHoy', 'semana', 'cajaAbierta', 'mayorGanancia', 'pedidos'));
    }

    private function resumenOperativo(Usuario $usuario, CarbonImmutable $ahora)
    {
        $esCocina = $usuario->puedePreparar();
        $hoy = $ahora->startOfDay();
        $tandas = DB::table('cocina_lineas as l')->join('cocina_tandas as t', 't.id', '=', 'l.tanda_id')
            ->join('pedidos_mesa as p', 'p.id', '=', 't.pedido_id')->where('p.estado', 'abierto')
            ->whereIn('t.estado', ['pendiente', 'preparando', 'listo'])
            ->select('t.id', 'p.mesa_id', 'p.mesa_nombre', 't.creado_en')
            ->selectRaw('SUM(l.cantidad - l.cancelada - l.iniciada) as pendientes, SUM(l.iniciada - l.preparada) as preparando, SUM(l.preparada - l.entregada) as listas')
            ->groupBy('t.id', 'p.mesa_id', 'p.mesa_nombre', 't.creado_en')->orderBy('t.creado_en')->orderBy('t.id')->get();
        $accion = $esCocina ? 'listo' : 'entregado';
        $unidadesHoy = (int) DB::table('cocina_eventos')->where('usuario_id', $usuario->id)->where('accion', $accion)
            ->where('fecha', '>=', $hoy)->where('fecha', '<', $hoy->addDay())->sum('cantidad');

        if ($esCocina) {
            $indicadores = [
                ['Por preparar', $tandas->sum('pendientes'), 'Unidades por iniciar', 'stock'],
                ['En preparación', $tandas->sum('preparando'), 'Unidades en curso', 'pedidos'],
                ['Listas para servir', $tandas->sum('listas'), 'Unidades disponibles para Atención', 'margen'],
                ['Mis unidades listas hoy', $unidadesHoy, 'Unidades que marcaste como listas', 'margen'],
            ];
            $prioridades = $tandas->filter(fn ($tanda) => $tanda->pendientes > 0 || $tanda->preparando > 0)->take(8);
        } else {
            $mesas = DB::table('mesas as m')->leftJoin('pedidos_mesa as p', 'p.mesa_abierta_id', '=', 'm.id')
                ->where('m.activo', 1)->orderBy('p.creado_en')->orderBy('m.nombre')
                ->get(['m.id', 'm.nombre', 'p.id as pedido_id', 'p.personas', 'p.creado_en']);
            $ocupadas = $mesas->whereNotNull('pedido_id');
            $unidadesListas = $tandas->groupBy('mesa_id')->map(fn ($lista) => $lista->sum('listas'));
            foreach ($ocupadas as $mesa) {
                $mesa->listas = (int) $unidadesListas->get($mesa->id, 0);
            }
            $indicadores = [
                ['Mesas libres', $mesas->count() - $ocupadas->count(), 'Mesas disponibles en el salón', 'margen'],
                ['Mesas ocupadas', $ocupadas->count(), 'Mesas con pedido abierto', 'pedidos'],
                ['Unidades por servir', $ocupadas->sum('listas'), 'Unidades listas en Cocina', 'stock'],
                ['Mis entregas hoy', $unidadesHoy, 'Unidades cuya entrega confirmaste', 'margen'],
            ];
            $prioridades = $ocupadas->sortByDesc('listas')->take(8);
        }

        return view('dashboard-operativo', compact('usuario', 'ahora', 'esCocina', 'indicadores', 'prioridades'));
    }

    private function costosPorProducto(array $productos): array
    {
        if (!$productos) {
            return [];
        }

        $simples = DB::table('receta_producto as r')->join('insumos as i', 'i.id', '=', 'r.insumo_id')
            ->whereIn('r.producto_id', $productos)->groupBy('r.producto_id')
            ->selectRaw('r.producto_id, SUM(r.cantidad * (1 + r.merma_pct / 100) * i.costo_unitario) AS costo');
        $piezas = DB::table('receta_pieza as r')->join('insumos as i', 'i.id', '=', 'r.insumo_id')
            ->whereIn('r.producto_id', $productos)->groupBy('r.producto_id', 'r.pieza')
            ->selectRaw('r.producto_id, SUM(r.cantidad * (1 + r.merma_pct / 100) * i.costo_unitario) AS costo');
        $combos = DB::table('combo_opcion_consumos as r')->join('insumos as i', 'i.id', '=', 'r.insumo_id')
            ->whereIn('r.producto_id', $productos)->groupBy('r.producto_id', 'r.opcion')
            ->selectRaw('r.producto_id, SUM(r.consumo * i.costo_unitario) AS costo');

        return DB::query()->fromSub($simples->unionAll($piezas)->unionAll($combos), 'opciones')
            ->groupBy('producto_id')->selectRaw('producto_id, ROUND(MAX(costo), 2) AS costo')->pluck('costo', 'producto_id')->all();
    }
}
