<?php

namespace App\Domain\Inventario;

use Illuminate\Support\Facades\DB;

final class AlertasStock
{
    public function sincronizar(): void
    {
        DB::transaction(function () {
            DB::table('notificaciones_lock')->where('id', 1)->lockForUpdate()->first();
            $bajos = DB::table('insumos')->where('activo', 1)->whereRaw('stock - reservado < stock_minimo')
                ->orderBy('id')->get(['id', 'nombre'])->keyBy('id');
            $estados = DB::table('stock_alerta_estado')->get()->keyBy('insumo_id');
            $usuarios = DB::table('usuarios as u')->join('roles as r', 'r.id', '=', 'u.rol_id')
                ->where('u.activo', 1)->whereIn('r.nombre', ['admin', 'empleado'])->pluck('u.id');
            $ahora = now('America/Lima');
            foreach ($estados as $estado) {
                if ($estado->activa && !$bajos->has($estado->insumo_id)) {
                    DB::table('stock_alerta_estado')->where('insumo_id', $estado->insumo_id)->update(['activa' => 0]);
                    DB::table('notificaciones_stock')->where('insumo_id', $estado->insumo_id)->where('episodio', $estado->episodio)->update(['resuelta' => 1]);
                }
            }
            foreach ($bajos as $insumo) {
                $estado = $estados->get($insumo->id);
                if ($estado?->activa) {
                    continue;
                }
                $episodio = ($estado->episodio ?? 0) + 1;
                DB::table('stock_alerta_estado')->updateOrInsert(['insumo_id' => $insumo->id], ['activa' => 1, 'episodio' => $episodio]);
                foreach ($usuarios as $usuario) {
                    DB::table('notificaciones_stock')->insertOrIgnore([
                        'usuario_id' => $usuario, 'insumo_id' => $insumo->id, 'episodio' => $episodio,
                        'mensaje' => "El saldo disponible de {$insumo->nombre} está por debajo del mínimo.", 'fecha' => $ahora,
                    ]);
                }
            }
        }, 3);
    }
}
