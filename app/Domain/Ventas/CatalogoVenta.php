<?php

namespace App\Domain\Ventas;

use App\Domain\Decimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CatalogoVenta
{
    public function bloquear(): Collection
    {
        return DB::table('productos')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function opcionesPos(): Builder
    {
        return DB::table('productos as p')->leftJoin('producto_opciones as o', function ($join) {
            $join->on('p.id', '=', 'o.producto_id')->where('p.requiere_pieza', 1)->where('o.activo', 1);
        })->join('categorias as c', 'c.id', '=', 'p.categoria_id')->where('p.disponible', 1)
            ->orderBy('p.nombre')->orderBy('o.nombre')->select([
                'p.id', 'p.nombre', 'p.precio', 'p.emoji', 'p.imagen_url', 'p.categoria_id', 'p.requiere_pieza', 'c.nombre as categoria',
                DB::raw("COALESCE(o.codigo, '') AS pieza"), 'o.nombre as pieza_nombre',
            ]);
    }

    /** Fotografía de disponibilidad. La venta vuelve a validar los consumos dentro de su transacción. */
    public function paraVentaDirecta(?array $ids = null): Collection
    {
        $opciones = $this->opcionesPos()->when($ids !== null, fn ($q) => $q->whereIn('p.id', $ids))->get();
        $productos = DB::table('productos')->whereIn('id', $opciones->pluck('id')->unique())->get()->keyBy('id');
        $insumos = DB::table('insumos')->get(['id', 'nombre', 'stock', 'reservado', 'activo', 'indivisible'])->keyBy('id');

        return $opciones->map(function ($opcion) use ($productos, $insumos) {
            $opcion->receta = [];
            $opcion->motivo = null;
            if ($opcion->requiere_pieza && $opcion->pieza === '') {
                $opcion->motivo = 'Faltan opciones activas';

                return $opcion;
            }

            try {
                $linea = $this->nueva(['producto_id' => $opcion->id, 'pieza' => $opcion->pieza, 'cantidad' => 1], $productos);
            } catch (ValidationException $error) {
                $opcion->motivo = $error->validator->errors()->first();

                return $opcion;
            }

            foreach ($this->consumoLinea($linea) as $id => $cantidad) {
                $insumo = $insumos->get($id);
                $saldo = $insumo?->activo ? Decimal::entero($insumo->stock, 3) - Decimal::entero($insumo->reservado, 3) : 0;
                if ($saldo < $cantidad || !$insumo?->activo || ($insumo->indivisible && $cantidad % 1000 !== 0)) {
                    $opcion->motivo = $insumo?->nombre
                        ? "Insumo insuficiente o no disponible: {$insumo->nombre}"
                        : 'Insumo no disponible para esta opción';

                    return $opcion;
                }
                $opcion->receta[$id] = ['unitario' => $linea['receta'][$id], 'saldo' => $saldo, 'nombre' => $insumo->nombre];
            }

            return $opcion;
        });
    }

    public function clave(int $producto, string $pieza): string
    {
        return $producto.':'.$pieza;
    }

    public function nuevas(array $solicitadas, Collection $catalogo): array
    {
        return array_map(fn ($linea) => $this->nueva($linea, $catalogo), $solicitadas);
    }

    public function nueva(array $linea, Collection $catalogo): array
    {
        $id = $linea['producto_id'];
        $pieza = $linea['pieza'];
        $producto = $catalogo->get($id);
        if (!$producto || !$producto->disponible || ((bool) $producto->requiere_pieza !== ($pieza !== ''))) {
            throw ValidationException::withMessages(['lineas' => 'Un producto o una opción ya no está disponible.']);
        }
        $opcion = $pieza === '' ? null : DB::table('producto_opciones')->where('producto_id', $id)
            ->where('activo', 1)->where('codigo', $pieza)->first();
        if ($pieza !== '' && !$opcion) {
            throw ValidationException::withMessages(['lineas' => 'Selecciona una opción vigente del producto.']);
        }

        if ($producto->tipo_producto === 'combo') {
            $invalidos = DB::table('combo_producto as c')->join('productos as p', 'p.id', '=', 'c.componente_id')
                ->where('c.producto_id', $id)->where(fn ($q) => $q->where('p.disponible', 0)->orWhere('p.tipo_producto', '<>', 'simple'))->exists();
            if ($invalidos) {
                throw ValidationException::withMessages(['lineas' => "El combo {$producto->nombre} tiene componentes pausados."]);
            }
            $receta = DB::table('combo_opcion_consumos')->where('producto_id', $id)->where('opcion', $pieza)
                ->pluck('consumo', 'insumo_id')->map(fn ($valor) => Decimal::entero($valor, 7))->all();
        } else {
            $filas = DB::table($pieza === '' ? 'receta_producto' : 'receta_pieza')->where('producto_id', $id);
            if ($pieza !== '') {
                $filas->where('pieza', $pieza);
            }
            $receta = $filas->get()->mapWithKeys(fn ($fila) => [
                $fila->insumo_id => Decimal::entero($fila->cantidad, 3) * (10000 + Decimal::entero($fila->merma_pct, 2)),
            ])->all();
        }
        if (!$receta) {
            throw ValidationException::withMessages(['lineas' => "Falta configurar la receta de {$producto->nombre}."]);
        }

        return $linea + [
            'nombre' => $producto->nombre, 'pieza_nombre' => $opcion->nombre ?? '',
            'precio' => $producto->precio, 'receta' => $receta,
        ];
    }

    public function consumoLinea(array $linea): array
    {
        return array_map(fn (int $unitario) => intdiv($unitario * $linea['cantidad'] + 5000, 10000), $linea['receta']);
    }

    public function consumos(array $lineas): array
    {
        $totales = [];
        foreach ($lineas as $linea) {
            foreach ($this->consumoLinea($linea) as $id => $cantidad) {
                $totales[$id] = ($totales[$id] ?? 0) + $cantidad;
            }
        }
        ksort($totales, SORT_NUMERIC);

        return $totales;
    }
}
