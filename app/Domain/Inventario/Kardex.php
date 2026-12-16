<?php

namespace App\Domain\Inventario;

use App\Domain\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Kardex
{
    public function registrar(int $insumoId, string $tipo, string $cantidad, string $motivo, int $actor, array $origen = [], bool $historico = false): void
    {
        DB::transaction(function () use ($insumoId, $tipo, $cantidad, $motivo, $actor, $origen, $historico) {
            $insumo = DB::table('insumos')->where('id', $insumoId)->lockForUpdate()->first();
            if (!$insumo || (!$insumo->activo && !$historico)) {
                throw ValidationException::withMessages(['cantidad' => 'Selecciona un insumo activo.']);
            }
            $unidades = Decimal::entero($cantidad, 3);
            if (!in_array($tipo, ['entrada', 'salida', 'merma', 'ajuste'], true)
                || $unidades === 0 || ($tipo !== 'ajuste' && $unidades < 0)) {
                throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser positiva, excepto en un ajuste firmado.']);
            }
            if ($insumo->indivisible && $unidades % 1000 !== 0) {
                throw ValidationException::withMessages(['cantidad' => 'Este insumo se mueve en unidades enteras.']);
            }
            $delta = in_array($tipo, ['entrada', 'ajuste'], true) ? $unidades : -$unidades;
            $stock = Decimal::entero($insumo->stock, 3) + $delta;
            if ($stock < Decimal::entero($insumo->reservado, 3) || $stock > 999999999999) {
                throw ValidationException::withMessages(['cantidad' => 'El movimiento supera el saldo disponible o el máximo de stock.']);
            }
            $resultado = Decimal::sql($stock, 3);
            DB::table('movimientos_inventario')->insert([
                'insumo_id' => $insumoId, 'tipo' => $tipo, 'cantidad' => Decimal::sql($unidades, 3),
                'stock_resultante' => $resultado, 'motivo' => $motivo, 'usuario_id' => $actor,
                'fecha' => now('America/Lima'),
            ] + $origen);
            DB::table('insumos')->where('id', $insumoId)->update(['stock' => $resultado]);
        }, 3);
    }

    /** Ajusta reservas bajo la transacción del pedido. Los valores están en milésimas. */
    public function reservas(array $anteriores, array $nuevas): void
    {
        $insumos = DB::table('insumos')->whereIn('id', array_keys($anteriores + $nuevas))->orderBy('id')->lockForUpdate()->get();
        foreach ($insumos as $insumo) {
            $anterior = $anteriores[$insumo->id] ?? 0;
            $nuevo = $nuevas[$insumo->id] ?? 0;
            $reservado = Decimal::entero($insumo->reservado, 3);
            $total = $reservado - $anterior + $nuevo;
            if ($anterior > $reservado || $total > Decimal::entero($insumo->stock, 3)
                || (!$insumo->activo && $nuevo > $anterior) || ($insumo->indivisible && $nuevo % 1000 !== 0)) {
                throw ValidationException::withMessages(['lineas' => "Revisa las reservas, disponibilidad y unidad de {$insumo->nombre}."]);
            }
            DB::table('insumos')->where('id', $insumo->id)->update(['reservado' => Decimal::sql($total, 3)]);
        }
    }
}
