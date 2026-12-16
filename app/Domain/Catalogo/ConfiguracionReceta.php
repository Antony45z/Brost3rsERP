<?php

namespace App\Domain\Catalogo;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ConfiguracionReceta
{
    public function guardar(int $id, string $tipo, array $opciones, array $lineas, array $componentes): void
    {
        DB::transaction(function () use ($id, $tipo, $opciones, $lineas, $componentes) {
            $productos = DB::table('productos')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($productos->has($id), 404);
            $dependientes = DB::table('combo_producto')->where('componente_id', $id)->pluck('producto_id');
            if ($tipo === 'combo' && $dependientes->isNotEmpty()) {
                $this->error('Un producto incluido en un combo debe conservar su receta individual.');
            }

            $this->borrarReceta($id);
            DB::table('productos')->where('id', $id)->update([
                'tipo_producto' => $tipo === 'combo' ? 'combo' : 'simple',
                'requiere_pieza' => $tipo === 'variantes',
            ]);

            if ($tipo === 'combo') {
                foreach ($componentes as $componente => $cantidad) {
                    $producto = $productos->get($componente);
                    if ($componente === $id || !$producto || $producto->tipo_producto !== 'simple' || !$producto->disponible) {
                        $this->error('Cada componente debe ser un producto individual disponible.');
                    }
                    DB::table('combo_producto')->insert(['producto_id' => $id, 'componente_id' => $componente, 'cantidad' => $cantidad]);
                }
                $this->recalcularCombo($id, true);
            } else {
                $this->guardarIndividual($id, $opciones, $lineas, $tipo === 'variantes');
                foreach ($dependientes as $combo) {
                    $this->recalcularCombo((int) $combo, false);
                }
            }
        }, 3);
    }

    public function eliminar(int $id): void
    {
        DB::transaction(function () use ($id) {
            $productos = DB::table('productos')->orderBy('id')->lockForUpdate()->get(['id'])->keyBy('id');
            abort_unless($productos->has($id), 404);
            $dependientes = DB::table('combo_producto')->where('componente_id', $id)->pluck('producto_id');

            $this->borrarReceta($id);
            DB::table('productos')->where('id', $id)->update(['tipo_producto' => 'simple', 'requiere_pieza' => false]);

            foreach ($dependientes as $combo) {
                $this->recalcularCombo((int) $combo, false);
            }
        }, 3);
    }

    private function borrarReceta(int $id): void
    {
        foreach (['receta_producto', 'receta_pieza', 'combo_producto'] as $tabla) {
            DB::table($tabla)->where('producto_id', $id)->delete();
        }
        $this->borrarOpciones($id);
    }

