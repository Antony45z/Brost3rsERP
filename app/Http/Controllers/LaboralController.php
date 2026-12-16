<?php

namespace App\Http\Controllers;

use App\Domain\Personal\Constancia;
use App\Domain\Personal\Contratos;
use App\Domain\Personal\FichaLaboral;
use App\Domain\Personal\PagosLaborales;
use App\Http\Requests\Carrito;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class LaboralController extends Controller
{
    public function ficha(Request $request, FichaLaboral $ficha, int $empleado, ?int $contrato = null)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $usuario = DB::table('usuarios')->where('id', $empleado)->first(['id', 'nombre']);
        abort_unless($usuario, 404);
        return view('laboral.ficha', ['usuario' => $usuario] + $ficha->datos($empleado, $contrato));
    }

    public function contrato(Request $request, Contratos $contratos, int $empleado, ?int $contrato = null)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:50', Rule::unique('contratos_empleado')->ignore($contrato)],
            'cargo' => ['required', 'string', 'max:100'], 'tipo' => ['required', Rule::in(['indefinido', 'plazo_fijo'])],
            'inicio' => ['required', 'date_format:Y-m-d'], 'fin' => ['required_if:tipo,plazo_fijo', 'nullable', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'sueldo' => ['required', Carrito::IMPORTE, 'numeric', 'gt:0'], 'notas' => ['nullable', 'string', 'max:1000'],
            'archivo' => ['nullable', 'file', 'mimes:pdf', 'max:2048'],
        ]);
        unset($datos['archivo']);
        $contratos->guardar($empleado, $contrato, $datos + ['fin' => null], $request->file('archivo'), $request->user());

        return redirect()->route('laboral.ficha', $empleado)->with('estado', 'Contrato guardado.');
    }

    public function finalizar(Request $request, Contratos $contratos, int $empleado, int $contrato)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate(['fin' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('America/Lima')->toDateString()]]);
        $contratos->finalizar($empleado, $contrato, $datos['fin'], $request->user());

        return redirect()->route('laboral.ficha', $empleado)->with('estado', 'Contrato finalizado.');
    }

    public function periodo(Request $request, Contratos $contratos, int $empleado)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate([
            'contrato_id' => ['required', 'integer', 'min:1'], 'mes' => ['required', 'date_format:Y-m', 'regex:/\A(?:20[0-9]{2}|2100)-(?:0[1-9]|1[0-2])\z/'],
            'importe' => ['required', Carrito::IMPORTE, 'numeric', 'gt:0'],
        ]);
        $contratos->periodo($empleado, $datos['contrato_id'], $datos['mes'], $datos['importe'], $request->user());

        return back()->with('estado', 'Período guardado.');
    }

    public function pagar(Request $request, PagosLaborales $pagos, int $empleado)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate([
            'periodo_id' => ['required', 'integer', 'min:1'], 'tipo' => ['required', Rule::in(['adelanto', 'sueldo'])],
            'monto' => ['required', Carrito::IMPORTE, 'numeric', 'gt:0'], 'metodo' => ['required', Rule::in(PagosLaborales::METODOS)],
            'origen_id' => ['nullable', 'integer', 'min:1'], 'destino_id' => ['nullable', 'integer', 'min:1'], 'referencia' => ['nullable', 'string', 'max:100'],
            'idempotencia' => ['required', 'uuid'], 'archivo' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'],
        ]);
        $periodo = $datos['periodo_id'];
        unset($datos['periodo_id'], $datos['archivo']);
        $pagos->pagar($empleado, $periodo, $datos, $request->file('archivo'), $request->user());

        return back()->with('estado', 'Pago laboral registrado.');
    }

    public function anular(Request $request, PagosLaborales $pagos, int $empleado, int $pago)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate(['motivo' => 'required|string|max:300']);
        $pagos->anular($empleado, $pago, $datos['motivo'], $request->user());

        return back()->with('estado', 'Pago laboral anulado.');
    }

    public function archivo(Request $request, string $archivo)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $registro = DB::table('archivos_laborales')->where('id', $archivo)->first();
        abort_unless($registro, 404);
        $ext = match ($registro->tipo) {
            'application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', default => abort(404),
        };

        return response($registro->datos, 200, [
            'Content-Type' => $registro->tipo, 'Content-Disposition' => "attachment; filename=\"adjunto-laboral.{$ext}\"",
        ]);
    }

    public function constancias(Request $request)
    {
        $actor = $request->user();
        $pagos = DB::table('pagos_empleado as e')->join('periodos_laborales as p', 'p.id', '=', 'e.periodo_id')
            ->join('contratos_empleado as c', 'c.id', '=', 'p.contrato_id')->join('usuarios as u', 'u.id', '=', 'c.empleado_id')
            ->when(!$actor->esAdministrador(), fn ($q) => $q->where('u.id', $actor->id))
            ->latest('e.id')->paginate(25, ['e.id', 'e.tipo', 'e.monto', 'e.metodo', 'e.estado', 'e.fecha', 'p.mes', 'u.nombre']);

        return view('laboral.constancias', compact('pagos'));
    }

    public function constancia(Request $request, Constancia $constancias, int $pago)
    {
        $actor = $request->user();
        $datos = $request->validate(['estado' => ['nullable', Rule::in(['confirmado', 'anulado'])]]);
        $archivo = DB::transaction(function () use ($actor, $datos, $constancias, $pago) {
            $registro = DB::table('pagos_empleado as e')->join('periodos_laborales as p', 'p.id', '=', 'e.periodo_id')
                ->join('contratos_empleado as c', 'c.id', '=', 'p.contrato_id')->where('e.id', $pago)
                ->when(!$actor->esAdministrador(), fn ($q) => $q->where('c.empleado_id', $actor->id))
                ->lockForUpdate()->first(['e.*']);
            abort_unless($registro, 404);
            $estado = $actor->esAdministrador() ? ($datos['estado'] ?? $registro->estado) : $registro->estado;
            if ($estado === $registro->estado) {
                return $constancias->conservar($registro);
            }
            $anterior = DB::table('constancias_pago')->where('pago_id', $pago)->where('estado', $estado)->first();
            abort_unless($anterior, 404);

            return $anterior;
        }, 3);

        return response($archivo->datos, 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"constancia-{$pago}-{$archivo->estado}.pdf\"",
        ]);
    }
}
