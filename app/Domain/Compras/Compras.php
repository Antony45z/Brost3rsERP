<?php

namespace App\Domain\Compras;

use App\Domain\Caja\Caja;
use App\Domain\Inventario\Kardex;
use App\Models\Usuario;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Compras
{
    public const PAGOS = ['efectivo', 'transferencia', 'yape', 'plin', 'tarjeta'];
    public const DOCUMENTOS = ['factura', 'boleta', 'ticket', 'nota_credito', 'otro'];

    public function __construct(private Kardex $kardex, private Caja $caja) {}

    public function guardar(?int $id, array $datos, array $lineas, Usuario $actor): int
    {
        return DB::transaction(function () use ($id, $datos, $lineas, $actor) {
            $proveedor = DB::table('proveedores')->where('id', $datos['proveedor_id'])->lockForUpdate()->first();
            if (!$proveedor?->activo) {
                $this->error('Selecciona un proveedor activo.');
            }
            $huella = $this->huella([$datos, $lineas]);
            if (!$id) {
                $previo = $this->repetir('compras', $datos['solicitud'], $huella, $actor);
                if ($previo) {
                    return $previo;
                }
                $id = DB::table('compras')->insertGetId([
                    'proveedor_id' => $proveedor->id, 'usuario_id' => $actor->id, 'observacion' => $datos['observacion'] ?? null,
                    'flujo_etapas' => 1, 'solicitud' => $datos['solicitud'], 'huella' => $huella, 'fecha' => now('America/Lima'),
                ]);
            } else {
                $actual = $this->bloquear($id);
                $this->version($actual, $datos['version']);
                if ($actual->estado !== 'pendiente') {
                    $this->error('Solo puedes editar un borrador.');
                }
                DB::table('detalle_compra')->where('compra_id', $id)->delete();
            }

            $insumos = DB::table('insumos')->whereIn('id', array_column($lineas, 'insumo_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $total = BigDecimal::zero();
            foreach ($lineas as $fila) {
                $insumo = $insumos->get($fila['insumo_id']);
                if (!$insumo?->activo) {
                    $this->error('Selecciona insumos activos.');
                }
                $cantidad = BigDecimal::of($fila['cantidad']);
                $factor = BigDecimal::of($fila['factor'] ?? 1);
                $precio = BigDecimal::of($fila['precio']);
                $base = $this->cantidad($cantidad->multipliedBy($factor), (bool) $insumo->indivisible);
                $unitario = $precio->dividedBy($factor, 8, RoundingMode::HalfUp);
                if ($unitario->isGreaterThan('9999999999.99999999')) {
                    $this->error('El costo por unidad supera el máximo almacenado.');
                }
                $total = $total->plus($cantidad->multipliedBy($precio)->toScale(2, RoundingMode::HalfUp));
                DB::table('detalle_compra')->insert([
                    'compra_id' => $id, 'insumo_id' => $insumo->id, 'cantidad' => (string) $base, 'costo_unitario' => (string) $unitario,
                    'presentacion' => $fila['presentacion'] ?? null, 'factor' => (string) $factor, 'precio_presentacion' => (string) $precio,
                ]);
            }
            if ($total->isGreaterThan('99999999.99')) {
                $this->error('El importe previsto supera el máximo admitido.');
            }
            $estado = $datos['confirmar'] ? 'pedido' : 'pendiente';
            $this->actualizar($id, [
                'proveedor_id' => $proveedor->id, 'observacion' => $datos['observacion'] ?? null,
                'estado' => $estado, 'total' => (string) $total,
            ], $actor, $estado === 'pedido' ? 'pedido' : 'borrador', 'Detalle guardado.');

            return $id;
        }, 3);
    }

    public function mercaderia(int $id, array $datos, array $cantidades, bool $devolucion, Usuario $actor): int
    {
        return DB::transaction(function () use ($id, $datos, $cantidades, $devolucion, $actor) {
            $compra = $this->bloquear($id);
            $tabla = $devolucion ? 'devoluciones_compra' : 'recepciones_compra';
            $huella = $this->huella([$id, $cantidades, $datos]);
            $previo = $this->repetir($tabla, $datos['solicitud'], $huella, $actor, $id);
            if ($previo) {
                return $previo;
            }
            $this->version($compra, $datos['version']);
            if (!in_array($compra->estado, $devolucion ? ['parcial', 'recibida', 'cerrada'] : ['pedido', 'parcial'], true)) {
                $this->error('La compra no está en una etapa que admita este movimiento.');
            }
            $filas = DB::table('detalle_compra')->where('compra_id', $id)->whereIn('id', array_keys($cantidades))->orderBy('insumo_id')->lockForUpdate()->get();
            if ($filas->count() !== count($cantidades)) {
                $this->error('La operación incluye productos ajenos a la compra.');
            }
            $insumos = DB::table('insumos')->whereIn('id', $filas->pluck('insumo_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $operacion = DB::table($tabla)->insertGetId([
                'compra_id' => $id, 'solicitud' => $datos['solicitud'], 'huella' => $huella,
                'usuario_id' => $actor->id, 'usuario_nombre' => $actor->nombre, 'fecha' => now('America/Lima'),
            ] + ($devolucion ? ['motivo' => $datos['motivo'], 'total' => 0] : ['notas' => $datos['notas'] ?? null]));
            $totalDevuelto = BigDecimal::zero();
            foreach ($filas as $fila) {
                $insumo = $insumos->get($fila->insumo_id);
                $cantidad = $this->cantidad(BigDecimal::of($cantidades[$fila->id]), (bool) $insumo->indivisible);
                $limite = $devolucion ? BigDecimal::of($fila->recibida)->minus($fila->devuelta) : BigDecimal::of($fila->cantidad)->minus($fila->recibida);
                if ($cantidad->isGreaterThan($limite) || (!$devolucion && !$insumo->activo)) {
                    $this->error('La cantidad excede el saldo de la línea o el insumo ya no está activo.');
                }
                $stock = BigDecimal::of($insumo->stock);
                if ($devolucion) {
                    $antes = BigDecimal::of($fila->devuelta);
                    $despues = $antes->plus($cantidad);
                    $previoValor = $antes->multipliedBy($fila->subtotal)->dividedBy($fila->cantidad, 2, RoundingMode::HalfUp);
                    $valor = $despues->multipliedBy($fila->subtotal)->dividedBy($fila->cantidad, 2, RoundingMode::HalfUp);
                    $totalDevuelto = $totalDevuelto->plus($valor->minus($previoValor));
                    DB::table('devolucion_compra_lineas')->insert([
                        'devolucion_id' => $operacion, 'detalle_id' => $fila->id, 'cantidad' => (string) $cantidad, 'costo_unitario' => $fila->costo_unitario,
                    ]);
                    DB::table('detalle_compra')->where('id', $fila->id)->update(['devuelta' => (string) $despues]);
                } else {
                    $costo = $stock->multipliedBy($insumo->costo_unitario)->plus($cantidad->multipliedBy($fila->costo_unitario))
                        ->dividedBy($stock->plus($cantidad), 2, RoundingMode::HalfUp);
                    if ($costo->isGreaterThan('99999999.99')) {
                        $this->error('El costo ponderado excede el máximo de inventario.');
                    }
                    DB::table('insumos')->where('id', $insumo->id)->update(['costo_unitario' => (string) $costo, 'proveedor_id' => $compra->proveedor_id]);
                    DB::table('recepcion_compra_lineas')->insert([
                        'recepcion_id' => $operacion, 'detalle_id' => $fila->id, 'cantidad' => (string) $cantidad, 'costo_unitario' => $fila->costo_unitario,
                    ]);
                    DB::table('detalle_compra')->where('id', $fila->id)->update(['recibida' => (string) BigDecimal::of($fila->recibida)->plus($cantidad)]);
                }
                $this->kardex->registrar($insumo->id, $devolucion ? 'salida' : 'entrada', (string) $cantidad,
                    ($devolucion ? 'Devolución' : 'Recepción')." #{$operacion} · compra #{$id}", $actor->id,
                    ['compra_id' => $id, ($devolucion ? 'devolucion_compra_id' : 'recepcion_compra_id') => $operacion],
                    historico: $devolucion);
            }

            if ($devolucion) {
                DB::table($tabla)->where('id', $operacion)->update(['total' => (string) $totalDevuelto]);
                $this->actualizar($id, [], $actor, 'devolucion', "Devolución #{$operacion}. El reembolso se registra cuando se reciba.");
            } else {
                $pendiente = DB::table('detalle_compra')->where('compra_id', $id)->whereColumn('recibida', '<', 'cantidad')->exists();
                $this->actualizar($id, ['estado' => $pendiente ? 'parcial' : 'recibida'], $actor, 'recepcion', "Recepción #{$operacion} registrada.");
            }

            return $operacion;
        }, 3);
    }

    public function cerrar(int $id, int $version, string $motivo, Usuario $actor): void
    {
        DB::transaction(function () use ($id, $version, $motivo, $actor) {
            $compra = $this->bloquear($id);
            $this->version($compra, $version);
            if (!in_array($compra->estado, ['pendiente', 'pedido', 'parcial'], true)) {
                $this->error('La compra ya fue completada o cerrada.');
            }
            $recibida = false;
            $cancelado = BigDecimal::zero();
            foreach (DB::table('detalle_compra')->where('compra_id', $id)->get() as $fila) {
                $cantidad = BigDecimal::of($fila->recibida);
                $recibida = $recibida || !$cantidad->isZero();
                $importe = $cantidad->multipliedBy($fila->subtotal)->dividedBy($fila->cantidad, 2, RoundingMode::HalfUp);
                $cancelado = $cancelado->plus(BigDecimal::of($fila->subtotal)->minus($importe));
            }
            $this->actualizar($id, ['estado' => $recibida ? 'cerrada' : 'anulada', 'importe_cancelado' => (string) $cancelado], $actor, 'cierre', $motivo);
        }, 3);
    }

    public function pagar(int $id, array $datos, ?UploadedFile $archivo, Usuario $actor): int
    {
        return DB::transaction(function () use ($id, $datos, $archivo, $actor) {
            $efectivo = $datos['metodo'] === 'efectivo';
            $sesion = $efectivo ? $this->caja->abierta(true) : null;
            $compra = $this->bloquear($id);
            $huella = $this->huella([$id, $datos, $archivo ? hash_file('sha256', $archivo->getRealPath()) : null]);
            $previo = $this->repetir('pagos_compra', $datos['solicitud'], $huella, $actor, $id);
            if ($previo) {
                return $previo;
            }
            $this->version($compra, $datos['version']);
            $fecha = !empty($datos['fecha']) ? CarbonImmutable::parse($datos['fecha'], 'America/Lima') : CarbonImmutable::now('America/Lima');
            if ($fecha > CarbonImmutable::now('America/Lima')->addMinute() || $fecha->year < 2000) {
                $this->error('Registra la fecha de un pago ya realizado.');
            }
            $pago = $datos['tipo'] === 'pago';
            if ($pago && !in_array($compra->estado, ['pedido', 'parcial', 'recibida', 'cerrada'], true)) {
                $this->error('Confirma el pedido antes de registrar el pago.');
            }
            $saldo = $this->saldos($compra);
            $monto = BigDecimal::of($datos['monto']);
            if ($monto->isGreaterThan($pago ? $saldo['pendiente'] : $saldo['recuperar'])) {
                $this->error($pago ? 'El monto supera el saldo pendiente.' : 'El monto supera el saldo por recuperar.');
            }
            $medio = null;
            if ($efectivo && (!$sesion || $fecha < CarbonImmutable::parse($sesion->fecha.' '.$sesion->hora_apertura, 'America/Lima'))) {
                $this->error('El movimiento en efectivo debe corresponder a la caja abierta.');
            }
            if (!$efectivo) {
                $tipo = in_array($datos['metodo'], ['transferencia', 'tarjeta'], true) ? 'banco' : $datos['metodo'];
                $medio = DB::table('medios_tesoreria')->where('id', $datos['origen_id'] ?? 0)->whereNull('propietario_id')
                    ->where('activo', 1)->where('tipo', $tipo)->lockForUpdate()->first();
                if (!$medio || !$archivo || empty($datos['referencia'])) {
                    $this->error('Para un pago externo se requiere un medio compatible, referencia y voucher.');
                }
            }
            $movimiento = DB::table('pagos_compra')->insertGetId([
                'compra_id' => $id, 'tipo' => $datos['tipo'], 'monto' => (string) $monto, 'metodo' => $datos['metodo'],
                'origen_id' => $medio?->id, 'origen_resumen' => $medio ? "{$medio->alias} · {$medio->titular}" : null,
                'caja_sesion_id' => $sesion?->id, 'referencia' => $datos['referencia'] ?? null,
                'comprobante_id' => $this->archivo($archivo, $actor), 'solicitud' => $datos['solicitud'], 'huella' => $huella,
                'fecha' => $fecha, 'registrado_en' => now('America/Lima'), 'usuario_id' => $actor->id, 'usuario_nombre' => $actor->nombre,
            ]);
            if ($sesion) {
                $this->caja->registrar($sesion->id, $pago ? 'egreso' : 'ingreso', 'efectivo', (string) $monto,
                    "{$datos['tipo']} · compra #{$id}", $actor, ['compra_id' => $id, 'pago_compra_id' => $movimiento], $fecha);
            }
            DB::table('movimientos_tesoreria')->insert([
                'pago_compra_id' => $movimiento, 'tipo' => $pago ? 'egreso' : 'reversion', 'monto' => (string) $monto,
                'metodo' => $datos['metodo'], 'origen_id' => $medio?->id, 'usuario_id' => $actor->id, 'usuario_nombre' => $actor->nombre, 'fecha' => $fecha,
            ]);
            $this->actualizar($id, [], $actor, $datos['tipo'], "Movimiento #{$movimiento} por S/ {$monto}.");

            return $movimiento;
        }, 3);
    }

    public function documento(int $id, array $datos, ?UploadedFile $archivo, Usuario $actor): void
    {
        DB::transaction(function () use ($id, $datos, $archivo, $actor) {
            $compra = $this->bloquear($id);
            $this->version($compra, $datos['version']);
            $proveedor = DB::table('proveedores')->where('id', $compra->proveedor_id)->first();
            if ($datos['tipo'] === 'factura' && !preg_match('/\A[0-9]{11}\z/', $proveedor->ruc ?? '')) {
                $this->error('Registra el RUC del proveedor antes de agregar la factura.');
            }
            if (!BigDecimal::of($datos['base'])->plus($datos['impuesto'])->isEqualTo($datos['total'])) {
                $this->error('La base más el impuesto debe coincidir con el total.');
            }
            $serie = strtoupper($datos['serie']);
            if (DB::table('comprobantes_compra')->where([
                'proveedor_id' => $proveedor->id, 'tipo' => $datos['tipo'], 'serie' => $serie, 'numero' => $datos['numero'],
            ])->exists()) {
                $this->error('Ya existe un comprobante con esa serie y número para el proveedor.');
            }
            unset($datos['version']);
            DB::table('comprobantes_compra')->insert(array_replace($datos, [
                'compra_id' => $id, 'proveedor_id' => $proveedor->id, 'ruc_proveedor' => $proveedor->ruc, 'serie' => $serie,
                'razon_social' => $proveedor->razon_social, 'archivo_id' => $this->archivo($archivo, $actor),
                'creado_por' => $actor->id, 'creado_en' => now('America/Lima'),
            ]));
            $this->actualizar($id, [], $actor, 'comprobante', "{$datos['tipo']} {$serie}-{$datos['numero']}");
        }, 3);
    }

    public function saldos(object $compra): array
    {
        $devuelto = DB::table('devoluciones_compra')->where('compra_id', $compra->id)->sum('total');
        $vigente = BigDecimal::max(0, BigDecimal::of($compra->total)->minus($compra->importe_cancelado)->minus($devuelto));
        $pagado = BigDecimal::of(DB::table('pagos_compra')->where('compra_id', $compra->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'pago' THEN monto ELSE -monto END), 0) AS monto")->first()->monto);
        $documentado = BigDecimal::of(DB::table('comprobantes_compra')->where('compra_id', $compra->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'nota_credito' THEN -total ELSE total END), 0) AS monto")->first()->monto);

        return [
            'vigente' => $vigente, 'pagado' => $pagado, 'documentado' => $documentado,
            'pendiente' => BigDecimal::max(0, $vigente->minus($pagado)), 'recuperar' => BigDecimal::max(0, $pagado->minus($vigente)),
        ];
    }

    private function archivo(?UploadedFile $archivo, Usuario $actor): ?string
    {
        if (!$archivo) {
            return null;
        }
        $tipo = $archivo->getMimeType();
        $datos = $archivo->get();
        if (!in_array($tipo, ['application/pdf', 'image/png', 'image/jpeg'], true) || !is_string($datos) || $datos === '') {
            $this->error('Adjunta un PDF, PNG o JPEG válido.');
        }
        $id = (string) Str::uuid();
        DB::table('archivos_compra')->insert([
            'id' => $id, 'tipo' => $tipo, 'datos' => $datos, 'nombre' => mb_substr($archivo->getClientOriginalName(), 0, 150),
            'creado_por' => $actor->id, 'creado_en' => now('America/Lima'),
        ]);

        return $id;
    }

    private function cantidad(BigDecimal $cantidad, bool $indivisible): BigDecimal
    {
        if ($cantidad->isGreaterThan('99999999')) {
            $this->error('La cantidad convertida supera el máximo.');
        }
        try {
            return $cantidad->toScale($indivisible ? 0 : 3);
        } catch (RoundingNecessaryException) {
            $this->error('La cantidad supera la precisión del insumo o usa fracciones de una unidad indivisible.');
        }
    }

    private function bloquear(int $id): object
    {
        $compra = DB::table('compras')->where('id', $id)->lockForUpdate()->first();
        abort_unless($compra, 404);
        if (!$compra->flujo_etapas) {
            $this->error('La compra histórica conserva el flujo anterior y solo está disponible en consulta.');
        }

        return $compra;
    }

    private function version(object $compra, int $version): void
    {
        if ($compra->version != $version) {
            $this->error('La compra cambió. Actualiza la página.');
        }
    }

    private function repetir(string $tabla, string $solicitud, string $huella, Usuario $actor, ?int $compra = null): ?int
    {
        $fila = DB::table($tabla)->where('solicitud', $solicitud)->lockForUpdate()->first();
        if ($fila && ($fila->usuario_id != $actor->id || !hash_equals($fila->huella, $huella) || ($compra && $fila->compra_id != $compra))) {
            $this->error('La solicitud ya fue utilizada con otros datos.');
        }

        return $fila?->id;
    }

    private function actualizar(int $id, array $valores, Usuario $actor, string $accion, string $detalle): void
    {
        $fecha = now('America/Lima');
        DB::table('compras')->where('id', $id)->increment('version', 1, $valores + ['actualizado_en' => $fecha]);
        DB::table('compras_eventos')->insert([
            'compra_id' => $id, 'accion' => $accion, 'detalle' => $detalle,
            'usuario_id' => $actor->id, 'usuario_nombre' => $actor->nombre, 'fecha' => $fecha,
        ]);
    }

    private function huella(array $datos): string
    {
        return hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR));
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['compra' => $mensaje]);
    }
}
