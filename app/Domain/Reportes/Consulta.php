<?php

namespace App\Domain\Reportes;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class Consulta
{
    /** Las expresiones SQL de reportes están en el servidor. Los valores externos solo se usan como parámetros. */
    public const AREAS = [
        'ventas' => ['Ventas', ['dia', 'mes', 'vendedor', 'modalidad'], ['total', 'operaciones', 'promedio']],
        'productos' => ['Productos vendidos', ['producto', 'dia', 'mes', 'vendedor'], ['unidades', 'importe_bruto', 'costo_estimado', 'unidades_con_receta']],
        'compras' => ['Compras', ['dia', 'mes', 'proveedor', 'estado'], ['previsto', 'vigente', 'operaciones']],
        'pagos_compra' => ['Pagos de compras', ['dia', 'mes', 'proveedor', 'metodo'], ['egreso', 'reembolsos', 'neto']],
        'inventario' => ['Inventario actual', ['insumo', 'categoria', 'unidad'], ['stock', 'disponible', 'reservado', 'valor']],
        'mermas' => ['Mermas', ['dia', 'mes', 'insumo', 'unidad'], ['cantidad', 'costo_estimado', 'operaciones']],
        'mesas' => ['Mesas', ['mesa', 'dia', 'mes', 'estado'], ['pedidos', 'personas', 'total']],
        'caja' => ['Caja', ['dia', 'mes', 'metodo'], ['ingresos', 'egresos', 'neto']],
    ];
    public const ETIQUETAS = [
        'dia' => 'Día', 'mes' => 'Mes', 'vendedor' => 'Vendedor', 'modalidad' => 'Modalidad', 'total' => 'Total (S/)',
        'operaciones' => 'Operaciones', 'promedio' => 'Promedio (S/)', 'producto' => 'Producto', 'unidades' => 'Unidades',
        'importe_bruto' => 'Importe bruto (S/)', 'costo_estimado' => 'Costo estimado (S/)', 'unidades_con_receta' => 'Unidades con receta',
        'proveedor' => 'Proveedor', 'estado' => 'Estado', 'previsto' => 'Previsto (S/)', 'vigente' => 'Vigente (S/)',
        'metodo' => 'Método', 'egreso' => 'Pagado (S/)', 'reembolsos' => 'Reembolsado (S/)', 'neto' => 'Neto (S/)',
        'insumo' => 'Insumo', 'categoria' => 'Categoría', 'unidad' => 'Unidad', 'stock' => 'Stock', 'disponible' => 'Disponible',
        'reservado' => 'Reservado', 'valor' => 'Valor (S/)', 'cantidad' => 'Cantidad', 'mesa' => 'Mesa', 'pedidos' => 'Pedidos',
        'personas' => 'Personas', 'ingresos' => 'Ingresos (S/)', 'egresos' => 'Egresos (S/)',
    ];

