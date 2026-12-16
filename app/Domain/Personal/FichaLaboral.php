<?php

namespace App\Domain\Personal;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

final class FichaLaboral
{
    public function datos(int $empleado, ?int $contrato = null): array
    {
        $contratos = DB::table('contratos_empleado')->where('empleado_id', $empleado)->latest('inicio')->get();
        $actual = $contrato ? $contratos->firstWhere('id', $contrato) : null;
        abort_if($contrato && !$actual, 404);
        $periodos = DB::table('periodos_laborales as p')->join('contratos_empleado as c', 'c.id', '=', 'p.contrato_id')
            ->where('c.empleado_id', $empleado)->select('p.*', 'c.codigo')
            ->selectSub(DB::table('pagos_empleado as e')->whereColumn('e.periodo_id', 'p.id')->where('e.estado', 'confirmado')
                ->selectRaw('COALESCE(SUM(e.monto), 0)'), 'pagado')
            ->selectSub(DB::table('pagos_empleado as e')->whereColumn('e.periodo_id', 'p.id')->selectRaw('COUNT(*)'), 'registros_pago')
            ->orderByDesc('p.mes')->get();
        $pagos = DB::table('pagos_empleado as e')->join('periodos_laborales as p', 'p.id', '=', 'e.periodo_id')
            ->whereIn('p.id', $periodos->pluck('id'))->latest('e.id')->get(['e.*', 'p.mes']);
        $medios = DB::table('medios_tesoreria')->where('activo', 1)
            ->where(fn ($q) => $q->whereNull('propietario_id')->orWhere('propietario_id', $empleado))
            ->orderBy('alias')->get(['id', 'alias', 'tipo', 'propietario_id']);
        $archivos = DB::table('documentos_contrato as d')->join('archivos_laborales as a', 'a.id', '=', 'd.archivo_id')
            ->whereIn('d.contrato_id', $contratos->pluck('id'))->orderByDesc('d.id')->get(['d.*', 'a.nombre'])->groupBy('contrato_id');

        $destinos = DB::table('medios_tesoreria')->where('propietario_id', $empleado)->orderBy('alias')
            ->get(['id', 'alias', 'tipo', 'titular', 'banco', 'numero_cuenta', 'cci', 'telefono', 'activo', 'qr_version']);
        $resumen = ['importe' => BigDecimal::zero(), 'pagado' => BigDecimal::zero(), 'saldo' => BigDecimal::zero()];
        foreach ($periodos as $periodo) {
            $periodo->saldo = BigDecimal::max(0, BigDecimal::of($periodo->importe)->minus($periodo->pagado));
            $resumen['importe'] = $resumen['importe']->plus($periodo->importe);
            $resumen['pagado'] = $resumen['pagado']->plus($periodo->pagado);
            $resumen['saldo'] = $resumen['saldo']->plus($periodo->saldo);
        }

        return compact('contratos', 'actual', 'periodos', 'pagos', 'medios', 'archivos', 'destinos', 'resumen');
    }
}
