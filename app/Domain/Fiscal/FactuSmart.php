<?php

namespace App\Domain\Fiscal;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class FactuSmart
{
    public function ruc(): string
    {
        $ruc = (string) config('services.factusmart.ruc');
        if (!preg_match('/\A[0-9]{11}\z/', $ruc)) {
            throw new RuntimeException('Configura el RUC emisor de prueba.');
        }

        return $ruc;
    }

    private function cliente(?string $clave = null): PendingRequest
    {
        $key = (string) config('services.factusmart.key');
        $url = rtrim((string) config('services.factusmart.url'), '/');
        if (!str_starts_with($key, 'fs_test_') || !preg_match('~\Ahttps://(?:s[0-9]+|app)\.factusmart\.pe/api/v1/issuer\z~', $url)) {
            throw new RuntimeException('Configura una llave de prueba y una URL oficial de FactuSmart.');
        }
        $cabeceras = ['X-API-Key' => $key, 'X-RUC' => $this->ruc()];
        if ($clave !== null) {
            $cabeceras['Idempotency-Key'] = $clave;
        }

        return Http::baseUrl($url)->withHeaders($cabeceras)->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(6);
    }

    public function entorno(): void
    {
        $ping = $this->json($this->cliente()->get('/ping'));
        $datos = $this->json($this->cliente()->get('/rucs'));
        foreach ($datos['rucs'] ?? [] as $entrada) {
            if (($ping['tipo_llave'] ?? null) === 'prueba' && ($entrada['ruc'] ?? null) === $this->ruc()
                && ($entrada['entorno'] ?? null) === 'demo' && ($entrada['activo'] ?? true)) {
                return;
            }
        }
        throw new RuntimeException('FactuSmart no confirmó una llave de prueba con el emisor activo en demo.');
    }

    public function calcular(array $items): array
    {
        return $this->json($this->cliente()->post('/calcular', ['items' => $items]));
    }

    public function emitir(array $solicitud, string $id): array
    {
        return $this->documentoDemo($this->json($this->cliente('brosters-'.$id)->post('/documents', $solicitud)));
    }

    public function documento(string $externo): array
    {
        return $this->documentoDemo($this->json($this->cliente()->get('/documents/'.$this->id($externo))));
    }

    public function reenviar(string $externo): void
    {
        $this->entorno();
        $this->json($this->cliente()->post('/documents/'.$this->id($externo).'/reenviar', ['ruc' => $this->ruc()]));
    }

    public function baja(string $externo, string $fecha, string $motivo): string
    {
        $datos = $this->json($this->cliente()->post('/anulaciones', [
            'ruc' => $this->ruc(), 'fecha_de_emision_de_documentos' => $fecha,
            'documentos' => [['external_id' => $this->id($externo), 'motivo_anulacion' => $motivo]],
        ]));

        return $this->id((string) ($datos['ticket'] ?? ''));
    }

    public function estadoBaja(string $ticket): array
    {
        return $this->json($this->cliente()->get('/anulaciones/'.$this->id($ticket).'/status'));
    }

    public function archivo(string $externo, string $tipo, string $formato): string
    {
        $respuesta = $this->cliente()->get('/documents/'.$this->id($externo).'/'.$tipo, $formato === '' ? [] : ['formato' => $formato]);
        $datos = $respuesta->body();
        $valido = match ($tipo) {
            'pdf' => str_starts_with($datos, '%PDF-'),
            'xml' => str_starts_with(ltrim($datos, "\xEF\xBB\xBF \t\n\r"), '<') && str_contains(strtolower($respuesta->header('Content-Type') ?? ''), 'xml'),
            'cdr' => str_starts_with($datos, 'PK'),
        };
        if (!$respuesta->successful() || !$valido || strlen($datos) > 5 * 1024 * 1024) {
            throw new RuntimeException('FactuSmart aún no tiene disponible el archivo solicitado.');
        }

        return $datos;
    }

    private function documentoDemo(array $datos): array
    {
        if (($datos['entorno'] ?? null) !== 'prueba' || ($datos['tiene_validez_fiscal'] ?? null) !== false) {
            throw new RuntimeException('El proveedor no confirmó que el comprobante es de prueba y sin validez fiscal.');
        }

        return $datos;
    }

    private function json(Response $respuesta): array
    {
        $datos = $respuesta->json();
        if (!$respuesta->successful() || !is_array($datos) || ($datos['success'] ?? true) === false) {
            $codigo = is_array($datos) ? ($datos['codigo'] ?? '') : '';
            $estado = preg_match('/\A[A-Z0-9_]{1,64}\z/', (string) $codigo) ? " · {$codigo}" : '';
            throw new RuntimeException("FactuSmart devolvió HTTP {$respuesta->status()}{$estado}.");
        }

        return $datos;
    }

    private function id(string $id): string
    {
        if (!preg_match('/\A[A-Za-z0-9_-]{1,80}\z/', $id)) {
            throw new RuntimeException('FactuSmart no devolvió un identificador válido.');
        }

        return $id;
    }
}
