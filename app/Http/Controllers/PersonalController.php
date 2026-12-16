<?php

namespace App\Http\Controllers;

use App\Domain\Acceso\Autenticacion;
use App\Domain\Acceso\Contrasena;
use App\Domain\Personal\Asistencia;
use Carbon\CarbonImmutable;
use App\Domain\Personal\FichaLaboral;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PersonalController extends Controller
{
    private const ROLES = ['admin' => 'Superadministrador', 'empleado' => 'Empleado', 'cocinero' => 'Cocinero', 'camarero' => 'Camarero'];

    public function perfil(Request $request, Asistencia $asistencia)
    {
        $usuario = $request->user();
        $estado = $asistencia->estado($usuario->id, CarbonImmutable::now('UTC'));
        $historial = $asistencia->historial($usuario->id);
        $rol = self::ROLES[$usuario->rol?->nombre] ?? '';

        $foto = DB::table('fotos_usuario')->where('usuario_id', $usuario->id)->value('version');

        return view('personal.perfil', compact('usuario', 'estado', 'historial', 'rol', 'foto'));
    }

    public function actualizarPerfil(Request $request)
    {
        $usuario = $request->user();
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'telefono' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:150', Rule::unique('usuarios')->ignore($usuario->id)],
            'direccion' => ['nullable', 'string', 'max:200'], 'password' => ['nullable', 'string', 'min:12', 'max:128', 'confirmed'],
            'current_password' => ['required_with:password', 'nullable', 'string', 'max:128'],
            'foto' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:max_width=2400,max_height=2400'],
            'quitar_foto' => ['sometimes', 'accepted'],
        ]);
        $imagen = null;
        if ($archivo = $request->file('foto')) {
            $original = @imagecreatefromstring($archivo->get());
            if (!$original) {
                throw ValidationException::withMessages(['foto' => 'No se pudo leer la imagen de perfil.']);
            }
            $escala = min(1, 320 / max(imagesx($original), imagesy($original)));
            $opciones = [max(1, (int) round(imagesx($original) * $escala)), max(1, (int) round(imagesy($original) * $escala))];
            $reducida = imagescale($original, ...$opciones);
            if (!$reducida) {
                throw ValidationException::withMessages(['foto' => 'No se pudo reducir la imagen.']);
            }
            ob_start();
            try {
                imagepng($reducida);
                $imagen = ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
        $version = DB::transaction(function () use ($datos, $usuario, $imagen, $request) {
            $actual = DB::table('usuarios')->where('id', $usuario->id)->lockForUpdate()->first();
            abort_unless($actual?->activo && $actual->version_acceso == $usuario->version_acceso, 403);
            $campos = array_intersect_key($datos, array_flip(['nombre', 'telefono', 'email', 'direccion']));
            if (!empty($datos['password'])) {
                if (!Contrasena::verificar($datos['current_password'], $actual->password)) {
                    throw ValidationException::withMessages(['current_password' => 'La contraseña actual es incorrecta.']);
                }
                $campos['password'] = Contrasena::crear($datos['password']);
                $campos['version_acceso'] = $actual->version_acceso + 1;
            }
            DB::table('usuarios')->where('id', $usuario->id)->update($campos);
            if ($imagen) {
                DB::table('fotos_usuario')->updateOrInsert(['usuario_id' => $usuario->id], [
                    'datos' => $imagen, 'tipo' => 'image/png', 'version' => (string) Str::uuid(), 'actualizada_en' => now('America/Lima'),
                ]);
            } elseif ($request->boolean('quitar_foto')) {
                DB::table('fotos_usuario')->where('usuario_id', $usuario->id)->delete();
            }

            return $campos['version_acceso'] ?? (int) $actual->version_acceso;
        }, 3);
        $request->session()->put('version_acceso', $version);

        return back()->with('estado', 'Perfil actualizado.');
    }

    public function foto(Request $request, string $version)
    {
        $datos = DB::table('fotos_usuario')->where('usuario_id', $request->user()->id)->where('version', $version)->value('datos');
        abort_unless($datos, 404);

        return response($datos, 200, ['Content-Type' => 'image/png']);
    }

    public function turno(Request $request, Asistencia $asistencia)
    {
        $estado = $asistencia->estado($request->user()->id, CarbonImmutable::now('UTC'));
        $proximo = $estado['vigente'] ?? $estado['siguiente'];

        return response()->json([
            'horario' => $proximo
                ? 'Turno del '.$proximo['inicio']->format('d/m/Y').' de '.$proximo['inicio']->format('H:i').' a '.$proximo['fin']->format('H:i').' · Hora de Lima'
                : 'No hay turnos programados para los próximos siete días.',
            'mensaje' => match (true) {
                (bool) $estado['abierta'] => 'Entrada registrada. Puedes marcar salida.',
                (bool) $estado['vigente'] => 'Ya puedes marcar entrada.',
                (bool) $proximo => 'Puedes marcar desde las '.$proximo['desde']->format('H:i').' del '.$proximo['desde']->format('d/m/Y').'.',
                default => '',
            },
            'entrada' => !$estado['abierta'] && (bool) $estado['vigente'],
            'salida' => (bool) $estado['abierta'],
        ])->header('Cache-Control', 'no-store');
    }

    public function asistencia(Request $request, Asistencia $asistencia)
    {
        $datos = $request->validate(['accion' => ['required', Rule::in(['entrada', 'salida'])]]);
        $asistencia->marcar($request->user()->id, $datos['accion']);

        return back()->with('estado', 'Asistencia registrada.');
    }

    public function empleados(Request $request)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $usuarios = DB::table('usuarios as u')->join('roles as r', 'r.id', '=', 'u.rol_id')
            ->orderBy('u.nombre')->paginate(25, ['u.id', 'u.nombre', 'u.numero_documento', 'u.telefono', 'u.activo', 'r.nombre as rol']);
        $roles = self::ROLES;

        return view('personal.empleados', compact('usuarios', 'roles'));
    }

    public function empleado(Request $request, Asistencia $asistencia, Autenticacion $acceso, FichaLaboral $ficha, ?int $empleado = null)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $roles = self::ROLES;
        $usuario = $empleado ? DB::table('usuarios as u')->join('roles as r', 'r.id', '=', 'u.rol_id')
            ->where('u.id', $empleado)->first(['u.id', 'u.nombre', 'u.numero_documento', 'u.activo', 'r.nombre as rol', 'u.email', 'u.telefono', 'u.direccion']) : null;
        abort_if($empleado && !$usuario, 404);
        $dias = Asistencia::DIAS;
        $horarios = $empleado ? DB::table('horarios_empleado')->where('usuario_id', $empleado)->get()->keyBy('dia') : collect();
        $historial = $empleado ? $asistencia->historial($empleado) : null;
        $bloqueo = $usuario?->numero_documento ? $acceso->segundosRestantes($usuario->numero_documento, Carbon::now('UTC')) : 0;

        $laboral = $empleado ? $ficha->datos($empleado) : [];

        $accesos = $empleado ? DB::table('accesos_usuario')->where('usuario_id', $empleado)->latest('id')->limit(100)->get(['evento', 'fecha']) : collect();
        $desbloqueos = $empleado ? DB::table('desbloqueos_acceso')->where('usuario_id', $empleado)->latest('id')->limit(100)
            ->get(['administrador_nombre', 'motivo', 'fecha']) : collect();

        return view('personal.empleado', compact('usuario', 'roles', 'dias', 'horarios', 'historial', 'bloqueo', 'accesos', 'desbloqueos') + $laboral);
    }

    public function guardarEmpleado(Request $request, ?int $empleado = null)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'], 'numero_documento' => ['required', 'digits:8', Rule::unique('usuarios')->ignore($empleado)],
            'rol' => ['required', Rule::in(array_keys(self::ROLES))], 'activo' => ['sometimes', 'accepted'],
            'telefono' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:150', Rule::unique('usuarios')->ignore($empleado)],
            'direccion' => ['nullable', 'string', 'max:200'], 'password' => [$empleado ? 'nullable' : 'required', 'string', 'min:12', 'max:128'],
        ]);
        $id = DB::transaction(function () use ($request, $empleado, $datos) {
            // Serializa cambios de rol y evita retirar al último superadministrador.
            $roles = DB::table('roles')->orderBy('id')->lockForUpdate()->pluck('id', 'nombre');
            $rol = $roles[$datos['rol']];
            $campos = array_intersect_key($datos, array_flip(['nombre', 'numero_documento', 'telefono', 'email', 'direccion']));
            $campos += ['rol_id' => $rol, 'activo' => $request->boolean('activo')];
            if (!empty($datos['password'])) {
                $campos['password'] = Contrasena::crear($datos['password']);
            }
            if (!$empleado) {
                return DB::table('usuarios')->insertGetId($campos);
            }
            $actual = DB::table('usuarios')->where('id', $empleado)->lockForUpdate()->first();
            abort_unless($actual, 404);
            $quitaAdmin = $actual->rol_id == $roles['admin'] && $actual->activo && (!$campos['activo'] || $rol != $roles['admin']);
            if ($quitaAdmin && !DB::table('usuarios')->where('rol_id', $roles['admin'])->where('activo', 1)->where('id', '<>', $empleado)->exists()) {
                throw ValidationException::withMessages(['rol' => 'Debe quedar al menos un superadministrador activo.']);
            }
            $revocar = $rol != $actual->rol_id || $campos['activo'] != $actual->activo || $campos['numero_documento'] !== $actual->numero_documento || isset($campos['password']);
            DB::table('usuarios')->where('id', $empleado)->update($campos + ['version_acceso' => $actual->version_acceso + (int) $revocar]);

            return $empleado;
        }, 3);

        return redirect()->route('personal.empleado', $id)->with('estado', 'Cuenta guardada.');
    }

    public function horario(Request $request, int $empleado)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate([
            'dias' => ['required_without:seleccionar_dias', 'array', 'max:7'], 'dias.*' => ['array:entrada,salida'],
            'seleccionar_dias' => ['sometimes', 'accepted'], 'dias_activos' => ['array', 'max:7'],
            'dias_activos.*' => ['integer', 'between:1,7', 'distinct'],
        ]);
        if (isset($datos['seleccionar_dias'])) {
            $dias = [];
            foreach ($datos['dias_activos'] ?? [] as $dia) {
                $dias[$dia] = $datos['dias'][$dia] ?? [];
            }
        } else {
            $dias = array_filter($datos['dias'], fn ($fila) => isset($fila['entrada']) || isset($fila['salida']));
        }
        Validator::make(['dias' => $dias], ['dias.*.entrada' => 'required|date_format:H:i', 'dias.*.salida' => 'required|date_format:H:i'])->validate();
        DB::transaction(function () use ($empleado, $dias) {
            abort_unless(DB::table('usuarios')->where('id', $empleado)->lockForUpdate()->first(), 404);
            DB::table('horarios_empleado')->where('usuario_id', $empleado)->delete();
            foreach ($dias as $dia => $horas) {
                if (!array_key_exists($dia, Asistencia::DIAS) || $horas['entrada'] === $horas['salida']) {
                    throw ValidationException::withMessages(['dias' => 'El día debe tener horas de inicio y fin distintas.']);
                }
                DB::table('horarios_empleado')->insert($horas + ['usuario_id' => $empleado, 'dia' => $dia]);
            }
        }, 3);

        return back()->with('estado', 'Horario actualizado.');
    }

    public function desbloquear(Request $request, Autenticacion $acceso, int $empleado)
    {
        $admin = $request->user();
        abort_unless($admin->esAdministrador(), 403);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:300']]);
        DB::transaction(function () use ($admin, $empleado, $datos, $acceso) {
            $usuario = DB::table('usuarios')->where('id', $empleado)->lockForUpdate()->first();
            abort_unless($usuario, 404);
            $ahora = Carbon::now('UTC');
            $dni = $usuario->numero_documento;
            if (!$dni || $acceso->segundosRestantes($dni, $ahora) === 0) {
                throw ValidationException::withMessages(['motivo' => 'La cuenta no tiene un bloqueo vigente.']);
            }
            DB::table('desbloqueos_acceso')->insert([
                'usuario_id' => $empleado, 'dni' => $dni, 'administrador_id' => $admin->id,
                'administrador_nombre' => $admin->nombre, 'administrador_dni' => $admin->numero_documento,
                'motivo' => $datos['motivo'], 'fecha' => $ahora,
                'ultimo_acceso_id' => DB::table('accesos_usuario')->where('dni', $dni)->max('id'),
            ]);
        }, 3);

        return back()->with('estado', 'Acceso desbloqueado.');
    }
}
