<?php

namespace App\Domain\Clientes;

use App\Domain\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Fidelizacion
{
    public function estado(object $cliente): array
    {
        $config = DB::table('fidelizacion_config')->where('id', 1)->first();
        $anterior = DB::table('beneficios_cliente as b')->join('ventas as v', 'v.id', '=', 'b.venta_id')
            ->where('b.cliente_id', $cliente->id)->where('v.estado', 'pagada')->max('b.venta_id') ?? 0;
        $totales = DB::table('ventas')->where('cliente_id', $cliente->id)->where('estado', 'pagada')
            ->where('id', '>', $anterior)->first([DB::raw('COUNT(*) as compras'), DB::raw('COALESCE(SUM(total), 0) AS monto')]);
        $disponible = $cliente->id != 1 && $cliente->activo && $cliente->tipo_documento === 'DNI'
            && preg_match('/\A[0-9]{8}\z/', $cliente->numero_documento ?? '') && $config
            && ($totales->compras >= $config->compras || $totales->monto >= $config->monto);

        return ['disponible' => (bool) $disponible, 'compras' => $totales->compras, 'monto' => $totales->monto, 'config' => $config];
    }

    public function calcular(int $clienteId, array $lineas, ?string $seleccion, bool $bloquear = false): array
    {
        $consulta = DB::table('clientes')->where('id', $clienteId);
        $cliente = ($bloquear ? $consulta->lockForUpdate() : $consulta)->first();
        if (!$cliente?->activo) {
            throw ValidationException::withMessages(['cliente_id' => 'El cliente no está disponible.']);
        }
        $subtotal = array_sum(array_map(fn ($linea) => Decimal::entero($linea['precio'], 2) * $linea['cantidad'], $lineas));
        if ($subtotal > 9999999999) {
            throw ValidationException::withMessages(['lineas' => 'El subtotal supera el importe permitido.']);
        }
        $beneficio = null;
        if ($seleccion !== null && $seleccion !== '') {
            $linea = $lineas[$seleccion] ?? null;
            $estado = $this->estado($cliente);
            if (!$linea || !$estado['disponible']) {
                throw ValidationException::withMessages(['beneficio' => 'El cliente o el plato elegido ya no cumple los requisitos del beneficio.']);
            }
            $porcentaje = $estado['config']->porcentaje;
            $descuento = intdiv(Decimal::entero($linea['precio'], 2) * Decimal::entero($porcentaje, 2) + 5000, 10000);
            $beneficio = [
                'producto_id' => $linea['producto_id'], 'pieza' => $linea['pieza'],
                'porcentaje' => $porcentaje, 'descuento' => Decimal::sql($descuento, 2),
            ];
        }

        return ['subtotal' => $subtotal, 'total' => $subtotal - ($descuento ?? 0), 'beneficio' => $beneficio];
    }
}