    public function ejecutar(array $plan): array
    {
        $validado = Validator::make($plan, [
            'area' => ['required', Rule::in(array_keys(self::AREAS))],
            'agrupar' => ['present', 'array', 'max:2'], 'agrupar.*' => ['required', 'string', 'distinct'],
            'indicadores' => ['required', 'array', 'min:1', 'max:4'], 'indicadores.*' => ['required', 'string', 'distinct'],
            'inicio' => ['nullable', 'date_format:Y-m-d'], 'fin' => ['nullable', 'date_format:Y-m-d'],
            'producto' => ['nullable', 'string', 'max:120'], 'insumo' => ['nullable', 'string', 'max:120'],
            'proveedor' => ['nullable', 'string', 'max:150'], 'mesa' => ['nullable', 'string', 'max:50'],
            'bajo_minimo' => ['nullable', 'boolean'], 'orden' => ['nullable', 'string', 'max:30'],
            'direccion' => ['nullable', Rule::in(['asc', 'desc'])], 'limite' => ['nullable', 'integer', 'between:1,100'],
        ])->validate();
        $area = $validado['area'];
        [$titulo, $dimensionesPermitidas, $metricasPermitidas] = self::AREAS[$area];
        $dimensiones = array_values($validado['agrupar']);
        $metricas = array_values($validado['indicadores']);
        if (array_diff($dimensiones, $dimensionesPermitidas) || array_diff($metricas, $metricasPermitidas)) {
            $this->error('Esa combinación de indicadores o agrupaciones no está disponible.');
        }
        if (in_array($area, ['inventario', 'mermas'], true) && array_intersect($metricas, ['stock', 'disponible', 'reservado', 'cantidad'])
            && !array_intersect($dimensiones, ['insumo', 'unidad'])) {
            if (count($dimensiones) >= 2) {
                $this->error('Agrupa también por insumo o unidad para comparar cantidades del inventario.');
            }
            $dimensiones[] = 'unidad';
        }
        $filtros = array_filter(array_intersect_key($validado, array_flip(['producto', 'insumo', 'proveedor', 'mesa', 'bajo_minimo'])));
        $atributos = match ($area) {
            'ventas' => ['producto' => 'producto'],
            'productos' => ['producto' => 'p.nombre'],
            'compras', 'pagos_compra' => ['proveedor' => 'p.razon_social'],
            'inventario' => ['insumo' => 'i.nombre', 'bajo_minimo' => 'stock'],
            'mermas' => ['insumo' => 'i.nombre'],
            'mesas' => ['mesa' => 'p.mesa_nombre'],
            default => [],
        };
        if (array_diff_key($filtros, $atributos)) {
            $this->error('Ese filtro no está disponible para el área seleccionada.');
        }
        [$consulta, $campoFecha, $campos, $calculos] = $this->origen($area, $metricas);
        foreach ($filtros as $filtro => $valor) {
            if ($filtro === 'bajo_minimo') {
                $consulta->whereRaw('i.stock - i.reservado < i.stock_minimo');
            } elseif ($area === 'ventas') {
                $consulta->whereExists(function (Builder $q) use ($valor) {
                    $q->selectRaw('1')->from('detalle_venta as l')->join('productos as p', 'l.producto_id', '=', 'p.id')
                        ->whereColumn('l.venta_id', 'v.id')->whereRaw('LOWER(p.nombre) LIKE LOWER(?)', ['%'.$valor.'%']);
                });
            } else {
                $consulta->whereRaw('LOWER('.$atributos[$filtro].') LIKE LOWER(?)', ['%'.$valor.'%']);
            }
        }
        $hoy = CarbonImmutable::now('America/Lima')->startOfDay();
        $inicio = isset($validado['inicio']) ? CarbonImmutable::parse($validado['inicio'], 'America/Lima') : $hoy->subMonthsNoOverflow(3);
        $fin = isset($validado['fin']) ? CarbonImmutable::parse($validado['fin'], 'America/Lima') : $hoy;
        if ($inicio > $fin || $inicio->diffInDays($fin) > 1096) {
            $this->error('Revisa las fechas. El reporte admite períodos de hasta tres años.');
        }
        if ($campoFecha) {
            $consulta->where($campoFecha, '>=', $inicio->toDateString())->where($campoFecha, '<', $fin->addDay()->toDateString());
            $campos += ['dia' => "DATE({$campoFecha})", 'mes' => "DATE_FORMAT({$campoFecha}, '%Y-%m')"];
        }
        foreach ($dimensiones as $dimension) {
            $consulta->selectRaw($campos[$dimension].' AS '.$dimension)->groupByRaw($campos[$dimension]);
        }
        foreach ($metricas as $metrica) {
            $consulta->selectRaw($calculos[$metrica].' AS '.$metrica);
        }
        $columnas = array_merge($dimensiones, $metricas);
        $orden = $validado['orden'] ?? $metricas[0];
        if (!in_array($orden, $columnas, true)) {
            $this->error('El orden debe usar una columna del reporte.');
        }
        $filas = $consulta->orderBy($orden, $validado['direccion'] ?? 'desc')->limit($validado['limite'] ?? 50)->get()
            ->map(fn ($fila) => (array) $fila)->all();
        $periodo = $campoFecha ? $inicio->toDateString().' a '.$fin->toDateString() : 'Existencias actuales';
        $leyenda = in_array('costo_estimado', $metricas, true) ? 'Los costos se estiman con los valores actuales del inventario y las recetas disponibles.' : null;

        return compact('titulo', 'columnas', 'filas', 'periodo', 'leyenda', 'metricas');
    }

