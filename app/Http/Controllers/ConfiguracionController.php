<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ConfiguracionController extends Controller
{
    public function index(Request $request, ?int $medio = null)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $medios = DB::table('medios_tesoreria')->whereNull('propietario_id')->orderBy('alias')->get($this->camposMedio());
        $actual = $medio ? DB::table('medios_tesoreria')->whereNull('propietario_id')->where('id', $medio)->first($this->camposMedio()) : null;
        abort_if($medio && !$actual, 404);

        return view('configuracion.index', compact('medios', 'actual'));
    }

    public function destino(Request $request, int $empleado, ?int $medio = null)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        abort_unless(DB::table('usuarios')->where('id', $empleado)->exists(), 404);
        $actual = $medio ? DB::table('medios_tesoreria')->where('propietario_id', $empleado)->where('id', $medio)->first($this->camposMedio()) : null;
        abort_if($medio && !$actual, 404);

        return view('configuracion.destino', compact('empleado', 'actual'));
    }

    public function guardarDestino(Request $request, int $empleado, ?int $medio = null)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        abort_unless(DB::table('usuarios')->where('id', $empleado)->exists(), 404);

        return $this->guardarMedio($request, $medio, $empleado);
    }

    private function camposMedio(): array
    {
        return ['id', 'tipo', 'alias', 'titular', 'propietario_id', 'banco', 'numero_cuenta', 'cci', 'telefono', 'activo', 'version', 'qr_version'];
    }

    public function medio(Request $request, ?int $medio = null)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        return $this->guardarMedio($request, $medio, null);
    }

    private function guardarMedio(Request $request, ?int $medio, ?int $propietario)
    {
        $qr = $request->file('qr');
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(['banco', 'yape', 'plin'])], 'alias' => 'required|string|max:80', 'titular' => 'required|string|max:100',
            'banco' => 'required_if:tipo,banco|nullable|string|max:80',
            'numero_cuenta' => ['nullable', 'regex:/\A[0-9]{1,30}\z/'], 'cci' => ['nullable', 'digits:20'], 'telefono' => ['nullable', 'digits:9'],
            'activo' => ['sometimes', 'accepted'], 'version' => [$medio ? 'required' : 'nullable', 'integer', 'min:1'],
            'qr' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:5120', 'dimensions:max_width=4096,max_height=4096'],
            'quitar_qr' => ['sometimes', 'accepted'],
        ]);
        DB::transaction(function () use ($medio, $datos, $request, $qr, $propietario) {
            $banco = $datos['tipo'] === 'banco';
            if (($banco && empty($datos['numero_cuenta']) && empty($datos['cci'])) || (!$banco && empty($datos['telefono']))) {
                throw ValidationException::withMessages(['medio' => 'Completa la cuenta o CCI del banco, o el celular para Yape y Plin.']);
            }
            $valores = [
                'tipo' => $datos['tipo'], 'alias' => $datos['alias'], 'titular' => $datos['titular'], 'propietario_id' => $propietario,
                'banco' => $banco ? $datos['banco'] : null, 'numero_cuenta' => $banco ? ($datos['numero_cuenta'] ?? null) : null,
                'cci' => $banco ? ($datos['cci'] ?? null) : null, 'telefono' => $banco ? null : $datos['telefono'],
                'activo' => $request->boolean('activo'), 'actualizado_en' => now('America/Lima'),
            ];
            if ($qr && !$banco) {
                $valores['qr'] = $qr->get();
                $valores['qr_version'] = (string) \Illuminate\Support\Str::uuid();
            } elseif ($banco || $request->boolean('quitar_qr')) {
                $valores += ['qr' => null, 'qr_version' => null];
            }
            if ($medio) {
                $actual = DB::table('medios_tesoreria')->where('id', $medio)->where('propietario_id', $propietario)->lockForUpdate()->first(['version', 'tipo', 'telefono']);
                abort_unless($actual, 404);
                if ($actual->version != $datos['version']) {
                    throw ValidationException::withMessages(['medio' => 'El medio cambió. Actualiza su ficha.']);
                }
                if (!$qr && ($valores['tipo'] !== $actual->tipo || $valores['telefono'] !== $actual->telefono)) {
                    $valores += ['qr' => null, 'qr_version' => null];
                }
                DB::table('medios_tesoreria')->where('id', $medio)->increment('version', 1, $valores);
            } else {
                DB::table('medios_tesoreria')->insert($valores + ['creado_por' => $request->user()->id, 'creado_en' => now('America/Lima')]);
            }
        }, 3);

        return ($propietario ? redirect()->route('personal.empleado', $propietario) : redirect()->route('configuracion'))
            ->with('estado', $propietario ? 'Destino del empleado guardado.' : 'Medio de tesorería guardado.');
    }

    public function qr(Request $request, int $medio, string $version)
    {
        abort_unless($request->user()->puedeAtenderMesas(), 403);
        $datos = DB::table('medios_tesoreria')->where('id', $medio)->where('qr_version', $version)
            ->when(!$request->user()->esAdministrador(), fn ($q) => $q->whereNull('propietario_id')->where('activo', 1))->value('qr');
        abort_unless($datos, 404);

        $tipo = getimagesizefromstring($datos)['mime'] ?? null;
        abort_unless(in_array($tipo, ['image/png', 'image/jpeg'], true), 404);

        return response($datos, 200, ['Content-Type' => $tipo, 'Cache-Control' => 'private, no-store']);
    }
}
