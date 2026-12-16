<?php

namespace App\Domain\Mesas;

use App\Domain\Caja\Caja;
use App\Domain\Clientes\Fidelizacion;
use App\Domain\Decimal;
use App\Domain\Inventario\Kardex;
use App\Domain\Ventas\CatalogoVenta;
use App\Domain\Ventas\Ventas;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PedidoMesa
{
    public function __construct(
        private CatalogoVenta $catalogo, private Kardex $kardex, private Cocina $cocina,
        private Fidelizacion $fidelizacion, private Caja $caja, private Ventas $ventas,
    ) {}

    public function lineas(int $pedido): array
    {
        $filas = DB::table('pedido_mesa_lineas')->where('pedido_id', $pedido)->orderBy('id')->get();
        $consumos = DB::table('pedido_mesa_consumos')->whereIn('linea_id', $filas->pluck('id'))->get()->groupBy('linea_id');
        $lineas = [];
        foreach ($filas as $fila) {
            $registro = $consumos->get($fila->id, collect());
            $linea = (array) $fila;
            $linea['cantidad'] = (int) $fila->cantidad;
            $linea['receta'] = $registro->mapWithKeys(fn ($r) => [$r->insumo_id => Decimal::entero($r->por_unidad, 7)])->all();
            $linea['reservas'] = $registro->mapWithKeys(fn ($r) => [$r->insumo_id => Decimal::entero($r->cantidad, 3)])->all();
            $lineas[$this->catalogo->clave($fila->producto_id, $fila->pieza)] = $linea;
        }

        return $lineas;
    }

    public function guardar(int $mesa, ?int $id, array $datos, array $solicitadas, Usuario $actor): int
    {
        return DB::transaction(function () use ($mesa, $id, $datos, $solicitadas, $actor) {
            $productos = $this->catalogo->bloquear();
            $mesaActual = $this->mesa($mesa);
            if (!$mesaActual->activo) {
                $this->error('La mesa está inactiva.');
            }
            $huella = hash('sha256', json_encode([$mesa, $datos, $solicitadas], JSON_THROW_ON_ERROR));
            if ($id === null) {
                $anterior = DB::table('pedidos_mesa')->where('solicitud', $datos['solicitud'])->lockForUpdate()->first();
                if ($anterior) {
                    if ($anterior->creado_por != $actor->id || !hash_equals($anterior->huella, $huella)) {
                        $this->error('La solicitud ya fue utilizada. Abre la mesa de nuevo.');
                    }

                    return $anterior->id;
                }
                if (DB::table('pedidos_mesa')->where('mesa_abierta_id', $mesa)->exists()) {
                    $this->error('La mesa ya tiene un pedido abierto.');
                }
            } else {
                $pedido = $this->pedido($id, $datos['version']);
                if ((int) $pedido->mesa_id !== $mesa) {
                    $this->error('El pedido cambió de mesa.');
                }
            }

            $anteriores = $id ? $this->lineas($id) : [];
            $nuevas = $agregadas = [];
            foreach ($solicitadas as $clave => $linea) {
                $anterior = $anteriores[$clave] ?? null;
                if ($anterior && $linea['cantidad'] > $anterior['cantidad']) {
                    $vigente = $this->catalogo->nueva($linea, $productos);
                    if (DB::table('insumos')->whereIn('id', array_keys($anterior['receta']))->where('activo', 0)->exists()) {
                        $this->error('Un insumo ya no admite unidades adicionales.');
                    }
                    if ($vigente['receta'] != $anterior['receta']) {
                        $this->error('La receta cambió. Conserva las porciones reservadas y revisa el pedido antes de agregar más.');
                    }
                }
                $nuevas[$clave] = $anterior ? array_replace($anterior, ['cantidad' => $linea['cantidad']]) : $this->catalogo->nueva($linea, $productos);
                $diferencia = $linea['cantidad'] - ($anterior['cantidad'] ?? 0);
                if ($diferencia > 0) {
                    $agregadas[] = array_replace($nuevas[$clave], ['cantidad' => $diferencia]);
                }
            }

            $importes = $this->fidelizacion->calcular($datos['cliente_id'], $nuevas, $datos['beneficio'] ?? null, true);
            $beneficio = $importes['beneficio'];
            $version = isset($pedido) ? $pedido->version + 1 : 1;
            $fecha = now('America/Lima');
            $valores = [
                'cliente_id' => $datos['cliente_id'], 'personas' => $datos['personas'], 'notas' => $datos['notas'] ?? null,
                'beneficio_producto_id' => $beneficio['producto_id'] ?? null, 'beneficio_pieza' => $beneficio['pieza'] ?? '',
                'version' => $version, 'actualizado_por' => $actor->id, 'actualizado_en' => $fecha,
            ];
            if ($id === null) {
                $id = DB::table('pedidos_mesa')->insertGetId($valores + [
                    'mesa_id' => $mesa, 'mesa_nombre' => $mesaActual->nombre, 'solicitud' => $datos['solicitud'], 'huella' => $huella,
                    'creado_por' => $actor->id, 'creado_en' => $fecha,
                ]);
            } else {
                DB::table('pedidos_mesa')->where('id', $id)->update($valores);
            }

            $this->ajustar($id, $anteriores, $nuevas, $datos['motivo'] ?? null, $datos['preparacion'] ?? null, $actor);
            DB::table('pedido_mesa_lineas')->where('pedido_id', $id)->delete();
            foreach ($nuevas as $linea) {
                $lineaId = DB::table('pedido_mesa_lineas')->insertGetId([
                    'pedido_id' => $id, 'producto_id' => $linea['producto_id'], 'pieza' => $linea['pieza'],
                    'nombre' => $linea['nombre'], 'pieza_nombre' => $linea['pieza_nombre'], 'precio' => $linea['precio'],
                    'cantidad' => $linea['cantidad'],
                ]);
                foreach ($this->catalogo->consumoLinea($linea) as $insumo => $cantidad) {
                    DB::table('pedido_mesa_consumos')->insert([
                        'linea_id' => $lineaId, 'insumo_id' => $insumo, 'por_unidad' => Decimal::sql($linea['receta'][$insumo], 7),
                        'cantidad' => Decimal::sql($cantidad, 3),
                    ]);
                }
            }
            if ($version > 1) {
                $this->actualizarTandas($id);
            }
            $this->cocina->agregar($id, $version, $agregadas, $actor);
            self::evento($id, $version, $version === 1 ? 'creado' : 'editado', $actor, [
                'personas' => $datos['personas'], 'notas' => $datos['notas'] ?? null, 'motivo' => $datos['motivo'] ?? null,
                'preparacion' => $datos['preparacion'] ?? null,
                'antes' => array_column($anteriores, 'cantidad', 'id'), 'despues' => array_map(fn ($linea) => $linea['cantidad'], $nuevas),
            ]);

            return $id;
        }, 3);
    }

    public function cancelar(int $id, int $version, string $motivo, string $preparacion, Usuario $actor): void
    {
        DB::transaction(function () use ($id, $version, $motivo, $preparacion, $actor) {
            $this->catalogo->bloquear();
            $pedido = $this->pedido($id, $version);
            $lineas = $this->lineas($id);
            $this->ajustar($id, $lineas, [], $motivo, $preparacion, $actor);
            $this->cerrar($pedido, 'cancelado', $actor, ['motivo_cierre' => $motivo]);
            self::evento($id, $version + 1, 'cancelado', $actor, compact('motivo', 'preparacion'));
        }, 3);
    }

    public function trasladar(int $id, int $version, int $destino, Usuario $actor): void
    {
        DB::transaction(function () use ($id, $version, $destino, $actor) {
            $this->catalogo->bloquear();
            $nueva = $this->mesa($destino);
            $pedido = $this->pedido($id, $version);
            if (!$nueva->activo || DB::table('pedidos_mesa')->where('mesa_abierta_id', $destino)->exists()) {
                $this->error('Elige una mesa libre y activa.');
            }
            DB::table('pedidos_mesa')->where('id', $id)->increment('version', 1, [
                'mesa_id' => $destino, 'mesa_nombre' => $nueva->nombre,
                'actualizado_por' => $actor->id, 'actualizado_en' => now('America/Lima'),
            ]);
            $this->actualizarTandas($id);
            self::evento($id, $version + 1, 'trasladado', $actor, ['origen' => $pedido->mesa_id, 'destino' => $destino]);
        }, 3);
    }

    public function cobrar(int $id, int $version, array $datos, Usuario $actor): int
    {
        return DB::transaction(function () use ($id, $version, $datos, $actor) {
            $this->catalogo->bloquear();
            // Un segundo envío de la misma cuenta devuelve la venta aun si cerraron caja.
            $venta = DB::table('pedidos_mesa')->where('id', $id)->where('estado', 'pagado')->value('venta_id');
            if ($venta) {
                return $venta;
            }
            $sesion = $this->caja->exigirAbierta();
            $pedido = $this->pedido($id, $version);
            $lineas = $this->lineas($id);
            if (!$this->cocina->entrega($id, $lineas, $this->catalogo)['completa']) {
                $this->error('Confirma la entrega satisfactoria de todos los platos antes de cobrar.');
            }
            $reservas = $this->reservasGuardadas($lineas);
            if ($reservas !== $this->catalogo->consumos($lineas)) {
                $this->error('El consumo calculado no coincide con las reservas históricas del pedido.');
            }
            $this->kardex->reservas($reservas, []);
            $beneficio = $pedido->beneficio_producto_id ? $this->catalogo->clave($pedido->beneficio_producto_id, $pedido->beneficio_pieza) : null;
            $venta = $this->ventas->registrar($lineas, $datos + ['cliente_id' => $pedido->cliente_id, 'beneficio' => $beneficio], $actor, $sesion, $id);
            $this->cerrar($pedido, 'pagado', $actor, ['venta_id' => $venta]);
            self::evento($id, $version + 1, 'pagado', $actor, ['venta_id' => $venta]);

            return $venta;
        }, 3);
    }

    private function ajustar(int $id, array $anteriores, array $nuevas, ?string $motivo, ?string $preparacion, Usuario $actor): void
    {
        $merma = [];
        foreach ($anteriores as $clave => $linea) {
            $cantidad = $linea['cantidad'] - ($nuevas[$clave]['cantidad'] ?? 0);
            if ($cantidad <= 0) {
                continue;
            }
            if (!$motivo || !$preparacion) {
                $this->error('Al retirar platos indica el motivo y si hubo preparación.');
            }
            $preparado = $preparacion === 'preparado';
            $this->cocina->retirar($id, $linea, $cantidad, $preparado, $motivo, $actor);
            if ($preparado) {
                $quedan = isset($nuevas[$clave]) ? $this->catalogo->consumoLinea($nuevas[$clave]) : [];
                foreach ($linea['reservas'] as $insumo => $reserva) {
                    $merma[$insumo] = ($merma[$insumo] ?? 0) + $reserva - ($quedan[$insumo] ?? 0);
                }
            }
        }
        $this->kardex->reservas($this->reservasGuardadas($anteriores), $this->catalogo->consumos($nuevas));
        foreach ($merma as $insumo => $cantidad) {
            if ($cantidad > 0) {
                $this->kardex->registrar($insumo, 'merma', Decimal::sql($cantidad, 3), mb_substr("Pedido #{$id}: {$motivo}", 0, 255),
                    $actor->id, ['pedido_mesa_id' => $id], historico: true);
            }
        }
    }

    private function reservasGuardadas(array $lineas): array
    {
        $reservas = [];
        foreach ($lineas as $linea) {
            foreach ($linea['reservas'] as $id => $cantidad) {
                $reservas[$id] = ($reservas[$id] ?? 0) + $cantidad;
            }
        }
        ksort($reservas, SORT_NUMERIC);

        return $reservas;
    }

    private function actualizarTandas(int $pedido): void
    {
        DB::table('cocina_tandas')->where('pedido_id', $pedido)->whereIn('estado', ['pendiente', 'preparando', 'listo'])
            ->increment('version', 1, ['actualizado_en' => now('America/Lima')]);
    }

    private function cerrar(object $pedido, string $estado, Usuario $actor, array $extra): void
    {
        $fecha = now('America/Lima');
        DB::table('pedidos_mesa')->where('id', $pedido->id)->increment('version', 1, $extra + [
            'estado' => $estado, 'cerrado_por' => $actor->id, 'cerrado_en' => $fecha,
            'actualizado_por' => $actor->id, 'actualizado_en' => $fecha,
        ]);
    }

    private function pedido(int $id, int $version): object
    {
        $pedido = DB::table('pedidos_mesa')->where('id', $id)->lockForUpdate()->first();
        abort_unless($pedido, 404);
        if ($pedido->estado !== 'abierto' || (int) $pedido->version !== $version) {
            $this->error('El pedido cambió. Actualiza la pantalla.');
        }

        return $pedido;
    }

    private function mesa(int $id): object
    {
        $mesa = DB::table('mesas')->where('id', $id)->lockForUpdate()->first();
        abort_unless($mesa, 404);

        return $mesa;
    }

    public static function evento(int $id, int $version, string $accion, Usuario $actor, array $detalle): void
    {
        DB::table('pedido_mesa_eventos')->insert([
            'pedido_id' => $id, 'version' => $version, 'accion' => $accion, 'usuario_id' => $actor->id,
            'usuario_nombre' => $actor->nombre, 'detalle' => json_encode($detalle, JSON_THROW_ON_ERROR), 'fecha' => now('America/Lima'),
        ]);
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['pedido' => $mensaje]);
    }
}
