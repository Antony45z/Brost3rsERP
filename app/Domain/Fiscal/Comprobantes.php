<?php

namespace App\Domain\Fiscal;

use App\Models\Usuario;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class Comprobantes
{
    public const ESTADOS = [
        'pendiente' => 'Pendiente', 'error' => 'Requiere revisión', 'reintentar' => 'Pendiente de reintento',
        '01' => 'Registrado', '03' => 'Enviado', '05' => 'Aceptado en prueba', '07' => 'Observado',
        '09' => 'Rechazado', '11' => 'Anulado', '13' => 'Por anular',
    ];

    public function __construct(private FactuSmart $api) {}

    public function activo(): bool
    {
        return (bool) DB::table('facturacion_config')->where('id', 1)->value('habilitado');
    }

    public function guardar(int $venta, array $lineas, array $importes, array $datos, Usuario $actor): void
    {
        $config = DB::table('facturacion_config')->where('id', 1)->first();
        $tipo = $datos['fiscal_tipo'] ?? null;
        if (!$config?->habilitado && !$tipo) {
            return;
        }
        if (!$config?->habilitado || !in_array($tipo, ['01', '03'], true) || !str_starts_with((string) config('services.factusmart.key'), 'fs_test_')) {
            $this->error('Selecciona el comprobante y verifica que FactuSmart esté habilitado con una llave de prueba.');
        }
        $identidad = $tipo === '01' ? '6' : (string) ($datos['fiscal_identidad'] ?? '0');
        $numero = $datos['fiscal_numero'] ?? null;
        $nombre = $datos['fiscal_nombre'] ?? null;
        $direccion = $datos['fiscal_direccion'] ?? null;
        $receptor = $this->receptor($tipo, $identidad, $numero, $nombre, $direccion, $importes['total']);
        $serie = $tipo === '01' ? $config->serie_factura : $config->serie_boleta;
        if (!$serie) {
            $this->error('Configura la serie fiscal antes de cobrar.');
        }
        try {
            $ruc = $this->api->ruc();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
        }
        $tasas = DB::table('productos_fiscales')->whereIn('producto_id', array_column($lineas, 'producto_id'))->get()->keyBy('producto_id');
        $items = [];
        foreach ($lineas as $linea) {
            $tasa = $tasas->get($linea['producto_id']);
            $precio = BigDecimal::of($linea['precio']);
            $beneficio = $importes['beneficio'];
            $descuento = $beneficio && $beneficio['producto_id'] == $linea['producto_id'] && $beneficio['pieza'] === $linea['pieza']
                ? BigDecimal::of($beneficio['descuento']) : BigDecimal::zero();
            $afectacion = $tasa->afectacion ?? '10';
            $igv = BigDecimal::of($tasa->porcentaje_igv ?? $config->porcentaje_igv);
            if (($afectacion === '10' && !$igv->isEqualTo(18) && !$igv->isEqualTo('10.50'))
                || ($afectacion !== '10' && !$igv->isZero()) || ($igv->isEqualTo('10.50') && now('America/Lima')->year !== 2026)) {
                $this->error('Revisa la afectación y la tasa tributaria del producto para el año de emisión.');
            }
            $base = [
                'codigo_interno' => (string) $linea['producto_id'],
                'descripcion' => $linea['nombre'].($linea['pieza_nombre'] ? " ({$linea['pieza_nombre']})" : ''),
                'unidad_de_medida' => $tasa->unidad ?? 'NIU', 'afectacion' => $afectacion, 'porcentaje_igv' => $igv->toFloat(),
            ];
            if ($descuento->isPositive()) {
                $items[] = $base + ['cantidad' => 1, 'precio_unitario' => $precio->minus($descuento)->toFloat()];
            }
            $restantes = $linea['cantidad'] - (int) $descuento->isPositive();
            if ($restantes > 0) {
                $items[] = $base + ['cantidad' => $restantes, 'precio_unitario' => $precio->toFloat()];
            }
        }
        $snapshot = [
            'ruc' => $ruc, 'serie_documento' => $serie, 'numero_documento' => '#', 'codigo_tipo_documento' => $tipo,
            'codigo_tipo_operacion' => '0101', 'codigo_tipo_moneda' => 'PEN', 'codigo_condicion_de_pago' => '01',
            'informacion_adicional' => 'DEMOSTRACIÓN ACADÉMICA - SIN VALIDEZ FISCAL',
            'datos_del_cliente_o_receptor' => $receptor, 'items' => $items,
        ] + ($config->codigo_anexo ? ['codigo_anexo' => $config->codigo_anexo] : []);
        $fecha = now('America/Lima');
        $id = (string) Str::uuid();
        DB::table('documentos_fiscales')->insert([
            'id' => $id, 'venta_id' => $venta, 'tipo' => $tipo, 'ruc_emisor' => $ruc, 'receptor_tipo' => $identidad,
            'receptor_numero' => $numero, 'receptor_nombre' => $nombre, 'receptor_direccion' => $direccion,
            'total' => \App\Domain\Decimal::sql($importes['total'], 2), 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'creado_por' => $actor->id, 'creado_en' => $fecha, 'actualizado_en' => $fecha,
        ]);
        $this->evento($id, $actor, 'encolado', 'Comprobante de prueba pendiente.');
    }

    public function sincronizar(string $id, Usuario $actor): void
    {
        $documento = DB::transaction(function () use ($id) {
            $d = DB::table('documentos_fiscales')->where('id', $id)->lockForUpdate()->first();
            abort_unless($d, 404);
            if ($d->lease_hasta && CarbonImmutable::parse($d->lease_hasta, 'America/Lima')->isFuture()) {
                $this->error('Otra solicitud ya está consultando este comprobante.');
            }
            $d->lease_token = (string) Str::uuid();
            DB::table('documentos_fiscales')->where('id', $id)->update([
                'lease_token' => $d->lease_token, 'lease_hasta' => now('America/Lima')->addMinutes(2),
            ]);

            return $d;
        }, 3);
        $guardado = DB::table('documentos_fiscales')->where('id', $id)->where('lease_token', $documento->lease_token);
        try {
            $this->emisor($documento);
            $snapshot = json_decode($documento->snapshot, true, flags: JSON_THROW_ON_ERROR);
            if ($documento->external_id) {
                $respuesta = $this->api->documento($documento->external_id);
            } else {
                if ($documento->estado === 'error' && $documento->corregible) {
                    $this->error('Corrige los datos del comprobante antes de reintentar.');
                }
                $this->api->entorno();
                $solicitud = $documento->solicitud ? json_decode($documento->solicitud, true, flags: JSON_THROW_ON_ERROR) : null;
                if (!$solicitud) {
                    $calculo = $this->api->calcular($snapshot['items']);
                    if (!isset($calculo['items'], $calculo['totales']['total_venta'])
                        || !BigDecimal::of($calculo['totales']['total_venta'])->isEqualTo($documento->total)) {
                        throw new RuntimeException('El cálculo de FactuSmart no coincide con el total cobrado.');
                    }
                    $fecha = now('America/Lima');
                    $solicitud = array_replace($snapshot, [
                        'items' => $calculo['items'], 'totales' => $calculo['totales'],
                        'fecha_de_emision' => $fecha->toDateString(), 'hora_de_emision' => $fecha->format('H:i:s'),
                    ]);
                    unset($solicitud['total_erp']);
                    $guardado->update(['solicitud' => json_encode($solicitud, JSON_THROW_ON_ERROR)]);
                }
                $guardado->increment('intentos');
                $respuesta = $this->api->emitir($solicitud, $id);
            }
            $estado = $respuesta['estado'] ?? '';
            $externo = $respuesta['external_id'] ?? '';
            $serie = $respuesta['serie_numero'] ?? '';
            if (!preg_match('/\A(?:01|03|05|07|09|11|13)\z/', (string) $estado)
                || !preg_match('/\A[A-Za-z0-9_-]{1,80}\z/', (string) $externo) || strlen($serie) > 40
                || ($documento->external_id && $documento->external_id !== $externo)
                || !str_starts_with($serie, $snapshot['serie_documento'].'-')) {
                throw new RuntimeException('FactuSmart no devolvió un estado, serie o identificador coherente.');
            }
            $guardado->update([
                'estado' => $estado, 'external_id' => $externo, 'serie_numero' => $serie, 'ultimo_error' => null,
                'fallos' => 0, 'respuesta' => json_encode(array_intersect_key($respuesta, array_flip(['external_id', 'estado', 'serie_numero', 'fecha_emision', 'entorno', 'tiene_validez_fiscal'])), JSON_THROW_ON_ERROR),
            ]);
            $this->evento($id, $actor, 'estado', self::ESTADOS[$estado]);
        } catch (ConnectionException $e) {
            $this->fallo($documento, $guardado, $actor, 'FactuSmart no respondió. Reintenta con el mismo documento.', false);
        } catch (RuntimeException|\JsonException $e) {
            // El detalle de infraestructura y las credenciales nunca se muestran ni se almacenan.
            $mensaje = str_starts_with($e->getMessage(), 'SQLSTATE') ? 'No se pudo guardar el estado de FactuSmart.' : $e->getMessage();
            $this->fallo($documento, $guardado, $actor, $mensaje, str_contains($mensaje, 'HTTP 422'));
        } finally {
            $guardado->update(['lease_token' => null, 'lease_hasta' => null, 'actualizado_en' => now('America/Lima')]);
        }
    }

    public function archivo(object $documento, string $tipo, string $formato): string
    {
        abort_unless($documento->external_id, 404);
        $clave = ['documento_id' => $documento->id, 'tipo' => $tipo, 'formato' => $formato];
        $cache = DB::table('archivos_fiscales')->where($clave)->value('datos');
        if ($cache !== null) {
            return $cache;
        }
        try {
            $this->emisor($documento);
            $datos = $this->api->archivo($documento->external_id, $tipo, $formato);
        } catch (RuntimeException) {
            $this->error('No se pudo descargar el archivo de prueba. Consulta el estado del comprobante.');
        }
        DB::table('archivos_fiscales')->insertOrIgnore($clave + ['datos' => $datos, 'huella' => hash('sha256', $datos), 'creado_en' => now('America/Lima')]);

        return $datos;
    }

    public function reenviar(object $documento, Usuario $actor): void
    {
        if (!$documento->external_id || !in_array($documento->estado, ['01', '09'], true)) {
            $this->error('El comprobante no requiere reenvío.');
        }
        try {
            $this->emisor($documento);
            $this->api->reenviar($documento->external_id);
        } catch (RuntimeException) {
            $this->error('FactuSmart no confirmó el reenvío. Consulta el estado antes de repetirlo.');
        }
        $this->sincronizar($documento->id, $actor);
    }

    public function baja(object $documento, string $motivo, Usuario $actor): void
    {
        DB::transaction(function () use ($documento, $motivo, $actor) {
            $origen = DB::table('documentos_fiscales')->where('id', $documento->id)->lockForUpdate()->first();
            if (!$origen->external_id || !$origen->vigente || $origen->original_id || $origen->estado !== '05'
                || DB::table('documentos_fiscales')->where('original_id', $origen->id)->exists()) {
                $this->error('La baja requiere una factura o boleta aceptada y sin correcciones vinculadas.');
            }
            $fecha = now('America/Lima');
            DB::table('bajas_fiscales')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'documento_id' => $documento->id, 'motivo' => $motivo,
                'creado_por' => $actor->id, 'creado_en' => $fecha, 'actualizado_en' => $fecha,
            ]);
        }, 3);
        $this->actualizarBaja($documento, $actor);
    }

    public function notaCredito(object $documento, string $motivo, Usuario $actor): string
    {
        return DB::transaction(function () use ($documento, $motivo, $actor) {
            $origen = DB::table('documentos_fiscales')->where('id', $documento->id)->lockForUpdate()->first();
            $baja = DB::table('bajas_fiscales')->where('documento_id', $origen->id)->first();
            if (!$origen->external_id || !$origen->vigente || $origen->original_id || !in_array($origen->estado, ['05', '07'], true)
                || ($baja && !in_array($baja->estado, ['rechazada', 'error'], true))
                || DB::table('documentos_fiscales')->where('original_id', $origen->id)->exists()) {
                $this->error('El comprobante ya tiene una corrección o no admite una nota de crédito.');
            }
            $config = DB::table('facturacion_config')->where('id', 1)->first();
            $serie = $origen->tipo === '01' ? $config->serie_credito_factura : $config->serie_credito_boleta;
            if (!$serie) {
                $this->error('Configura la serie de notas de crédito.');
            }
            $snapshot = json_decode($origen->snapshot, true, flags: JSON_THROW_ON_ERROR);
            unset($snapshot['codigo_tipo_operacion']);
            $snapshot = array_replace($snapshot, [
                'serie_documento' => $serie, 'codigo_tipo_documento' => '07', 'codigo_tipo_nota' => '01',
                'motivo_o_sustento_de_nota' => $motivo,
                'documento_afectado' => ['external_id' => $origen->external_id, 'codigo_tipo_documento' => $origen->tipo],
            ]);

            return $this->derivar($origen, $snapshot, ['tipo' => '07', 'original_id' => $origen->id], $actor);
        }, 3);
    }

    public function corregir(object $documento, array $datos, Usuario $actor): string
    {
        return DB::transaction(function () use ($documento, $datos, $actor) {
            $origen = DB::table('documentos_fiscales')->where('id', $documento->id)->lockForUpdate()->first();
            if (!$origen->vigente || $origen->original_id || (!$origen->corregible && $origen->estado !== '09')
                || ($origen->lease_hasta && CarbonImmutable::parse($origen->lease_hasta, 'America/Lima')->isFuture())
                || DB::table('bajas_fiscales')->where('documento_id', $origen->id)->exists()
                || DB::table('documentos_fiscales')->where('original_id', $origen->id)->exists()) {
                $this->error('El estado del comprobante no permite una corrección.');
            }
            $tipo = $datos['fiscal_tipo'] ?? null;
            if (!in_array($tipo, ['01', '03'], true)) {
                $this->error('Selecciona el tipo de comprobante.');
            }
            $identidad = $tipo === '01' ? '6' : (string) ($datos['fiscal_identidad'] ?? '0');
            $numero = $datos['fiscal_numero'] ?? null;
            $nombre = $datos['fiscal_nombre'] ?? null;
            $direccion = $datos['fiscal_direccion'] ?? null;
            $config = DB::table('facturacion_config')->where('id', 1)->first();
            $serie = $tipo === '01' ? $config->serie_factura : $config->serie_boleta;
            if (!$serie) {
                $this->error('Configura la serie del comprobante.');
            }
            $snapshot = json_decode($origen->snapshot, true, flags: JSON_THROW_ON_ERROR);
            $snapshot['serie_documento'] = $serie;
            $snapshot['codigo_tipo_documento'] = $tipo;
            $snapshot['datos_del_cliente_o_receptor'] = $this->receptor($tipo, $identidad, $numero, $nombre, $direccion, \App\Domain\Decimal::entero($origen->total, 2));
            DB::table('documentos_fiscales')->where('id', $origen->id)->update(['vigente' => 0]);
            $nuevo = $this->derivar($origen, $snapshot, [
                'tipo' => $tipo, 'receptor_tipo' => $identidad, 'receptor_numero' => $numero, 'receptor_nombre' => $nombre,
                'receptor_direccion' => $direccion,
            ], $actor);
            DB::table('documentos_fiscales')->where('id', $origen->id)->update(['reemplaza_id' => $nuevo]);

            return $nuevo;
        }, 3);
    }

    private function derivar(object $origen, array $snapshot, array $valores, Usuario $actor): string
    {
        $id = (string) Str::uuid();
        $fecha = now('America/Lima');
        DB::table('documentos_fiscales')->insert($valores + [
            'id' => $id, 'venta_id' => $origen->venta_id, 'ruc_emisor' => $origen->ruc_emisor,
            'receptor_tipo' => $origen->receptor_tipo, 'receptor_numero' => $origen->receptor_numero,
            'receptor_nombre' => $origen->receptor_nombre, 'receptor_direccion' => $origen->receptor_direccion,
            'total' => $origen->total, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'creado_por' => $actor->id, 'creado_en' => $fecha, 'actualizado_en' => $fecha,
        ]);
        $this->evento($id, $actor, 'encolado', 'Solicitud derivada de un comprobante previo.');

        return $id;
    }

    private function receptor(string $tipo, string $identidad, ?string $numero, ?string $nombre, ?string $direccion, int $total): array
    {
        $longitud = ['0' => 0, '1' => 8, '6' => 11][$identidad] ?? null;
        if ($longitud === null || ($longitud > 0 && (!ctype_digit($numero ?? '') || strlen($numero) !== $longitud || !$nombre))
            || ($longitud === 0 && ($numero || $total > 70000)) || ($tipo === '01' && !$direccion)) {
            $this->error('Revisa al comprador. La factura requiere RUC, razón social y dirección. La boleta sin identificar admite hasta S/ 700.');
        }
        return [
            'codigo_tipo_documento_identidad' => $identidad, 'numero_documento' => $numero ?: '-',
            'apellidos_y_nombres_o_razon_social' => $nombre ?: 'CONSUMIDOR FINAL',
        ] + ($direccion ? ['direccion' => $direccion] : []);
    }

    public function actualizarBaja(object $documento, Usuario $actor): void
    {
        $baja = DB::table('bajas_fiscales')->where('documento_id', $documento->id)->first();
        abort_unless($baja, 404);
        $consulta = DB::table('bajas_fiscales')->where('id', $baja->id);
        try {
            $this->emisor($documento);
            if ($baja->ticket) {
                $respuesta = $this->api->estadoBaja($baja->ticket);
                $this->sincronizar($documento->id, $actor);
                $confirmada = DB::table('documentos_fiscales')->where('id', $documento->id)->value('estado') === '11';
                $consulta->update(['estado' => $confirmada ? 'confirmada' : (($respuesta['estado'] ?? '') === '09' ? 'rechazada' : 'enviada')]);
            } elseif (!$baja->intentado) {
                $this->api->entorno();
                $original = $this->api->documento($documento->external_id);
                $fecha = CarbonImmutable::createFromFormat('Y-m-d', substr((string) ($original['fecha_emision'] ?? ''), 0, 10), 'America/Lima');
                if (!$fecha) {
                    throw new RuntimeException('La fecha fiscal falta.');
                }
                // El proveedor no confirma idempotencia en bajas. Un envío incierto requiere reconciliación.
                if ((clone $consulta)->where('intentado', 0)->update(['intentado' => 1, 'estado' => 'incierta']) === 1) {
                    $ticket = $this->api->baja($documento->external_id, $fecha->format('d-m-Y'), $baja->motivo);
                    $consulta->update(['ticket' => $ticket, 'estado' => 'enviada']);
                }
            }
            $consulta->update(['actualizado_en' => now('America/Lima'), 'ultimo_error' => null]);
        } catch (RuntimeException|\InvalidArgumentException) {
            $consulta->update([
                'ultimo_error' => 'FactuSmart no confirmó la operación de baja. Revisa el portal antes de repetirla.',
                'actualizado_en' => now('America/Lima'),
            ]);
        }
    }

    public function vincularTicket(object $documento, string $ticket, Usuario $actor): void
    {
        $consulta = DB::table('bajas_fiscales')->where('documento_id', $documento->id)
            ->where('estado', 'incierta')->where('intentado', 1)->whereNull('ticket');
        if (!(clone $consulta)->exists() || !$documento->external_id) {
            $this->error('La baja ya tiene ticket o no está pendiente de recuperación.');
        }

        try {
            $this->emisor($documento);
            $this->api->entorno();
            $estado = $this->api->estadoBaja($ticket);
        } catch (RuntimeException) {
            $this->error('No se pudo verificar el ticket en FactuSmart. Revisa el código y vuelve a consultar.');
        }
        if (($estado['ticket'] ?? null) !== $ticket
            || !in_array($documento->external_id, array_column((array) ($estado['documentos'] ?? []), 'external_id'), true)) {
            $this->error('El ticket consultado no incluye este comprobante.');
        }

        DB::transaction(function () use ($consulta, $ticket, $documento, $estado, $actor) {
            $cambios = $consulta->update([
                'ticket' => $ticket, 'estado' => ($estado['estado'] ?? '') === '09' ? 'rechazada' : 'enviada',
                'ultimo_error' => null, 'actualizado_en' => now('America/Lima'),
            ]);
            if ($cambios !== 1) {
                $this->error('La baja cambió. Actualiza el comprobante antes de volver a consultar.');
            }
            $this->evento($documento->id, $actor, 'ticket_recuperado', $ticket);
        });
    }

    private function emisor(object $documento): void
    {
        if ($this->api->ruc() !== $documento->ruc_emisor) {
            throw new RuntimeException('El comprobante pertenece a otro RUC emisor.');
        }
    }

    private function fallo(object $d, $consulta, Usuario $actor, string $mensaje, bool $corregible): void
    {
        $detalle = mb_substr($mensaje, 0, 300);
        $consulta->increment('fallos', 1, [
            'estado' => $d->external_id ? $d->estado : ($corregible ? 'error' : 'reintentar'),
            'ultimo_error' => $detalle, 'corregible' => $corregible && !$d->external_id,
        ]);
        $this->evento($d->id, $actor, 'error', $detalle);
    }

    private function evento(string $id, Usuario $actor, string $accion, string $mensaje): void
    {
        DB::table('eventos_fiscales')->insert([
            'documento_id' => $id, 'actor_id' => $actor->id, 'accion' => $accion, 'detalle' => $mensaje, 'fecha' => now('America/Lima'),
        ]);
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['comprobante' => $mensaje]);
    }
}