    private function origen(string $area, array $metricas): array
    {
        $vendedor = "CONCAT('Usuario #', COALESCE(v.usuario_id, 0), CASE WHEN u.nombre IS NULL THEN '' ELSE CONCAT(' · ', u.nombre) END)";
        if ($area === 'ventas' || $area === 'productos') {
            $consulta = DB::table('ventas as v')->leftJoin('usuarios as u', 'u.id', '=', 'v.usuario_id')->where('v.estado', 'pagada');
            if ($area === 'ventas') {
                return [$consulta, 'v.fecha', ['vendedor' => $vendedor, 'modalidad' => 'v.tipo'],
                    ['total' => 'COALESCE(SUM(v.total),0)', 'operaciones' => 'COUNT(*)', 'promedio' => 'ROUND(AVG(v.total),2)']];
            }
            $consulta->join('detalle_venta as d', 'd.venta_id', '=', 'v.id')->join('productos as p', 'p.id', '=', 'd.producto_id');
            if (array_intersect($metricas, ['costo_estimado', 'unidades_con_receta'])) {
                $consulta->leftJoinSub($this->costos(), 'r', fn ($j) => $j->on('r.producto_id', '=', 'd.producto_id')->on('r.pieza', '=', 'd.pieza'));
            }
            return [$consulta, 'v.fecha', ['producto' => 'p.nombre', 'vendedor' => $vendedor], [
                'unidades' => 'COALESCE(SUM(d.cantidad),0)', 'importe_bruto' => 'COALESCE(SUM(d.subtotal),0)',
                'costo_estimado' => 'ROUND(SUM(r.costo * d.cantidad),2)', 'unidades_con_receta' => 'COALESCE(SUM(CASE WHEN r.costo IS NULL THEN 0 ELSE d.cantidad END),0)',
            ]];
        }
        return match ($area) {
            'compras' => [
                DB::table('compras as c')->join('proveedores as p', 'p.id', '=', 'c.proveedor_id')
                    ->leftJoinSub(DB::table('devoluciones_compra')->selectRaw('compra_id, SUM(total) AS total')->groupBy('compra_id'), 'd', 'd.compra_id', '=', 'c.id')
                    ->where('c.estado', '<>', 'pendiente'),
                'c.fecha', ['proveedor' => 'p.razon_social', 'estado' => 'c.estado'],
                ['previsto' => 'COALESCE(SUM(c.total),0)', 'vigente' => "COALESCE(SUM(CASE WHEN c.estado='anulada' THEN 0 ELSE GREATEST(0,c.total-c.importe_cancelado-COALESCE(d.total,0)) END),0)", 'operaciones' => 'COUNT(*)'],
            ],
            'pagos_compra' => [
                DB::table('pagos_compra as g')->join('compras as c', 'c.id', '=', 'g.compra_id')->join('proveedores as p', 'p.id', '=', 'c.proveedor_id'),
                'g.fecha', ['proveedor' => 'p.razon_social', 'metodo' => 'g.metodo'],
                ['egreso' => "COALESCE(SUM(CASE WHEN g.tipo='pago' THEN g.monto ELSE 0 END),0)", 'reembolsos' => "COALESCE(SUM(CASE WHEN g.tipo='reembolso' THEN g.monto ELSE 0 END),0)",
                    'neto' => "COALESCE(SUM(CASE WHEN g.tipo='pago' THEN g.monto ELSE -g.monto END),0)"],
            ],
            'inventario' => [
                DB::table('insumos as i')->leftJoin('categorias_insumo as c', 'c.id', '=', 'i.categoria_insumo_id')
                    ->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')->where('i.activo', 1),
                null, ['insumo' => 'i.nombre', 'categoria' => "COALESCE(c.nombre, 'Sin categoría')", 'unidad' => 'u.abreviatura'],
                ['stock' => 'SUM(i.stock)', 'disponible' => 'SUM(i.stock-i.reservado)', 'reservado' => 'SUM(i.reservado)', 'valor' => 'ROUND(SUM(i.stock*i.costo_unitario),2)'],
            ],
            'mermas' => [
                DB::table('movimientos_inventario as m')->join('insumos as i', 'i.id', '=', 'm.insumo_id')
                    ->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')->where('m.tipo', 'merma'),
                'm.fecha', ['insumo' => 'i.nombre', 'unidad' => 'u.abreviatura'],
                ['cantidad' => 'COALESCE(SUM(m.cantidad),0)', 'costo_estimado' => 'ROUND(COALESCE(SUM(m.cantidad*i.costo_unitario),0),2)', 'operaciones' => 'COUNT(*)'],
            ],
            'mesas' => [
                DB::table('pedidos_mesa as p')->leftJoin('ventas as v', 'v.id', '=', 'p.venta_id'),
                'p.creado_en', ['mesa' => 'p.mesa_nombre', 'estado' => 'p.estado'],
                ['pedidos' => 'COUNT(*)', 'personas' => 'SUM(p.personas)', 'total' => "COALESCE(SUM(CASE WHEN v.estado='pagada' THEN v.total ELSE 0 END),0)"],
            ],
            'caja' => [
                DB::table('movimientos_caja as m'), 'm.fecha', ['metodo' => 'm.metodo'],
                ['ingresos' => "COALESCE(SUM(CASE WHEN m.tipo='ingreso' THEN m.monto ELSE 0 END),0)", 'egresos' => "COALESCE(SUM(CASE WHEN m.tipo='egreso' THEN m.monto ELSE 0 END),0)",
                    'neto' => "COALESCE(SUM(CASE WHEN m.tipo='ingreso' THEN m.monto ELSE -m.monto END),0)"],
            ],
        };
    }

    private function costos(): Builder
    {
        $base = DB::table('receta_producto as r')->join('insumos as i', 'i.id', '=', 'r.insumo_id')
            ->selectRaw("r.producto_id, '' AS pieza, SUM(r.cantidad*(1+r.merma_pct/100)*i.costo_unitario) AS costo")->groupBy('r.producto_id');
        $piezas = DB::table('receta_pieza as r')->join('insumos as i', 'i.id', '=', 'r.insumo_id')
            ->selectRaw('r.producto_id, r.pieza, SUM(r.cantidad*(1+r.merma_pct/100)*i.costo_unitario) AS costo')->groupBy('r.producto_id', 'r.pieza');
        $combos = DB::table('combo_opcion_consumos as r')->join('insumos as i', 'i.id', '=', 'r.insumo_id')
            ->selectRaw('r.producto_id, r.opcion AS pieza, SUM(r.consumo*i.costo_unitario) AS costo')->groupBy('r.producto_id', 'r.opcion');

        return $base->unionAll($piezas)->unionAll($combos);
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['reporte' => $mensaje]);
    }
}
