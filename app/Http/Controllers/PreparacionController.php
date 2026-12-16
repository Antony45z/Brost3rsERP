<?php

namespace App\Http\Controllers;

use App\Domain\Inventario\Preparacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class PreparacionController extends Controller
{
    private const CANTIDAD = 'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,3})?\z/';

    public function index(Request $request)
    {
        abort_unless($request->user()->puedePreparar(), 403);
        $plantillas = DB::table('preparacion_plantillas')->when(!$request->user()->esOperador(), fn ($q) => $q->where('activo', 1))
            ->orderBy('nombre')->get();
        $insumos = $this->insumos();
        $historial = DB::table('preparaciones_inventario')->latest('id')->paginate(20);
        $lineas = DB::table('preparacion_inventario_lineas')->whereIn('preparacion_id', $historial->pluck('id'))->get()->groupBy('preparacion_id');

        $id = $request->validate(['plantilla' => ['nullable', 'integer', 'min:1']])['plantilla'] ?? null;
        $plantillaSeleccionada = $id ? $plantillas->firstWhere('id', $id) : $plantillas->firstWhere('activo', 1);
        abort_if($id && !$plantillaSeleccionada, 404);
        $seleccion = $plantillaSeleccionada?->activo ? $this->datosLote((int) $plantillaSeleccionada->id) : null;
        $composicion = $this->lineasPlantilla()->whereIn('p.plantilla_id', $plantillas->pluck('id'))
            ->orderBy('p.id')->get(['p.plantilla_id', 'p.rol', 'p.cantidad', 'i.nombre', 'u.abreviatura'])->groupBy('plantilla_id');

        return view('preparacion.index', compact('plantillas', 'plantillaSeleccionada', 'composicion', 'insumos', 'historial', 'lineas', 'seleccion'));
    }

    public function editar(Request $request, ?int $plantilla = null)
    {
        abort_unless($request->user()->esOperador(), 403);
        $actual = $plantilla ? DB::table('preparacion_plantillas')->where('id', $plantilla)->first() : null;
        abort_if($plantilla && !$actual, 404);
        $lineas = $plantilla ? DB::table('preparacion_plantilla_lineas')->where('plantilla_id', $plantilla)->orderBy('id')->get()
            ->map(fn ($fila) => (array) $fila)->all() : [[], []];
        $insumos = $this->insumos();

        return view('preparacion.plantilla', compact('actual', 'lineas', 'insumos'));
    }

    public function guardar(Request $request, Preparacion $preparacion, ?int $plantilla = null)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100', Rule::unique('preparacion_plantillas')->ignore($plantilla)],
            'version' => [$plantilla ? 'required' : 'nullable', 'integer', 'min:1'], 'activo' => ['sometimes', 'accepted'],
            'lineas' => ['required', 'array', 'max:40'], 'lineas.*' => ['array:insumo_id,rol,cantidad,costo_porcentaje'],
        ]);
        $filas = array_filter($datos['lineas'], fn ($fila) => isset($fila['insumo_id']) || isset($fila['cantidad']));
        Validator::make(['lineas' => $filas], [
            'lineas.*.insumo_id' => ['required', 'integer', 'min:1', 'distinct'], 'lineas.*.rol' => ['required', Rule::in(['origen', 'resultado'])],
            'lineas.*.cantidad' => ['required', self::CANTIDAD, 'numeric', 'gt:0'],
            'lineas.*.costo_porcentaje' => ['nullable', 'regex:/\A[0-9]{1,3}(?:\.[0-9]{1,4})?\z/', 'numeric', 'between:0,100'],
        ])->validate();
        $id = $preparacion->plantilla($plantilla, array_replace($datos, ['activo' => $request->boolean('activo')]), $filas, $request->user());

        return redirect()->route('preparacion.editar', $id)->with('estado', 'Plantilla guardada.');
    }

    public function cortes(Request $request, Preparacion $preparacion)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate(['cortes' => ['required', 'array', 'size:4', 'list'], 'cortes.*' => ['required', 'integer', 'min:1', 'distinct']]);
        $preparacion->cortes($datos['cortes'], $request->user());

        return back()->with('estado', 'Plantillas de corte registradas.');
    }

    public function lote(Request $request, int $plantilla)
    {
        abort_unless($request->user()->puedePreparar(), 403);
        return view('preparacion.lote', $this->datosLote($plantilla));
    }

    private function datosLote(int $plantilla): array
    {
        $actual = DB::table('preparacion_plantillas')->where('id', $plantilla)->where('activo', 1)->first();
        abort_unless($actual, 404);
        $lineas = $this->lineasPlantilla()->where('p.plantilla_id', $plantilla)
            ->orderBy('p.rol')->get(['p.*', 'i.nombre', 'i.indivisible', 'u.abreviatura', DB::raw('i.stock - i.reservado AS disponible')]);
        $solicitud = (string) Str::uuid();

        return compact('actual', 'lineas', 'solicitud');
    }

    private function lineasPlantilla(): \Illuminate\Database\Query\Builder
    {
        return DB::table('preparacion_plantilla_lineas as p')->join('insumos as i', 'i.id', '=', 'p.insumo_id')
            ->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id');
    }

    public function ejecutar(Request $request, Preparacion $preparacion, int $plantilla)
    {
        abort_unless($request->user()->puedePreparar(), 403);
        $datos = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'solicitud' => ['required', 'uuid'],
            'cantidad' => ['required', self::CANTIDAD, 'numeric', 'gt:0'],
            'notas' => ['nullable', 'string', 'max:500'],
            'resultados' => ['required', 'array', 'max:40'], 'resultados.*' => ['required', self::CANTIDAD],
        ]);
        $preparacion->ejecutar($plantilla, $datos, $request->user());

        return redirect()->route('preparacion', ['plantilla' => $plantilla])->with('estado', 'Preparación registrada en inventario.');
    }

    private function insumos()
    {
        return DB::table('insumos as i')->join('unidades_medida as u', 'u.id', '=', 'i.unidad_id')
            ->where('i.activo', 1)->orderBy('i.nombre')->get(['i.id', 'i.nombre', 'u.abreviatura']);
    }
}
