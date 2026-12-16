<?php

namespace App\Http\Requests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class Carrito
{
    public const IMPORTE = 'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/';
    public const OPCION = 'regex:/\A[1-9][0-9]{0,9}:[a-zA-Z0-9_-]{0,64}\z/';

    public static function lineas(Request $request): array
    {
        $filas = $request->validate(['lineas' => 'required|array|max:200', 'lineas.*' => 'array:opcion,cantidad'])['lineas'];
        $filas = array_filter($filas, fn ($fila) => isset($fila['opcion']) || isset($fila['cantidad']));
        if (!$filas) {
            throw ValidationException::withMessages(['lineas' => 'Agrega por lo menos un producto.']);
        }
        $validadas = Validator::make(['lineas' => $filas], [
            'lineas.*.opcion' => ['required', 'string', self::OPCION, 'distinct'],
            'lineas.*.cantidad' => ['required', 'integer', 'between:1,1000'],
        ], [], ['lineas.*.opcion' => 'producto y opción', 'lineas.*.cantidad' => 'cantidad'])->validate()['lineas'];
        $lineas = [];
        foreach ($validadas as $fila) {
            [$id, $opcion] = explode(':', $fila['opcion'], 2);
            $lineas[$fila['opcion']] = ['producto_id' => (int) $id, 'pieza' => $opcion, 'cantidad' => (int) $fila['cantidad']];
        }
        ksort($lineas);

        return $lineas;
    }

    public static function pago(array $adicional = []): array
    {
        return [
            'metodo' => ['required', Rule::in(\App\Domain\Caja\Caja::METODOS)],
            'recibido' => ['required_if:metodo,efectivo', 'nullable', self::IMPORTE],
            'referencia' => ['nullable', 'string', 'max:50'],
        ] + self::fiscal() + $adicional;
    }

    public static function fiscal(): array
    {
        return [
            'fiscal_tipo' => ['nullable', Rule::in(['01', '03'])],
            'fiscal_identidad' => ['nullable', Rule::in(['0', '1', '6'])],
            'fiscal_numero' => ['nullable', 'string', 'max:11'],
            'fiscal_nombre' => ['nullable', 'string', 'max:150'],
            'fiscal_direccion' => ['nullable', 'string', 'max:200'],
        ];
    }
}
