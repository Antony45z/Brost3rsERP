<?php

namespace App\Domain\Personal;

use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ArchivoLaboral
{
    public function guardar(?UploadedFile $archivo, Usuario $actor, bool $soloPdf = false): ?string
    {
        if (!$archivo) {
            return null;
        }
        $tipo = $archivo->getMimeType();
        $datos = $archivo->get();
        if (!in_array($tipo, $soloPdf ? ['application/pdf'] : ['application/pdf', 'image/png', 'image/jpeg'], true) || !is_string($datos) || $datos === '') {
            throw ValidationException::withMessages(['archivo' => 'Adjunta un documento válido. El contrato debe ser PDF.']);
        }
        $id = (string) Str::uuid();
        DB::table('archivos_laborales')->insert([
            'id' => $id, 'datos' => $datos, 'tipo' => $tipo, 'nombre' => mb_substr($archivo->getClientOriginalName(), 0, 150),
            'creado_por' => $actor->id, 'creado_en' => now('America/Lima'),
        ]);

        return $id;
    }
}