    private function guardarIndividual(int $id, array $opciones, array $lineas, bool $variantes): void
    {
        $insumos = DB::table('insumos')->whereIn('id', array_column($lineas, 'insumo_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $recetas = array_fill_keys(array_keys($opciones), []);
        foreach ($lineas as $linea) {
            $codigo = $variantes ? ($linea['pieza'] ?? '') : '';
            $insumo = $insumos->get($linea['insumo_id']);
            if (!array_key_exists($codigo, $recetas) || !$insumo?->activo || isset($recetas[$codigo][$insumo->id])) {
                $this->error('Usa una opción definida y un insumo activo, sin repetir el mismo insumo dentro de una receta.');
            }
            $cantidad = $linea['cantidad'];
            $merma = $linea['merma_pct'] ?? '0';
            if ($insumo->indivisible && $this->consumo($cantidad, $merma) % 10000000 !== 0) {
                $this->error("El consumo de {$insumo->nombre}, incluida la merma, debe ser entero.");
            }
            $recetas[$codigo][$insumo->id] = [
                'producto_id' => $id, 'insumo_id' => $insumo->id, 'cantidad' => $cantidad, 'merma_pct' => $merma,
            ];
        }
        foreach ($recetas as $codigo => $filas) {
            if ($filas === []) {
                $this->error('Cada receta debe tener al menos un insumo.');
            }
            DB::table('producto_opciones')->insert(['producto_id' => $id, 'codigo' => (string) $codigo, 'nombre' => $opciones[$codigo]]);
            foreach ($filas as $fila) {
                DB::table($variantes ? 'receta_pieza' : 'receta_producto')->insert(
                    $variantes ? $fila + ['pieza' => (string) $codigo] : $fila
                );
            }
        }
    }

    private function recalcularCombo(int $id, bool $exigirRecetas): void
    {
        $componentes = DB::table('combo_producto as c')->join('productos as p', 'p.id', '=', 'c.componente_id')
            ->where('c.producto_id', $id)->orderBy('c.componente_id')
            ->get(['c.componente_id', 'c.cantidad', 'p.nombre', 'p.requiere_pieza']);
        $combinaciones = [[]];
        foreach ($componentes as $componente) {
            $opciones = $this->opcionesComponente($componente);
            if ($opciones === []) {
                if ($exigirRecetas) {
                    $this->error("Configura primero la receta de {$componente->nombre}.");
                }
                $combinaciones = [];
                break;
            }
            $grupos = [];
            $this->distribuir($opciones, 0, (int) $componente->cantidad, [], $grupos);
            $siguiente = [];
            foreach ($combinaciones as $combinacion) {
                foreach ($grupos as $grupo) {
                    if (count($siguiente) >= 256) {
                        $this->error('El combo admite hasta 256 combinaciones. Reduce las cantidades u opciones de sus componentes.');
                    }
                    $siguiente[] = array_merge($combinacion, $grupo);
                }
            }
            $combinaciones = $siguiente;
        }
        $this->borrarOpciones($id);
        $variantes = false;
        foreach ($combinaciones ?: [[]] as $combinacion) {
            $codigo = $this->materializar($id, $combinacion);
            $variantes = $variantes || $codigo !== '';
        }
        DB::table('productos')->where('id', $id)->update(['requiere_pieza' => $variantes]);
    }

    private function opcionesComponente(object $componente): array
    {
        $id = (int) $componente->componente_id;
        $opciones = DB::table('producto_opciones')->where('producto_id', $id)->where('activo', 1)->orderBy('codigo')->get();
        $tipo = $componente->requiere_pieza ? 'receta_pieza' : 'receta_producto';
        $recetas = DB::table($tipo)->where('producto_id', $id)->orderBy('insumo_id')->get()
            ->groupBy(fn ($fila) => $fila->pieza ?? '');
        if ($opciones->isEmpty() && !$componente->requiere_pieza && $recetas->has('')) {
            // Algunos productos anteriores guardaron la receta base sin registrar su opción vacía.
            $opciones = collect([(object) ['codigo' => '', 'nombre' => '']]);
        }
        $resultado = [];
        foreach ($opciones as $opcion) {
            $filas = $recetas->get($opcion->codigo);
            if ($filas && $filas->isNotEmpty()) {
                $resultado[] = [
                    'id' => $id, 'producto' => $componente->nombre, 'codigo' => $opcion->codigo, 'opcion' => $opcion->nombre,
                    'receta' => $filas->mapWithKeys(fn ($fila) => [
                        $fila->insumo_id => $this->consumo((string) $fila->cantidad, (string) $fila->merma_pct),
                    ])->all(),
                ];
            }
        }

        return $resultado;
    }

    private function distribuir(array $opciones, int $indice, int $cantidad, array $seleccion, array &$resultado): void
    {
        if ($indice === count($opciones)) {
            if (count($resultado) >= 256) {
                $this->error('El combo admite hasta 256 combinaciones. Reduce las cantidades u opciones de sus componentes.');
            }
            $resultado[] = $seleccion;
            return;
        }
        $minimo = $indice === count($opciones) - 1 ? $cantidad : 0;
        for ($n = $minimo; $n <= $cantidad; $n++) {
            $grupo = $seleccion;
            if ($n > 0) {
                $grupo[] = $opciones[$indice] + ['cantidad' => $n];
            }
            $this->distribuir($opciones, $indice + 1, $cantidad - $n, $grupo, $resultado);
        }
    }

    private function materializar(int $id, array $seleccion): string
    {
        $consumos = $codigos = $etiquetas = $elecciones = [];
        $firma = '';
        foreach ($seleccion as $parte) {
            $codigo = $parte['codigo'];
            $cantidad = $parte['cantidad'];
            $firma .= "{$parte['id']}:{$codigo}:{$cantidad};";
            $nombre = $parte['producto'];
            if ($codigo !== '') {
                $codigos[$codigo] = $codigo;
                $nombre .= " ({$parte['opcion']})";
                $etiquetas[] = "{$cantidad} × {$nombre}";
            }
            $elecciones[] = [
                'componente_id' => $parte['id'], 'componente_opcion' => $codigo, 'cantidad' => $cantidad, 'nombre' => $nombre,
            ];
            foreach ($parte['receta'] as $insumo => $consumo) {
                $consumos[$insumo] = ($consumos[$insumo] ?? 0) + $consumo * $cantidad;
                if ($consumos[$insumo] > 999999999999994) {
                    $this->error('El consumo de un insumo excede la capacidad del inventario para el combo.');
                }
            }
        }
        $codigo = match (count($codigos)) {
            0 => '',
            1 => reset($codigos),
            default => 'c_'.substr(hash('sha256', $firma), 0, 32),
        };
        $titulo = implode(' + ', $etiquetas);
        if (mb_strlen($titulo) > 200) {
            $this->error('Simplifica el nombre de los componentes u opciones del combo.');
        }
        DB::table('producto_opciones')->insert(['producto_id' => $id, 'codigo' => $codigo, 'nombre' => $titulo]);
        foreach ($elecciones as $eleccion) {
            DB::table('combo_opcion_elecciones')->insert($eleccion + ['producto_id' => $id, 'opcion' => $codigo]);
        }
        foreach ($consumos as $insumo => $consumo) {
            $consumo = intdiv($consumo + 5, 10);
            DB::table('combo_opcion_consumos')->insert([
                'producto_id' => $id, 'opcion' => $codigo, 'insumo_id' => $insumo,
                'consumo' => intdiv($consumo, 1000000).'.'.str_pad((string) ($consumo % 1000000), 6, '0', STR_PAD_LEFT),
            ]);
        }

        return $codigo;
    }

    private function borrarOpciones(int $id): void
    {
        foreach (['combo_opcion_consumos', 'combo_opcion_elecciones', 'producto_opciones'] as $tabla) {
            DB::table($tabla)->where('producto_id', $id)->delete();
        }
    }

    // Siete decimales exactos. El combo se redondea una vez, después de sumar sus componentes.
    private function consumo(string $cantidad, string $merma): int
    {
        return $this->escalar($cantidad, 3) * (10000 + $this->escalar($merma, 2));
    }

    private function escalar(string $valor, int $decimales): int
    {
        [$entero, $fraccion] = array_pad(explode('.', $valor, 2), 2, '');

        return (int) ($entero.str_pad($fraccion, $decimales, '0'));
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['receta' => $mensaje]);
    }
}
