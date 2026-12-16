<?php

namespace App\Domain\Mesas;

use App\Domain\Ventas\CatalogoVenta;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Cocina
{
    public const ESTADOS = ['pendiente' => 'Pendiente', 'preparando' => 'En preparación', 'listo' => 'Listo para servir', 'entregado' => 'Entregado', 'cancelado' => 'Cancelado'];

    public function agregar(int $pedido, int $version, array $lineas, Usuario $actor): void
    {
        if ($lineas === []) {
            return;
        }
        $fecha = now('America/Lima');
        $tanda = DB::table('cocina_tandas')->insertGetId([
            'pedido_id' => $pedido, 'version_pedido' => $version, 'creado_en' => $fecha, 'actualizado_en' => $fecha,
        ]);
        foreach ($lineas as $linea) {
            $id = DB::table('cocina_lineas')->insertGetId([
                'tanda_id' => $tanda, 'producto_id' => $linea['producto_id'], 'pieza' => $linea['pieza'],
                'nombre' => $linea['nombre'], 'cantidad' => $linea['cantidad'], 'pieza_nombre' => $linea['pieza_nombre'],
            ]);
            $this->evento($tanda, 'agregado', $actor, $id, $linea['cantidad'], $linea['nombre']);
        }
    }

    public function registrar(int $tandaId, int $version, int $lineaId, string $accion, int $cantidad, bool $conforme, Usuario $actor): void
    {
        abort_unless($accion === 'entregado' ? $actor->puedeAtenderMesas() : $actor->puedePreparar(), 403);
        DB::transaction(function () use ($tandaId, $version, $lineaId, $accion, $cantidad, $conforme, $actor) {
            $inicial = DB::table('cocina_tandas')->where('id', $tandaId)->first();
            abort_unless($inicial, 404);
            $pedido = DB::table('pedidos_mesa')->where('id', $inicial->pedido_id)->lockForUpdate()->first();
            $tanda = DB::table('cocina_tandas')->where('id', $tandaId)->lockForUpdate()->first();
            if ($pedido->estado !== 'abierto' || (int) $tanda->version !== $version) {
                $this->error('El pedido o la tanda cambió. Actualiza la pantalla.');
            }
            $linea = DB::table('cocina_lineas')->where('tanda_id', $tandaId)->where('id', $lineaId)->lockForUpdate()->first();
            abort_unless($linea, 404);
            [$campo, $hora, $disponible] = match ($accion) {
                'preparando' => ['iniciada', 'iniciado_en', $linea->cantidad - $linea->cancelada - $linea->iniciada],
                'listo' => ['preparada', 'listo_en', $linea->iniciada - $linea->preparada],
                'entregado' => ['entregada', 'entregado_en', $linea->preparada - $linea->entregada],
            };
            if ($cantidad > $disponible || ($accion === 'entregado' && !$conforme)) {
                $this->error('Revisa la cantidad disponible y confirma la entrega satisfactoria al marcar Entregado.');
            }
            DB::table('cocina_lineas')->where('id', $lineaId)->increment($campo, $cantidad);
            $detalle = $linea->nombre.($accion === 'entregado' ? ' · Entrega satisfactoria confirmada' : '');
            $this->evento($tandaId, $accion, $actor, $lineaId, $cantidad, $detalle);
            DB::table('cocina_tandas')->where('id', $tandaId)->update([
                $hora => now('America/Lima'), 'responsable_id' => $actor->id, 'responsable_nombre' => $actor->nombre,
            ]);
            $this->recalcular($tandaId);
            PedidoMesa::evento($pedido->id, $pedido->version, 'cocina_'.$accion, $actor, ['tanda' => $tandaId, 'cantidad' => $cantidad]);
        }, 3);
    }

    public function retirar(int $pedido, array $plato, int $cantidad, bool $preparado, string $motivo, Usuario $actor): void
    {
        $afectadas = [];
        for ($etapa = 0; $etapa < 4 && $cantidad > 0; $etapa++) {
            $lineas = $this->lineasPedido($pedido)->where('l.producto_id', $plato['producto_id'])->where('l.pieza', $plato['pieza'])
                ->orderByDesc('l.tanda_id')->orderByDesc('l.id')->lockForUpdate()->get(['l.*']);
            foreach ($lineas as $linea) {
                $disponible = match ($etapa) {
                    0 => $linea->cantidad - $linea->cancelada - $linea->iniciada,
                    1 => $linea->iniciada - $linea->preparada,
                    2 => $linea->preparada - $linea->entregada,
                    3 => $linea->entregada,
                };
                if ($disponible < 1) {
                    continue;
                }
                if ($etapa > 0 && !$preparado) {
                    $this->error('Cocina ya inició esos platos. Indica que hubo preparación para registrar la merma.');
                }
                $retirada = min($disponible, $cantidad);
                DB::table('cocina_lineas')->where('id', $linea->id)->update([
                    'cancelada' => $linea->cancelada + $retirada,
                    'iniciada' => $linea->iniciada - ($etapa >= 1 ? $retirada : 0),
                    'preparada' => $linea->preparada - ($etapa >= 2 ? $retirada : 0),
                    'entregada' => $linea->entregada - ($etapa === 3 ? $retirada : 0),
                ]);
                $this->evento($linea->tanda_id, 'reduccion', $actor, $linea->id, $retirada, $motivo);
                $afectadas[$linea->tanda_id] = true;
                $cantidad -= $retirada;
                if (!$cantidad) {
                    break;
                }
            }
        }
        if ($cantidad !== 0) {
            $this->error('Las cantidades de Cocina no coinciden con el pedido.');
        }
        foreach (array_keys($afectadas) as $tanda) {
            $this->recalcular($tanda);
        }
    }

    public function entrega(int $pedido, array $lineas, CatalogoVenta $catalogo): array
    {
        return $this->entregas([$pedido => $lineas], $catalogo)[$pedido];
    }

    public function entregas(array $lineasPorPedido, CatalogoVenta $catalogo): array
    {
        if ($lineasPorPedido === []) {
            return [];
        }
        $cantidades = [];
        $cocina = DB::table('cocina_lineas as l')->join('cocina_tandas as t', 't.id', '=', 'l.tanda_id')
            ->whereIn('t.pedido_id', array_keys($lineasPorPedido))
            ->get(['t.pedido_id', 'l.producto_id', 'l.pieza', 'l.cantidad', 'l.cancelada', 'l.entregada']);
        foreach ($cocina as $linea) {
            $clave = $catalogo->clave($linea->producto_id, $linea->pieza);
            $activa = $linea->cantidad - $linea->cancelada;
            if ($activa > 0) {
                $cantidades[$linea->pedido_id][$clave] ??= ['vigentes' => 0, 'entregadas' => 0];
                $cantidades[$linea->pedido_id][$clave]['vigentes'] += $activa;
                $cantidades[$linea->pedido_id][$clave]['entregadas'] += $linea->entregada;
            }
        }

        $entregas = [];
        foreach ($lineasPorPedido as $pedido => $lineas) {
            $entregas[$pedido] = $this->resumirEntrega($lineas, $cantidades[$pedido] ?? []);
        }
        return $entregas;
    }

    private function resumirEntrega(array $lineas, array $cantidades): array
    {
        $pendientes = $total = 0;
        $coincide = count($cantidades) === count($lineas);
        foreach ($lineas as $clave => $linea) {
            $cantidad = $cantidades[$clave] ?? ['vigentes' => 0, 'entregadas' => 0];
            $coincide = $coincide && $cantidad['vigentes'] === $linea['cantidad'];
            $total += $linea['cantidad'];
            $pendientes += max(0, $linea['cantidad'] - $cantidad['entregadas']);
        }

        return ['completa' => $coincide && $total > 0 && $pendientes === 0, 'faltantes' => $pendientes, 'coincide' => $coincide];
    }

    private function lineasPedido(int $pedido)
    {
        return DB::table('cocina_lineas as l')->join('cocina_tandas as t', 't.id', '=', 'l.tanda_id')->where('t.pedido_id', $pedido);
    }

    private function recalcular(int $tanda): void
    {
        $resumen = DB::table('cocina_lineas')->where('tanda_id', $tanda)->selectRaw(
            'SUM(cantidad - cancelada) AS vigente, SUM(iniciada) AS iniciada, SUM(preparada) AS preparada, SUM(entregada) AS entregada'
        )->first();
        $estado = match (true) {
            (int) $resumen->vigente === 0 => 'cancelado',
            $resumen->entregada == $resumen->vigente => 'entregado',
            $resumen->preparada == $resumen->vigente => 'listo',
            $resumen->iniciada > 0 => 'preparando',
            default => 'pendiente',
        };
        DB::table('cocina_tandas')->where('id', $tanda)->increment('version', 1, ['estado' => $estado, 'actualizado_en' => now('America/Lima')]);
    }

    private function evento(int $tanda, string $accion, Usuario $actor, int $linea, int $cantidad, string $detalle): void
    {
        DB::table('cocina_eventos')->insert([
            'tanda_id' => $tanda, 'accion' => $accion, 'usuario_id' => $actor->id, 'usuario_nombre' => $actor->nombre,
            'linea_id' => $linea, 'cantidad' => $cantidad, 'detalle' => $detalle, 'fecha' => now('America/Lima'),
        ]);
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['cocina' => $mensaje]);
    }
}
