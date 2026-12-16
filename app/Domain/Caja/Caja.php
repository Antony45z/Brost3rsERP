<?php

namespace App\Domain\Caja;

use App\Domain\Decimal;
use App\Models\Usuario;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Caja
{
    public const METODOS = ['efectivo', 'yape', 'plin', 'tarjeta'];

    public function abierta(bool $bloquear = false): ?object
    {
        if ($bloquear) {
            // La fila existe incluso cuando todavía no hay sesiones de caja.
            DB::table('metodos_pago')->where('codigo', 'efectivo')->lockForUpdate()->first();
        }
        $consulta = DB::table('caja_sesiones')->where('estado', 'abierta')->orderByDesc('id');

        return ($bloquear ? $consulta->lockForUpdate() : $consulta)->first();
    }

    public function exigirAbierta(): object
    {
        return $this->abierta(true) ?? throw ValidationException::withMessages(['caja' => 'Abre la caja antes de registrar la operación.']);
    }

    public function abrir(string $fondo, Usuario $actor): int
    {
        return DB::transaction(function () use ($fondo, $actor) {
            if ($this->abierta(true)) {
                throw ValidationException::withMessages(['caja' => 'Ya hay una caja abierta.']);
            }
            $fecha = now('America/Lima');

            return DB::table('caja_sesiones')->insertGetId([
                'fecha' => $fecha->toDateString(), 'hora_apertura' => $fecha->toTimeString(),
                'monto_apertura' => $fondo, 'usuario_apertura_id' => $actor->id,
            ]);
        }, 3);
    }

    public function efectivo(object $sesion): int
    {
        $neto = DB::table('movimientos_caja')->where('caja_sesion_id', $sesion->id)->where('metodo', 'efectivo')
            ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'ingreso' THEN monto ELSE -monto END), 0) AS neto")->first()->neto;

        return Decimal::entero($sesion->monto_apertura, 2) + Decimal::entero($neto, 2);
    }

    public function cerrar(int $id, string $contado, Usuario $actor): void
    {
        DB::transaction(function () use ($id, $contado, $actor) {
            $sesion = $this->exigirAbierta();
            if ((int) $sesion->id !== $id) {
                throw ValidationException::withMessages(['caja' => 'La sesión de caja cambió. Actualiza la pantalla.']);
            }
            $esperado = $this->efectivo($sesion);
            if (abs($esperado) > 9999999999 || abs(Decimal::entero($contado, 2) - $esperado) > 9999999999) {
                throw ValidationException::withMessages(['caja' => 'El efectivo esperado o la diferencia supera el límite de la caja.']);
            }
            DB::table('caja_sesiones')->where('id', $id)->update([
                'hora_cierre' => now('America/Lima')->toTimeString(), 'monto_esperado' => Decimal::sql($esperado, 2),
                'monto_cierre' => $contado, 'usuario_cierre_id' => $actor->id, 'estado' => 'cerrada',
            ]);
        }, 3);
    }

    public function registrar(int $sesion, string $tipo, string $metodo, string $monto, string $descripcion, Usuario $actor, array $origen = [], ?CarbonInterface $fecha = null): void
    {
        $fecha ??= now('America/Lima');
        DB::table('movimientos_caja')->insert([
            'caja_sesion_id' => $sesion, 'tipo' => $tipo, 'metodo' => $metodo, 'monto' => $monto,
            'descripcion' => $descripcion, 'fecha' => $fecha->toDateString(), 'hora' => $fecha->toTimeString(),
            'usuario_id' => $actor->id, 'usuario_nombre' => $actor->nombre, 'usuario_dni' => $actor->numero_documento,
        ] + $origen);
    }

    public function medios()
    {
        return DB::table('metodos_pago')->whereIn('codigo', self::METODOS)->where('activo', 1)->orderBy('nombre')->get();
    }

    public function qrNegocio()
    {
        return DB::table('medios_tesoreria')->whereNull('propietario_id')->where('activo', 1)->whereNotNull('qr_version')
            ->whereIn('tipo', ['yape', 'plin'])->orderBy('tipo')->orderBy('alias')->get(['id', 'alias', 'tipo', 'qr_version']);
    }
}
