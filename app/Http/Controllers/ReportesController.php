<?php

namespace App\Http\Controllers;

use App\Domain\Reportes\Consulta;
use App\Domain\Reportes\Groq;
use App\Models\Usuario;
use FPDF;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ReportesController extends Controller
{
    public const PLANTILLAS = [
        'ventas' => ['Ventas por día', 'ventas', ['dia'], ['total', 'operaciones']],
        'productos' => ['Productos más vendidos', 'productos', ['producto'], ['unidades', 'importe_bruto', 'costo_estimado', 'unidades_con_receta']],
        'inventario' => ['Stock por revisar', 'inventario', ['insumo', 'unidad'], ['disponible', 'reservado']],
        'mermas' => ['Mermas por insumo', 'mermas', ['insumo', 'unidad'], ['cantidad', 'costo_estimado']],
        'compras' => ['Compras por proveedor', 'compras', ['proveedor'], ['previsto', 'vigente']],
        'pagos_compra' => ['Pagos por proveedor', 'pagos_compra', ['proveedor'], ['egreso', 'reembolsos', 'neto']],
        'mesas' => ['Mesas más atendidas', 'mesas', ['mesa'], ['pedidos', 'total']],
        'caja' => ['Ingresos y egresos de caja', 'caja', ['dia'], ['ingresos', 'egresos', 'neto']],
    ];

    public function index(Request $request, ?int $reporte = null)
    {
        $actor = $request->user();
        abort_unless($actor->esOperador(), 403);
        $base = DB::table('reportes_generados')->where('usuario_id', $actor->id);
        $historial = (clone $base)->latest('id')->paginate(18, ['id', 'pregunta', 'estado', 'creado_en']);
        $actual = $reporte ? $base->where('id', $reporte)->first() : null;
        abort_if($reporte && !$actual, 404);
        $resultado = $actual?->resultado ? json_decode($actual->resultado, true) : null;
        $plantillas = self::PLANTILLAS;
        $etiquetas = Consulta::ETIQUETAS;
        $solicitud = (string) Str::uuid();
        $groq = (bool) config('services.groq.key');

        return view('reportes.index', compact('historial', 'actual', 'resultado', 'plantillas', 'etiquetas', 'solicitud', 'groq'));
    }

    public function generar(Request $request, Consulta $consulta, Groq $groq)
    {
        $actor = $request->user();
        abort_unless($actor->esOperador(), 403);
        $datos = $request->validate([
            'modo' => ['required', Rule::in(['texto', 'plantilla'])], 'pregunta' => ['required_if:modo,texto', 'nullable', 'string', 'max:1000'],
            'plantilla' => ['required_if:modo,plantilla', 'nullable', Rule::in(array_keys(self::PLANTILLAS))],
            'inicio' => ['nullable', 'date_format:Y-m-d'], 'fin' => ['nullable', 'date_format:Y-m-d'],
            'solicitud' => ['required', 'uuid'],
        ]);
        $usaIa = $datos['modo'] === 'texto';
        $pregunta = $usaIa ? $datos['pregunta'] : self::PLANTILLAS[$datos['plantilla']][0];
        if ($usaIa && (preg_match('/(?<!\d)\d{8,11}(?!\d)/u', $pregunta) || preg_match('/\b[^\s@]+@[^\s@]+\.[^\s@]+\b/u', $pregunta))) {
            throw ValidationException::withMessages(['pregunta' => 'Retira los números de documento, teléfonos o correos de la pregunta.']);
        }
        $ahora = now('America/Lima');
        [$id, $nuevo] = $this->reservar($datos, $pregunta, $usaIa, $actor, $ahora);
        if (!$nuevo) {
            return redirect()->route('reportes.detalle', $id);
        }
        $plan = $resultado = null;
        $mensaje = null;
        try {
            if ($usaIa) {
                $plan = $groq->plan($pregunta, $ahora->toDateString());
                if (is_string($plan['aclaracion'] ?? null)) {
                    throw ValidationException::withMessages(['reporte' => mb_substr($plan['aclaracion'], 0, 350)]);
                }
            } else {
                [, $area, $agrupar, $indicadores] = self::PLANTILLAS[$datos['plantilla']];
                $plan = compact('area', 'agrupar', 'indicadores') + ['bajo_minimo' => $area === 'inventario'];
            }
            foreach (['inicio', 'fin'] as $campo) {
                if (!empty($datos[$campo])) {
                    $plan[$campo] = $datos[$campo];
                }
            }
            $resultado = $consulta->ejecutar($plan);
            if ($usaIa && $resultado['filas']) {
                try {
                    $resultado['resumen'] = $groq->resumen($pregunta, $resultado);
                } catch (Throwable) {
                    $resultado['resumen'] = null;
                }
            }
        } catch (ValidationException $e) {
            $mensaje = $e->validator->errors()->first();
        } catch (Throwable) {
            $mensaje = $usaIa
                ? 'No se pudo generar el reporte personalizado. Puedes consultar los datos con los reportes rápidos.'
                : 'No se pudo consultar este reporte. Verifica las fechas e inténtalo de nuevo.';
        }

        DB::table('reportes_generados')->where('id', $id)->update([
            'estado' => $resultado ? 'completo' : 'error',
            'mensaje' => $mensaje ? mb_substr($mensaje, 0, 500) : null,
            'plan' => $resultado ? json_encode(array_intersect_key($plan, array_flip([
                'area', 'agrupar', 'indicadores', 'inicio', 'fin', 'producto', 'insumo', 'proveedor', 'mesa', 'bajo_minimo', 'orden', 'direccion', 'limite',
            ])), JSON_THROW_ON_ERROR) : null,
            'resultado' => $resultado ? json_encode($resultado, JSON_THROW_ON_ERROR) : null, 'terminado_en' => now('America/Lima'),
        ]);

        $respuesta = redirect()->route('reportes.detalle', $id);

        return $resultado ? $respuesta->with('estado', 'Reporte generado.') : $respuesta;
    }

    public function pdf(Request $request, int $reporte)
    {
        $actor = $request->user();
        abort_unless($actor->esOperador(), 403);
        $registro = DB::table('reportes_generados')->where('usuario_id', $actor->id)->where('id', $reporte)->where('estado', 'completo')->first();
        abort_unless($registro, 404);
        $resultado = json_decode($registro->resultado, true);
        abort_unless(isset($resultado['columnas'], $resultado['filas']), 404);
        $pdf = new FPDF();
        $pdf->SetTitle("Reporte {$reporte}");
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->MultiCell(0, 7, $this->texto($resultado['titulo']));
        $pdf->SetFont('Arial', '', 10);
        foreach ([$resultado['periodo'], $registro->pregunta, $resultado['resumen'] ?? null, $resultado['leyenda'] ?? null] as $nota) {
            if ($nota) {
                $pdf->MultiCell(0, 6, $this->texto($nota));
            }
        }
        $pdf->Ln(4);
        foreach ($resultado['filas'] as $fila) {
            $partes = [];
            foreach ($resultado['columnas'] as $columna) {
                $partes[] = (Consulta::ETIQUETAS[$columna] ?? $columna).' '.($fila[$columna] ?? '—');
            }
            $pdf->MultiCell(0, 6, $this->texto(implode(' · ', $partes)), 'B');
        }

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"reporte-{$reporte}.pdf\"",
        ]);
    }

    private function reservar(array $datos, string $pregunta, bool $usaIa, Usuario $actor, $ahora): array
    {
        return DB::transaction(function () use ($datos, $pregunta, $usaIa, $actor, $ahora) {
            DB::table('usuarios')->where('id', $actor->id)->lockForUpdate()->first();
            $huella = hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR));
            $anterior = DB::table('reportes_generados')->where('solicitud', $datos['solicitud'])->lockForUpdate()->first();
            if ($anterior) {
                abort_unless($anterior->usuario_id === $actor->id && hash_equals($anterior->huella, $huella), 409);

                return [$anterior->id, false];
            }
            $diario = DB::table('reportes_generados')->where('usuario_id', $actor->id)->where('usa_ia', 1)
                ->where('creado_en', '>=', $ahora->copy()->startOfDay());
            if ($usaIa && $diario->count() >= 20) {
                throw ValidationException::withMessages(['pregunta' => 'Alcanzaste las 20 consultas personalizadas de hoy. Puedes usar los reportes rápidos.']);
            }
            $id = DB::table('reportes_generados')->insertGetId([
                'solicitud' => $datos['solicitud'], 'huella' => $huella, 'usuario_id' => $actor->id, 'pregunta' => $pregunta,
                'usa_ia' => $usaIa, 'modelo' => $usaIa ? config('services.groq.model') : null, 'creado_en' => $ahora,
            ]);

            return [$id, true];
        }, 3);
    }

    private function texto(string $valor): string
    {
        return mb_convert_encoding($valor, 'Windows-1252', 'UTF-8');
    }
}
