<?php

namespace App\Domain\Personal;

use App\Models\Usuario;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Contratos
{
    public function __construct(private ArchivoLaboral $archivos) {}

    public function guardar(int $empleado, ?int $id, array $datos, ?UploadedFile $archivo, Usuario $actor): int
    {
        return DB::transaction(function () use ($empleado, $id, $datos, $archivo, $actor) {
            abort_unless(DB::table('usuarios')->where('id', $empleado)->lockForUpdate()->first(), 404);
            $fecha = now('America/Lima');
            $actual = $id ? $this->contrato($id, $empleado) : null;
            if ($actual && $actual->estado !== 'activo') {
                $this->error('El contrato ya está finalizado.');
            }
            $condiciones = ['codigo', 'cargo', 'tipo', 'inicio', 'fin', 'sueldo'];
            if ($actual && DB::table('periodos_laborales')->where('contrato_id', $id)->exists()) {
                foreach ($condiciones as $campo) {
                    if ($campo === 'sueldo' ? !BigDecimal::of($datos[$campo])->isEqualTo($actual->$campo) : ($datos[$campo] ?? null) !== $actual->$campo) {
                        $this->error('El contrato ya tiene períodos registrados. Conserva sus condiciones y registra una renovación.');
                    }
                }
            }
            $fin = $datos['fin'] ?? null;
            $solapado = DB::table('contratos_empleado')->where('empleado_id', $empleado)->where('id', '<>', $id ?? 0)
                ->where('inicio', '<=', $fin ?? '9999-12-31')->where(fn ($q) => $q->whereNull('fin')->orWhere('fin', '>=', $datos['inicio']))->exists();
            if ($solapado) {
                $this->error('Las fechas se superponen con otro contrato del empleado.');
            }
            $documento = $this->archivos->guardar($archivo, $actor, soloPdf: true);
            $valores = $datos + [
                'empleado_id' => $empleado, 'documento_id' => $documento ?? $actual?->documento_id,
                'actualizado_en' => $fecha, 'actualizado_por' => $actor->id,
            ];
            if ($actual) {
                DB::table('contratos_empleado')->where('id', $id)->update($valores);
            } else {
                $id = DB::table('contratos_empleado')->insertGetId($valores + ['creado_en' => $fecha, 'creado_por' => $actor->id]);
            }
            if ($documento) {
                DB::table('documentos_contrato')->insert([
                    'contrato_id' => $id, 'archivo_id' => $documento, 'creado_por' => $actor->id, 'creado_en' => $fecha,
                ]);
            }

            return $id;
        }, 3);
    }

    public function finalizar(int $empleado, int $id, string $fin, Usuario $actor): void
    {
        DB::transaction(function () use ($empleado, $id, $fin, $actor) {
            DB::table('usuarios')->where('id', $empleado)->lockForUpdate()->first();
            $contrato = $this->contrato($id, $empleado);
            if ($contrato->estado !== 'activo' || $fin < $contrato->inicio || ($contrato->fin && $fin > $contrato->fin)
                || DB::table('periodos_laborales')->where('contrato_id', $id)->where('mes', '>', substr($fin, 0, 7))->exists()) {
                $this->error('La fecha de finalización contradice el contrato o sus períodos registrados.');
            }
            DB::table('contratos_empleado')->where('id', $id)->update([
                'fin' => $fin, 'estado' => 'finalizado', 'actualizado_por' => $actor->id, 'actualizado_en' => now('America/Lima'),
            ]);
        }, 3);
    }

    public function periodo(int $empleado, int $id, string $mes, string $importe, Usuario $actor): int
    {
        return DB::transaction(function () use ($empleado, $id, $mes, $importe, $actor) {
            DB::table('usuarios')->where('id', $empleado)->lockForUpdate()->first();
            $contrato = $this->contrato($id, $empleado);
            $inicio = CarbonImmutable::parse($mes.'-01', 'America/Lima');
            if ($contrato->inicio > $inicio->endOfMonth()->toDateString() || ($contrato->fin && $contrato->fin < $inicio->toDateString())) {
                $this->error('El mes no coincide con la vigencia del contrato.');
            }
            $actual = DB::table('periodos_laborales')->where('contrato_id', $id)->where('mes', $mes)->lockForUpdate()->first();
            $fecha = now('America/Lima');
            $campos = ['importe' => $importe, 'actualizado_por' => $actor->id, 'actualizado_en' => $fecha];
            if ($actual) {
                if (DB::table('pagos_empleado')->where('periodo_id', $actual->id)->exists()) {
                    $this->error('El período tiene pagos registrados y su importe no puede cambiar.');
                }
                DB::table('periodos_laborales')->where('id', $actual->id)->update($campos);

                return $actual->id;
            }

            return DB::table('periodos_laborales')->insertGetId($campos + [
                'contrato_id' => $id, 'mes' => $mes, 'creado_por' => $actor->id, 'creado_en' => $fecha,
            ]);
        }, 3);
    }

    private function contrato(int $id, int $empleado): object
    {
        $contrato = DB::table('contratos_empleado')->where('id', $id)->where('empleado_id', $empleado)->lockForUpdate()->first();
        abort_unless($contrato, 404);

        return $contrato;
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['contrato' => $mensaje]);
    }
}
