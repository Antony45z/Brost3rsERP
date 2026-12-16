<?php

namespace App\Domain\Acceso;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class Recaptcha
{
    public function verificar(?string $token, string $host): void
    {
        if (!config('services.recaptcha.enabled')) {
            return;
        }
        $secret = config('services.recaptcha.secret');
        if (!$secret || !config('services.recaptcha.site_key')) {
            throw ValidationException::withMessages(['captcha' => 'La verificación de seguridad aún no está configurada.']);
        }
        if (!$token) {
            throw ValidationException::withMessages(['captcha' => 'Completa la verificación de seguridad antes de ingresar.']);
        }

        try {
            $respuesta = Http::asForm()->connectTimeout(3)->timeout(6)->withoutRedirecting()
                ->post('https://www.google.com/recaptcha/api/siteverify', ['secret' => $secret, 'response' => $token]);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['captcha' => 'La verificación de seguridad no está disponible. Vuelve a intentar.']);
        }
        $configurado = parse_url((string) config('app.url'), PHP_URL_HOST);
        $dominios = array_filter(array_map('trim', explode(',', strtolower((string) config('services.recaptcha.hostnames')))));
        $dominios[] = strtolower($configurado ?: $host);
        $verificado = $respuesta->json('hostname');
        if (!$respuesta->ok() || $respuesta->json('success') !== true || !is_string($verificado)
            || !in_array(strtolower($verificado), $dominios, true) || !hash_equals(strtolower($host), strtolower($verificado))) {
            throw ValidationException::withMessages(['captcha' => 'No se completó la verificación de seguridad. Vuelve a intentar.']);
        }
    }
}
