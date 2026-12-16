<?php

namespace App\Domain\Personal;

use FPDF;
use Illuminate\Support\Facades\DB;

final class Constancia
{
    public function conservar(object $pago): object
    {
        $anterior = DB::table('constancias_pago')->where('pago_id', $pago->id)->where('estado', $pago->estado)->first();
        if ($anterior) {
            return $anterior;
        }
        $pdf = new FPDF();
        $pdf->SetTitle('Constancia de pago '.$pago->id);
        $pdf->SetMargins(20, 18);
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 17);
        $this->texto($pdf, 'Constancia de pago laboral');
        $pdf->Ln(4);
        $pdf->SetFont('Arial', '', 11);
        foreach ([
            "Brost3rs ERP · Constancia #{$pago->id}", ucfirst($pago->estado).' · '.ucfirst($pago->tipo),
            $pago->contrato_resumen, "Importe S/ {$pago->monto}", "Fecha del pago {$pago->fecha}",
            'Método '.ucfirst($pago->metodo), "Registrado por {$pago->registrado_por_nombre}",
            $pago->referencia ? "Referencia {$pago->referencia}" : null,
            $pago->origen_resumen ? "Origen {$pago->origen_resumen}" : null,
            $pago->destino_resumen ? "Destino {$pago->destino_resumen}" : null,
            $pago->anulacion_motivo ? "Anulación {$pago->anulado_en} · {$pago->anulacion_motivo}" : null,
        ] as $fila) {
            if ($fila !== null) {
                $this->texto($pdf, $fila);
            }
        }
        $pdf->Ln(6);
        $this->texto($pdf, 'Constancia interna del pago registrado en el ERP.');
        $datos = $pdf->Output('S');
        $campos = [
            'pago_id' => $pago->id, 'estado' => $pago->estado, 'datos' => $datos,
            'huella' => hash('sha256', $datos), 'creado_en' => now('America/Lima'),
        ];
        DB::table('constancias_pago')->insert($campos);

        return (object) $campos;
    }

    private function texto(FPDF $pdf, string $texto): void
    {
        $pdf->MultiCell(0, 7, mb_convert_encoding($texto, 'Windows-1252', 'UTF-8'));
    }
}
