<?php

namespace App\Domain\Personal;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Asistencia
{
    public const ANTES = 15;
    public const TOLERANCIA = 10;
    public const DIAS = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    public function estado(int $usuario, CarbonImmutable $ahora): array
    {
        $abierta = DB::table('asistencias')->where('usuario_id', $usuario)->whereNull('salida')->latest('id')->first();
        $hoy = $ahora->setTimezone('America/Lima')->startOfDay();
        $horarios = DB::table('horarios_empleado')->where('usuario_id', $usuario)->get()->keyBy('dia');
        $marcados = DB::table('asistencias')->where('usuario_id', $usuario)
            ->whereBetween('fecha_turno', [$hoy->subDay()->toDateString(), $hoy->addDays(7)->toDateString()])
            ->pluck('fecha_turno')->all();
        $vigente = $siguiente = null;
        for ($offset = -1; $offset <= 7; $offset++) {
            $dia = $hoy->addDays($offset);
            $fecha = $dia->toDateString();
            $horario = $horarios->get($dia->dayOfWeekIso);
            if (!$horario || in_array($fecha, $marcados, true)) {
                continue;
            }
            $inicio = $dia->setTimeFromTimeString($horario->entrada);
            $fin = $dia->setTimeFromTimeString($horario->salida);
            if ($fin < $inicio) {
                $fin = $fin->addDay();
            }
            if ($ahora >= $fin) {
                continue;
            }
            $desde = $inicio->subMinutes(self::ANTES);
            $turno = compact('fecha', 'inicio', 'fin', 'desde');
            if ($ahora >= $desde && !$vigente) {
                $vigente = $turno;
            } elseif (!$siguiente) {
                $siguiente = $turno;
            }
        }

        return compact('abierta', 'vigente', 'siguiente');
    }

    public function marcar(int $usuario, string $accion): void
    {
        DB::transaction(function () use ($usuario, $accion) {
            abort_unless(DB::table('usuarios')->where('id', $usuario)->lockForUpdate()->first()?->activo, 403);
            $ahora = CarbonImmutable::now('UTC')->startOfSecond();
            $estado = $this->estado($usuario, $ahora);
            $abierta = $estado['abierta'];
            if ($accion === 'salida') {
                if (!$abierta || $ahora < CarbonImmutable::parse($abierta->entrada, 'UTC')) {
                    throw ValidationException::withMessages(['asistencia' => 'Primero registra tu entrada.']);
                }
                DB::table('asistencias')->where('id', $abierta->id)->update(['salida' => $ahora]);
                return;
            }
            if ($abierta || !$estado['vigente']) {
                throw ValidationException::withMessages(['asistencia' => $abierta
                    ? 'Ya tienes una entrada abierta.'
                    : 'Puedes marcar entrada desde 15 minutos antes del inicio de tu turno y hasta que termine.']);
            }
            $turno = $estado['vigente'];
            DB::table('asistencias')->insert([
                'usuario_id' => $usuario, 'fecha_turno' => $turno['fecha'], 'entrada' => $ahora,
                'prevista_entrada' => $turno['inicio']->utc(), 'prevista_salida' => $turno['fin']->utc(),
                'tolerancia_minutos' => self::TOLERANCIA,
            ]);
        }, 3);
    }

    public function historial(int $usuario)
    {
        return DB::table('asistencias')->where('usuario_id', $usuario)->orderByDesc('fecha_turno')->paginate(30)
            ->through(function ($fila) {
                $fila->ingreso = CarbonImmutable::parse($fila->entrada, 'UTC')->setTimezone('America/Lima');
                $fila->egreso = $fila->salida ? CarbonImmutable::parse($fila->salida, 'UTC')->setTimezone('America/Lima') : null;
                $prevista = $fila->prevista_entrada ? CarbonImmutable::parse($fila->prevista_entrada, 'UTC') : null;
                $tarde = $prevista ? (int) $prevista->diffInMinutes($fila->ingreso) : null;
                $fila->estado = match (true) {
                    $tarde === null => 'Sin horario',
                    $tarde > $fila->tolerancia_minutos => "Tardanza de {$tarde} min",
                    $fila->ingreso > $prevista => 'Dentro de la tolerancia',
                    default => 'Puntual',
                };
                $fila->anticipacion = $fila->egreso && $fila->prevista_salida
                    ? max(0, (int) $fila->egreso->diffInMinutes(CarbonImmutable::parse($fila->prevista_salida, 'UTC'))) : null;

                return $fila;
            });
    }
}
