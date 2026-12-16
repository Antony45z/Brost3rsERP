<?php

namespace App\Domain\Inventario;

use App\Models\Usuario;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Preparacion
{
    public function __construct(private Kardex $kardex) {}

    public function plantilla(?int $id, array $datos, array $lineas, Usuario $actor): int
    {
        return DB::transaction(function () use ($id, $datos, $lineas, $actor) {
            $campos = [
                'nombre' => $datos['nombre'], 'activo' => $datos['activo'], 'actualizado_por' => $actor->id, 'actualizado_en' => now('America/Lima'),
            ];
            if ($id) {
                $actual = DB::table('preparacion_plantillas')->where('id', $id)->lockForUpdate()->first();
                abort_unless($actual, 404);
                if ($actual->version != $datos['version']) {
                    $this->error('La plantilla cambió. Actualiza la página.');
                }
                DB::table('preparacion_plantillas')->where('id', $id)->increment('version', 1, $campos);
                DB::table('preparacion_plantilla_lineas')->where('plantilla_id', $id)->delete();
            } else {
                $id = DB::table('preparacion_plantillas')->insertGetId($campos + ['creado_por' => $actor->id]);
            }
            $insumos = DB::table('insumos')->whereIn('id', array_column($lineas, 'insumo_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $origenes = $resultados = 0;
            $porcentaje = BigDecimal::zero();
            foreach ($lineas as $linea) {
                $insumo = $insumos->get($linea['insumo_id']);
                if (!$insumo?->activo) {
                    $this->error('Selecciona insumos activos.');
                }
                $this->cantidad(BigDecimal::of($linea['cantidad']), (bool) $insumo->indivisible);
                $origen = $linea['rol'] === 'origen';
                $costo = !$origen ? BigDecimal::of($linea['costo_porcentaje'] ?? 0) : BigDecimal::zero();
                $porcentaje = $porcentaje->plus($costo);
                $origenes += (int) $origen;
                $resultados += (int) !$origen;
                DB::table('preparacion_plantilla_lineas')->insert(array_replace($linea, ['plantilla_id' => $id, 'costo_porcentaje' => (string) $costo]));
            }
            if ($origenes < 1 || $resultados < 1 || !$porcentaje->isEqualTo(100)) {
                $this->error('Configura al menos un origen y un resultado. El reparto de costo de los resultados debe sumar 100 %.');
            }

            return $id;
        }, 3);
    }

    public function ejecutar(int $id, array $datos, Usuario $actor): int
    {
        return DB::transaction(function () use ($id, $datos, $actor) {
            $plantilla = DB::table('preparacion_plantillas')->where('id', $id)->lockForUpdate()->first();
            abort_unless($plantilla, 404);
            $huella = hash('sha256', json_encode([$id, $datos], JSON_THROW_ON_ERROR));
            $anterior = DB::table('preparaciones_inventario')->where('solicitud', $datos['solicitud'])->lockForUpdate()->first();
            if ($anterior) {
                if ($anterior->usuario_id != $actor->id || !hash_equals($anterior->huella, $huella)) {
                    $this->error('La solicitud ya fue utilizada con otros datos.');
                }

                return $anterior->id;
            }
            if (!$plantilla->activo || $plantilla->version != $datos['version']) {
                $this->error('La plantilla cambió o está inactiva.');
            }
            $filas = DB::table('preparacion_plantilla_lineas')->where('plantilla_id', $id)->orderBy('insumo_id')->get();
            $insumos = DB::table('insumos as i')->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')
                ->whereIn('i.id', $filas->pluck('insumo_id'))->orderBy('i.id')->lockForUpdate()->get(['i.*', 'u.abreviatura'])->keyBy('id');
            $resultados = $datos['resultados'];
            $lote = BigDecimal::of($datos['cantidad']);
            $total = BigDecimal::zero();
            $detalle = [];
            foreach ($filas as $fila) {
                $insumo = $insumos->get($fila->insumo_id);
                if (!$insumo?->activo) {
                    $this->error('Hay un insumo de la plantilla inactivo.');
                }
                $esperada = $this->cantidad(BigDecimal::of($fila->cantidad)->multipliedBy($lote), (bool) $insumo->indivisible);
                $origen = $fila->rol === 'origen';
                $real = $origen ? $esperada : $this->resultado($insumo, $resultados, $esperada, $datos['notas'] ?? null);
                $costo = $real->multipliedBy($insumo->costo_unitario);
                if ($origen) {
                    $total = $total->plus($costo);
                }
                $detalle[] = compact('insumo', 'fila', 'esperada', 'real', 'origen', 'costo');
            }
            if ($detalle === [] || count($resultados) !== $filas->where('rol', 'resultado')->count() || $total->isGreaterThan('9999999999.9999')) {
                $this->error('Revisa los resultados y el costo total de la preparación.');
            }
            $operacion = DB::table('preparaciones_inventario')->insertGetId([
                'plantilla_id' => $id, 'plantilla_version' => $plantilla->version, 'nombre' => $plantilla->nombre,
                'cantidad' => (string) $lote, 'solicitud' => $datos['solicitud'], 'huella' => $huella,
                'costo_total' => (string) $total->toScale(4, RoundingMode::HalfUp), 'notas' => $datos['notas'] ?? null,
                'usuario_id' => $actor->id, 'usuario_nombre' => $actor->nombre, 'fecha' => now('America/Lima'),
            ]);
            foreach ($detalle as $registro) {
                ['insumo' => $insumo, 'fila' => $fila, 'esperada' => $esperada, 'real' => $real, 'origen' => $origen, 'costo' => $costo] = $registro;
                if (!$origen) {
                    $costo = $total->multipliedBy($fila->costo_porcentaje)->dividedBy(100, 4, RoundingMode::HalfUp);
                }
                DB::table('preparacion_inventario_lineas')->insert([
                    'preparacion_id' => $operacion, 'insumo_id' => $insumo->id, 'nombre' => mb_substr($insumo->nombre, 0, 100),
                    'unidad' => $insumo->abreviatura, 'rol' => $fila->rol, 'cantidad' => (string) $real,
                    'esperada' => (string) $esperada, 'costo' => (string) $costo->toScale(4, RoundingMode::HalfUp),
                ]);
                if ($real->isZero()) {
                    continue;
                }
                $this->kardex->registrar($insumo->id, $origen ? 'salida' : 'entrada', (string) $real, "Preparación #{$operacion} · {$plantilla->nombre}",
                    $actor->id, ['preparacion_id' => $operacion]);
                if (!$origen) {
                    $stock = BigDecimal::of($insumo->stock);
                    $promedio = $stock->multipliedBy($insumo->costo_unitario)->plus($costo)->dividedBy($stock->plus($real), 2, RoundingMode::HalfUp);
                    if ($promedio->isGreaterThan('99999999.99')) {
                        $this->error('El costo unitario del resultado supera el máximo.');
                    }
                    DB::table('insumos')->where('id', $insumo->id)->update(['costo_unitario' => (string) $promedio]);
                }
            }

            return $operacion;
        }, 3);
    }

    public function cortes(array $ids, Usuario $actor): void
    {
        [$entero, $medio, $pecho, $pierna] = $ids;
        DB::transaction(function () use ($ids, $entero, $medio, $pecho, $pierna, $actor) {
            $insumos = DB::table('insumos as i')->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')
                ->whereIn('i.id', $ids)->where('i.activo', 1)->orderBy('i.id')->lockForUpdate()->get(['i.*', 'u.abreviatura']);
            if ($insumos->count() !== 4) {
                $this->error('Selecciona cuatro insumos distintos y activos.');
            }
            foreach ($insumos as $insumo) {
                if (!in_array(mb_strtolower($insumo->abreviatura), ['unidad', 'unid', 'und', 'u'], true) || $insumo->reservado != 0
                    || !BigDecimal::of($insumo->stock)->isEqualTo(BigDecimal::of($insumo->stock)->toScale(0, RoundingMode::Down))) {
                    $this->error('Los cortes requieren insumos por unidad, existencias enteras y sin reservas abiertas.');
                }
                DB::table('insumos')->where('id', $insumo->id)->update(['indivisible' => 1]);
            }
            foreach ([
                ['Pollo · cortar en mitades', $entero, [$medio], 2],
                ['Pollo · trozado completo', $entero, [$pecho, $pierna], 2],
                ['Pollo · trozar un medio', $medio, [$pecho, $pierna], 1],
            ] as [$nombre, $fuente, $salidas, $cantidad]) {
                if (DB::table('preparacion_plantillas')->where('nombre', $nombre)->exists()) {
                    $this->error('Ya existen plantillas de pollo. Puedes editarlas desde Preparación.');
                }
                $lineas = [['rol' => 'origen', 'insumo_id' => $fuente, 'cantidad' => 1]];
                foreach ($salidas as $insumo) {
                    $lineas[] = ['rol' => 'resultado', 'insumo_id' => $insumo, 'cantidad' => $cantidad, 'costo_porcentaje' => intdiv(100, count($salidas))];
                }
                $this->plantilla(null, ['nombre' => $nombre, 'activo' => true], $lineas, $actor);
            }
        }, 3);
    }

    private function resultado(object $insumo, array $resultados, BigDecimal $esperada, ?string $nota): BigDecimal
    {
        if (!isset($resultados[$insumo->id])) {
            $this->error('Completa todos los rendimientos de la preparación.');
        }
        $real = $this->cantidad(BigDecimal::of($resultados[$insumo->id]), (bool) $insumo->indivisible);
        if ($real->isGreaterThan($esperada) || ($real->isLessThan($esperada) && !$nota)) {
            $this->error('Revisa los resultados. Si obtuviste menos de lo previsto, indica el motivo.');
        }

        return $real;
    }

    private function cantidad(BigDecimal $cantidad, bool $indivisible): BigDecimal
    {
        if ($cantidad->isGreaterThan('999999999.999')) {
            $this->error('La cantidad supera el máximo de inventario.');
        }
        try {
            return $cantidad->toScale($indivisible ? 0 : 3);
        } catch (RoundingNecessaryException) {
            $this->error('El rendimiento excede la precisión permitida, o incluye fracciones de un insumo indivisible.');
        }
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['preparacion' => $mensaje]);
    }
}
