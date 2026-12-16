<?php

namespace App\Http\Controllers;

use App\Domain\Acceso\Autenticacion;
use App\Domain\Acceso\Recaptcha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class AccesoController extends Controller
{
    public function ingresar(Request $request, Autenticacion $autenticacion, Recaptcha $recaptcha)
    {
        $datos = $request->validate([
            'dni' => ['required', 'regex:/\A[0-9]{8}\z/'], 'password' => ['required', 'string', 'max:128'],
            'captcha' => ['nullable', 'string', 'max:4096'],
        ], [], ['password' => 'contraseña']);
        $recaptcha->verificar($datos['captcha'] ?? null, $request->getHost());
        [$usuario, $espera] = $autenticacion->intentar($datos['dni'], $datos['password']);
        if (!$usuario) {
            $mensaje = $espera ? 'Demasiados intentos. Vuelve a intentar en '.ceil($espera / 60).' min.' : 'DNI o contraseña incorrectos.';

            return back()->withErrors(['dni' => $mensaje])->withInput(['dni' => $datos['dni']])->with('espera', $espera);
        }

        Auth::login($usuario);
        $request->session()->regenerate();
        $request->session()->put('version_acceso', $usuario->version_acceso);

        return redirect()->route('dashboard');
    }

    public function salir(Request $request, Autenticacion $autenticacion)
    {
        $usuario = $request->user();
        $autenticacion->auditar($usuario->numero_documento, $usuario->id, 'salida');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
