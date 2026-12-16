<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final class ResponderModal
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        if ($request->isMethodSafe() || $request->header('X-ERP-Modal') !== '1' || !$request->expectsJson()
            || !$respuesta instanceof RedirectResponse || !in_array($respuesta->getStatusCode(), [302, 303], true)) {
            return $respuesta;
        }

        // El navegador sigue la redirección después de guardar, con los mensajes flash intactos.
        return response()->json(['destino' => $respuesta->getTargetUrl()]);
    }
}
