<?php

namespace App\Http\Responses;

use Symfony\Component\HttpFoundation\StreamedResponse;

final class DescargaCsv
{
    public static function crear(string $nombre, array $titulos, iterable $filas): StreamedResponse
    {
        return response()->streamDownload(function () use ($titulos, $filas) {
            $salida = fopen('php://output', 'wb');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $titulos, ';', '"', '');
            foreach ($filas as $fila) {
                $celdas = array_map(static function ($valor) {
                    $texto = (string) $valor;

                    return !is_numeric($texto) && preg_match('/^\s*[=+@-]|^[\t\r\n]/u', $texto) ? "'".$texto : $texto;
                }, $fila);
                fputcsv($salida, $celdas, ';', '"', '');
            }
            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
