<?php

namespace App\Domain\Acceso;

use App\Models\Usuario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class Autenticacion
{
    public function intentar(string $dni, string $password): array
    {
        return DB::transaction(function () use ($dni, $password) {
            $usuario = Usuario::where('numero_documento', $dni)->lockForUpdate()->first();
            $ahora = Carbon::now('UTC');
            $espera = $this->segundosRestantes($dni, $ahora);
            if ($espera > 0) {
                return [null, $espera];
            }

            $valida = Contrasena::verificar($password, $usuario?->password);
            $autorizado = $valida && $usuario->activo && in_array($usuario->rol?->nombre, ['admin', 'empleado', 'cocinero', 'camarero'], true);
            $this->auditar($dni, $usuario?->id, $autorizado ? 'ingreso' : 'fallido');

            return $autorizado ? [$usuario, 0] : [null, $this->segundosRestantes($dni, $ahora)];
        }, 3);
    }

    public function segundosRestantes(string $dni, Carbon $ahora): int
    {
        $accesos = DB::table('accesos_usuario')->where('dni', $dni);
        $ingreso = (clone $accesos)->where('evento', 'ingreso')->max('id');
        $desbloqueo = DB::table('desbloqueos_acceso')->where('dni', $dni)->max('ultimo_acceso_id');
        $quintoFallo = $accesos->where('evento', 'fallido')->where('id', '>', max($ingreso ?? 0, $desbloqueo ?? 0))
            ->where('fecha', '>', $ahora->copy()->subMinutes(15))->orderByDesc('fecha')->orderByDesc('id')
            ->offset(4)->value('fecha');

        return $quintoFallo ? max(1, Carbon::parse($quintoFallo, 'UTC')->addMinutes(15)->timestamp - $ahora->timestamp) : 0;
    }

    public function auditar(string $dni, ?int $id, string $evento): void
    {
        DB::table('accesos_usuario')->insert([
            'usuario_id' => $id, 'dni' => $dni, 'evento' => $evento, 'fecha' => Carbon::now('UTC'),
        ]);
    }
}
