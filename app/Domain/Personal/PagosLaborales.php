<?php

namespace App\Domain\Personal;

use App\Domain\Caja\Caja;
use App\Models\Usuario;
use Brick\Math\BigDecimal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PagosLaborales
{
    public const METODOS = ['efectivo', 'transferencia', 'yape', 'plin'];

    public function __construct(private Caja $caja, private ArchivoLaboral $archivos, private Constancia $constancia) {}

    public function pagar(int $empleado, int $periodo, array $datos, ?UploadedFile $archivo, Usuario $actor): int
    {
        return DB::transaction(function () use ($empleado, $periodo, $datos, $archivo, $actor) {
            $efectivo = $datos['metodo'] === 'efectivo';
            $sesion = $efectivo ? $this->caja->abierta(true) : null;
            $cuenta = DB::table('usuarios')->where('id', $empleado)->lockForUpdate()->first();
            abort_unless($cuenta, 404);
            $huella = hash('sha256', json_encode([$empleado, $periodo, $datos, $archivo ? hash_file('sha256', $archivo->getRealPath()) : null], JSON_THROW_ON_ERROR));
            $enviado = DB::table('pagos_empleado')->where('idempotencia', $datos['idempotencia'])->lockForUpdate()->first();
            if ($enviado) {
                if ($enviado->registrado_por != $actor->id || !hash_equals($enviado->huella, $huella)) {
                    $this->error('La solicitud ya se utilizó con otros datos.');
                }
                return $enviado->id;
            }
            $actual = DB::table('periodos_laborales as p')->join('contratos_empleado as c', 'c.id', '=', 'p.contrato_id')
                ->where('p.id', $periodo)->where('c.empleado_id', $empleado)->lockForUpdate()->first(['p.*', 'c.codigo', 'c.cargo', 'c.sueldo']);
            abort_unless($actual, 404);
            $pagado = DB::table('pagos_empleado')->where('periodo_id', $periodo)->where('estado', 'confirmado')->sum('monto');
            if (BigDecimal::of($datos['monto'])->plus($pagado)->isGreaterThan($actual->importe)) {
                $this->error('El pago supera el saldo disponible del período.');
            }
            $origen = $destino = null;
            if ($efectivo) {
                if (!$sesion || !empty($datos['origen_id']) || !empty($datos['destino_id'])) {
                    $this->error('El efectivo requiere una caja abierta y no usa cuentas de tesorería.');
                }
            } else {
                $tipo = $datos['metodo'] === 'transferencia' ? 'banco' : $datos['metodo'];
                $medios = DB::table('medios_tesoreria')->whereIn('id', [$datos['origen_id'] ?? 0, $datos['destino_id'] ?? 0])
                    ->where('tipo', $tipo)->where('activo', 1)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $origen = $medios->get($datos['origen_id'] ?? 0);
                $destino = $medios->get($datos['destino_id'] ?? 0);
                if (!$origen || $origen->propietario_id !== null || !$destino || $destino->propietario_id != $empleado || !$archivo || empty($datos['referencia'])) {
                    $this->error('Verifica las cuentas, referencia y voucher del pago externo.');
                }
                if (DB::table('pagos_empleado')->where('origen_id', $origen->id)->where('referencia_activa', $datos['referencia'])->exists()) {
                    $this->error('Ya existe un pago activo con la misma referencia.');
                }
            }

            $fecha = now('America/Lima');
            $registro = [
                'periodo_id' => $periodo, 'tipo' => $datos['tipo'], 'monto' => $datos['monto'], 'metodo' => $datos['metodo'],
                'origen_id' => $origen?->id, 'destino_id' => $destino?->id,
                'origen_resumen' => $this->resumen($origen), 'destino_resumen' => $this->resumen($destino),
                'contrato_resumen' => "{$actual->codigo} · {$actual->cargo} · {$actual->mes} · {$cuenta->nombre} · DNI {$cuenta->numero_documento} · sueldo S/ {$actual->sueldo}",
                'referencia' => $datos['referencia'] ?? null, 'comprobante_id' => $this->archivos->guardar($archivo, $actor),
                'idempotencia' => $datos['idempotencia'], 'huella' => $huella, 'fecha' => $fecha,
                'registrado_por' => $actor->id, 'registrado_por_nombre' => $actor->nombre,
            ];
            $id = DB::table('pagos_empleado')->insertGetId($registro);
            $pago = DB::table('pagos_empleado')->where('id', $id)->first();
            $this->movimiento($pago, false, $sesion, $actor);
            $this->constancia->conservar($pago);

            return $id;
        }, 3);
    }

    public function anular(int $empleado, int $id, string $motivo, Usuario $actor): void
    {
        DB::transaction(function () use ($empleado, $id, $motivo, $actor) {
            $inicial = DB::table('pagos_empleado as p')->join('periodos_laborales as l', 'l.id', '=', 'p.periodo_id')
                ->join('contratos_empleado as c', 'c.id', '=', 'l.contrato_id')->where('p.id', $id)
                ->where('c.empleado_id', $empleado)->first(['p.metodo', 'p.estado', 'p.periodo_id']);
            abort_unless($inicial, 404);
            if ($inicial->estado === 'anulado') {
                return;
            }
            $sesion = $inicial->metodo === 'efectivo' ? $this->caja->exigirAbierta() : null;
            DB::table('usuarios')->where('id', $empleado)->lockForUpdate()->first();
            DB::table('periodos_laborales')->where('id', $inicial->periodo_id)->lockForUpdate()->first();
            $pago = DB::table('pagos_empleado')->where('id', $id)->lockForUpdate()->first();
            if ($pago->estado === 'anulado') {
                return;
            }
            $this->constancia->conservar($pago);
            DB::table('pagos_empleado')->where('id', $id)->update([
                'estado' => 'anulado', 'anulado_por' => $actor->id, 'anulado_en' => now('America/Lima'), 'anulacion_motivo' => $motivo,
            ]);
            $pago = DB::table('pagos_empleado')->where('id', $id)->first();
            $this->movimiento($pago, true, $sesion, $actor);
            $this->constancia->conservar($pago);
        }, 3);
    }

    private function movimiento(object $pago, bool $reversion, ?object $sesion, Usuario $actor): void
    {
        DB::table('movimientos_tesoreria')->insert([
            'pago_empleado_id' => $pago->id, 'tipo' => $reversion ? 'reversion' : 'egreso', 'monto' => $pago->monto,
            'metodo' => $pago->metodo, 'origen_id' => $pago->origen_id, 'destino_id' => $pago->destino_id,
            'usuario_id' => $actor->id, 'usuario_nombre' => $actor->nombre, 'fecha' => now('America/Lima'),
        ]);
        if ($sesion) {
            $texto = ($reversion ? 'Reversión de pago' : 'Pago laboral')." #{$pago->id}";
            $this->caja->registrar($sesion->id, $reversion ? 'ingreso' : 'egreso', 'efectivo', $pago->monto, $texto, $actor, ['pago_empleado_id' => $pago->id]);
        }
    }

    private function resumen(?object $medio): ?string
    {
        if (!$medio) {
            return null;
        }
        $numero = $medio->cci ?: ($medio->numero_cuenta ?: $medio->telefono);

        return "{$medio->alias} · {$medio->titular} · {$medio->tipo} · ".substr($numero ?? '', -4);
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['pago' => $mensaje]);
    }
}
