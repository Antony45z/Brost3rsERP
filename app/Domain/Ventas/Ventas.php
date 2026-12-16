<?php

namespace App\Domain\Ventas;

use App\Domain\Caja\Caja;
use App\Domain\Clientes\Fidelizacion;
use App\Domain\Decimal;
use App\Domain\Fiscal\Comprobantes;
use App\Domain\Inventario\Kardex;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Ventas
{
    public function __construct(
        private CatalogoVenta $catalogo, private Caja $caja, private Fidelizacion $fidelizacion,
        private Kardex $kardex, private Comprobantes $comprobantes,
    ) {}

    public function directa(array $lineas, array $datos, Usuario $actor): int
    {
        return DB::transaction(function () use ($lineas, $datos, $actor) {
            $productos = $this->catalogo->bloquear();
            $huella = hash('sha256', json_encode([$lineas, $datos], JSON_THROW_ON_ERROR));
            $anterior = DB::table('ventas_solicitudes')->where('id', $datos['solicitud'])->lockForUpdate()->first();
            if ($anterior) {
                if ((int) $anterior->actor_id !== $actor->id || !hash_equals($anterior->huella, $huella) || !$anterior->venta_id) {
                    throw ValidationException::withMessages(['venta' => 'La solicitud ya fue utilizada. Abre una venta nueva.']);
                }

                return $anterior->venta_id;
            }
            $sesion = $this->caja->exigirAbierta();
            $id = $this->registrar($this->catalogo->nuevas($lineas, $productos), $datos, $actor, $sesion);
            DB::table('ventas_solicitudes')->insert([
                'id' => $datos['solicitud'], 'actor_id' => $actor->id, 'huella' => $huella, 'venta_id' => $id,
            ]);

            return $id;
        }, 3);
    }

    /** Comparte la transacción del pedido cuando la venta proviene de una mesa. */
    public function registrar(array $lineas, array $datos, Usuario $actor, object $sesion, ?int $pedido = null): int
    {
        $importes = $this->fidelizacion->calcular($datos['cliente_id'], $lineas, $datos['beneficio'] ?? null, true);
        $total = $importes['total'];
        $metodo = DB::table('metodos_pago')->where('codigo', $datos['metodo'])->where('activo', 1)->first();
        if (!$metodo || (isset($datos['esperado']) && Decimal::entero($datos['esperado'], 2) !== $total)) {
            throw ValidationException::withMessages(['metodo' => 'El importe o el método cambió. Revisa el cobro.']);
        }
        if ($metodo->codigo === 'efectivo' && Decimal::entero($datos['recibido'] ?? '0', 2) < $total) {
            throw ValidationException::withMessages(['recibido' => 'El efectivo recibido no cubre el total.']);
        }
        $fecha = now('America/Lima');
        $id = DB::table('ventas')->insertGetId([
            'cliente_id' => $datos['cliente_id'], 'usuario_id' => $actor->id, 'caja_sesion_id' => $sesion->id,
            'fecha' => $fecha, 'tipo' => $datos['tipo'] ?? 'local', 'estado_pedido' => $pedido ? 'entregado' : 'listo',
            'subtotal' => Decimal::sql($importes['subtotal'], 2), 'descuento' => Decimal::sql($importes['subtotal'] - $total, 2),
            'total' => Decimal::sql($total, 2), 'pedido_mesa_id' => $pedido,
        ]);
        $codigo = '#'.str_pad((string) $id, 4, '0', STR_PAD_LEFT);
        DB::table('ventas')->where('id', $id)->update(['codigo' => $codigo]);
        foreach ($lineas as $linea) {
            DB::table('detalle_venta')->insert([
                'venta_id' => $id, 'producto_id' => $linea['producto_id'], 'cantidad' => $linea['cantidad'],
                'precio_unitario' => $linea['precio'], 'pieza' => $linea['pieza'], 'pieza_nombre' => $linea['pieza_nombre'],
            ]);
        }
        foreach ($this->catalogo->consumos($lineas) as $insumo => $cantidad) {
            if ($cantidad > 0) {
                $this->kardex->registrar($insumo, 'salida', Decimal::sql($cantidad, 3), "Venta {$codigo}", $actor->id,
                    ['venta_id' => $id, 'pedido_mesa_id' => $pedido], historico: $pedido !== null);
            }
        }
        if ($importes['beneficio']) {
            DB::table('beneficios_cliente')->insert($importes['beneficio'] + ['cliente_id' => $datos['cliente_id'], 'venta_id' => $id]);
        }
        if ($total > 0) {
            $pago = DB::table('pagos')->insertGetId([
                'venta_id' => $id, 'metodo' => $metodo->codigo, 'monto' => Decimal::sql($total, 2), 'fecha' => $fecha,
                'referencia' => $datos['referencia'] ?? null,
            ]);
            if ($metodo->afecta_caja) {
                $this->caja->registrar($sesion->id, 'ingreso', $metodo->codigo, Decimal::sql($total, 2), "Venta {$codigo}", $actor, ['pago_id' => $pago]);
            }
        }

        $this->comprobantes->guardar($id, $lineas, $importes, $datos, $actor);

        return $id;
    }

    public function anular(int $id, Usuario $actor): void
    {
        DB::transaction(function () use ($id, $actor) {
            $this->catalogo->bloquear();
            $sesion = $this->caja->exigirAbierta();
            $venta = DB::table('ventas')->where('id', $id)->lockForUpdate()->first();
            abort_unless($venta, 404);
            abort_unless((int) $venta->caja_sesion_id === (int) $sesion->id && ($actor->esAdministrador() || $actor->id === (int) $venta->usuario_id), 403);
            if ($venta->estado === 'anulada') {
                return;
            }
            DB::table('clientes')->where('id', $venta->cliente_id)->lockForUpdate()->first();
            $documento = DB::table('documentos_fiscales')->where('venta_id', $id)->whereNull('original_id')->where('vigente', 1)->lockForUpdate()->first();
            if ($documento && $documento->estado !== '11' && !DB::table('documentos_fiscales')->where('original_id', $documento->id)->whereIn('estado', ['05', '07'])->exists()) {
                throw ValidationException::withMessages(['venta' => 'Gestiona la baja o la nota de crédito antes de anular esta venta.']);
            }
            $salidas = DB::table('movimientos_inventario')->where('venta_id', $id)->where('tipo', 'salida')->orderBy('insumo_id')->orderBy('id')->get();
            if ($salidas->isEmpty() && DB::table('detalle_venta')->where('venta_id', $id)->exists()) {
                throw ValidationException::withMessages(['venta' => 'No hay movimientos de consumo para devolver de forma segura. Revisa el Kardex histórico.']);
            }
            foreach ($salidas as $salida) {
                $this->kardex->registrar($salida->insumo_id, 'entrada', (string) $salida->cantidad,
                    "Anulación de venta {$venta->codigo}", $actor->id, ['venta_id' => $id], historico: true);
            }
            $ingresos = DB::table('movimientos_caja as m')->join('pagos as p', 'p.id', '=', 'm.pago_id')
                ->where('p.venta_id', $id)->where('m.tipo', 'ingreso')->get(['m.*']);
            foreach ($ingresos as $ingreso) {
                $this->caja->registrar($sesion->id, 'egreso', $ingreso->metodo, $ingreso->monto,
                    "Anulación de venta {$venta->codigo}", $actor, ['pago_id' => $ingreso->pago_id]);
            }
            DB::table('ventas')->where('id', $id)->update(['estado' => 'anulada', 'usuario_anulacion_id' => $actor->id]);
            DB::table('comprobantes')->where('venta_id', $id)->update(['estado' => 'anulado']);
        }, 3);
    }
}
