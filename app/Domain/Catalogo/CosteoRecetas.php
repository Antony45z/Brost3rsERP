<?php

namespace App\Domain\Catalogo;

use App\Domain\Decimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CosteoRecetas
{
    public function filas(): Collection
    {
        $productos = DB::table('productos as p')->join('categorias as c', 'c.id', '=', 'p.categoria_id')
            ->orderBy('p.nombre')->get(['p.id', 'p.nombre', 'p.precio', 'p.emoji', 'p.disponible', 'p.tipo_producto',
                'p.requiere_pieza', 'p.categoria_id', 'c.nombre as categoria']);
        $insumos = DB::table('insumos')->get(['id', 'nombre', 'activo', 'stock', 'reservado', 'costo_unitario'])->keyBy('id');
        $opciones = DB::table('producto_opciones')->where('activo', 1)->orderBy('nombre')->get()->groupBy('producto_id');
        $simples = DB::table('receta_producto')->get()->groupBy('producto_id');
        $variantes = DB::table('receta_pieza')->get()->groupBy(['producto_id', 'pieza']);
        $combos = DB::table('combo_opcion_consumos')->get()->groupBy(['producto_id', 'opcion']);

        return $productos->map(function ($producto) use ($insumos, $opciones, $simples, $variantes, $combos) {
            $alternativas = $producto->requiere_pieza
                ? $opciones->get($producto->id, collect())->pluck('nombre', 'codigo')
                : collect(['' => '']);
            $producto->opciones = $alternativas->map(function ($nombre, $codigo) use ($producto, $insumos, $simples, $variantes, $combos) {
                $filas = match (true) {
                    $producto->tipo_producto === 'combo' => $combos->get($producto->id)?->get($codigo),
                    (bool) $producto->requiere_pieza => $variantes->get($producto->id)?->get($codigo),
                    default => $simples->get($producto->id),
                };
                if (!$filas || $filas->isEmpty()) {
                    return null;
                }

                $cantidad = 0;
                $costo = 0;
                $limitante = null;
                $porciones = PHP_INT_MAX;
                foreach ($filas as $fila) {
                    $insumo = $insumos->get($fila->insumo_id);
                    $unitario = isset($fila->consumo) ? Decimal::entero($fila->consumo, 7)
                        : Decimal::entero($fila->cantidad, 3) * (10000 + Decimal::entero($fila->merma_pct, 2));
                    $cantidad++;
                    $costo += ($unitario / 10000000) * (float) $insumo->costo_unitario;
                    $saldo = $insumo->activo ? Decimal::entero($insumo->stock, 3) - Decimal::entero($insumo->reservado, 3) : 0;
                    $capacidad = $insumo->activo && $unitario > 0 ? intdiv(max(0, $saldo) * 10000 + 4999, $unitario) : 0;
                    if ($capacidad < $porciones) {
                        $porciones = $capacidad;
                        $limitante = $insumo->nombre;
                    }
                }

                return ['nombre' => $nombre, 'cantidad' => $cantidad, 'costo' => $costo, 'porciones' => $porciones, 'limitante' => $limitante];
            })->filter()->values();
            $producto->tieneReceta = $producto->opciones->isNotEmpty();
            $costo = $producto->opciones->max('costo');
            $producto->margen = $costo !== null && $producto->precio > 0 ? round(100 * ($producto->precio - $costo) / $producto->precio, 1) : null;

            return $producto;
        });
    }
}
