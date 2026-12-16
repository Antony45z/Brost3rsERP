<?php

namespace App\Http\Controllers;

use App\Domain\Ventas\CatalogoVenta;
use FPDF;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CatalogoController extends Controller
{
    public function menu()
    {
        $productos = $this->carta();

        return view('catalogo.menu', compact('productos'));
    }

    public function pdf(Request $request)
    {
        abort_unless($request->user()->esOperador(), 403);
        $pdf = new FPDF();
        $pdf->SetMargins(18, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetTitle($this->textoPdf('Brostería · Carta de productos'));
        $pdf->AddPage();
        $pdf->SetFont('Times', 'B', 22);
        $pdf->Cell(0, 12, $this->textoPdf('Brostería · Carta de productos'), 0, 1);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->Cell(0, 7, $this->textoPdf(now('America/Lima')->locale('es')->translatedFormat('d \\d\\e F \\d\\e Y')), 0, 1);

        $carta = $this->carta();
        foreach ($carta as $categoria => $productos) {
            if ($pdf->GetY() > 250) {
                $pdf->AddPage();
            }
            $pdf->Ln(4);
            $pdf->SetTextColor(161, 61, 12);
            $pdf->SetFont('Helvetica', 'B', 13);
            $pdf->MultiCell(0, 8, $this->textoPdf($categoria));
            $pdf->SetTextColor(35, 30, 26);
            foreach ($productos as $producto) {
                $pdf->SetFont('Helvetica', 'B', 11);
                $pdf->MultiCell(0, 6, $this->textoPdf($producto->nombre.' · S/ '.$producto->precio));
                if ($producto->descripcion) {
                    $pdf->SetFont('Helvetica', '', 10);
                    $pdf->MultiCell(0, 5, $this->textoPdf($producto->descripcion));
                }
                $pdf->Ln(2);
            }
        }
        if ($carta->isEmpty()) {
            $pdf->MultiCell(0, 6, $this->textoPdf('No hay productos disponibles.'));
        }

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="carta-brosteria.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function textoPdf(string $texto): string
    {
        return mb_convert_encoding(preg_replace('/[\\x00-\\x1F\\x7F]/u', ' ', $texto) ?? '', 'Windows-1252', 'UTF-8');
    }

    private function carta()
    {
        return DB::table('productos as p')->join('categorias as c', 'c.id', '=', 'p.categoria_id')
            ->where('p.disponible', 1)->orderBy('c.orden')->orderBy('p.nombre')
            ->get(['p.nombre', 'p.descripcion', 'p.precio', 'p.imagen_url', 'p.emoji', 'c.nombre as categoria', 'c.subtitle as subtitulo'])->groupBy('categoria');
    }

    public function index(Request $request, CatalogoVenta $catalogo)
    {
        abort_unless($request->user()->puedeConsultarProductos(), 403);
        $datos = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'integer', 'min:1'],
        ]);
        $buscar = $datos['buscar'] ?? '';
        $categoriaActiva = (int) ($datos['categoria'] ?? 0);
        $categorias = DB::table('categorias as c')->whereExists(fn ($q) => $q->selectRaw('1')
            ->from('productos as p')->whereColumn('p.categoria_id', 'c.id'))
            ->orderBy('c.orden')->orderBy('c.nombre')->pluck('c.nombre', 'c.id')->prepend('Todos', 0);
        $productos = DB::table('productos as p')->join('categorias as c', 'c.id', '=', 'p.categoria_id')
            ->when($categoriaActiva !== 0, fn ($q) => $q->where('p.categoria_id', $categoriaActiva))
            ->when($buscar !== '', fn ($q) => $q->where('p.nombre', 'like', '%'.$buscar.'%'))
            ->orderBy('p.nombre')->paginate(25, ['p.*', 'c.nombre as categoria'])->withQueryString();
        $disponibles = DB::table('productos')->where('disponible', 1)->count();
        $total = DB::table('productos')->count();

        $stockPos = $request->user()->esOperador()
            ? $catalogo->paraVentaDirecta($productos->pluck('id')->all())->groupBy('id')
            : collect();

        return view('catalogo.index', compact('productos', 'buscar', 'disponibles', 'total', 'categorias', 'categoriaActiva', 'stockPos'));
    }

    public function disponibilidad(Request $request, int $producto)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate(['disponible' => ['required', 'boolean']]);
        $consulta = DB::table('productos')->where('id', $producto);
        abort_unless($consulta->exists(), 404);
        $consulta->update(['disponible' => (bool) $datos['disponible']]);

        return back()->with('estado', $datos['disponible'] ? 'Producto activo.' : 'Producto pausado.');
    }

    public function eliminar(Request $request, int $producto)
    {
        abort_unless($request->user()->esOperador(), 403);
        try {
            DB::transaction(function () use ($producto) {
                $consulta = DB::table('productos')->where('id', $producto);
                $actual = (clone $consulta)->lockForUpdate()->first(['imagen_url']);
                abort_unless($actual, 404);
                $consulta->delete();
                $this->retirarImagenSinUso($actual->imagen_url);
            }, 3);
        } catch (QueryException $e) {
            if (!in_array((int) ($e->errorInfo[1] ?? 0), [1217, 1451], true)) {
                throw $e;
            }

            return back()->withErrors(['producto' => 'El producto tiene ventas u otros registros relacionados. Puedes pausarlo.']);
        }

        return back()->with('estado', 'Producto eliminado.');
    }

    public function fotosEjemplo(Request $request)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $ruta = resource_path('catalogo-fotos');
        $manifest = file($ruta.'/productos.tsv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $fotos = [];
        foreach ($manifest as $linea) {
            [$archivo, $nombre] = explode("\t", $linea, 2);
            $fotos[$nombre] = $archivo;
        }

        $cantidad = DB::transaction(function () use ($ruta, $fotos) {
            $productos = DB::table('productos')->whereIn('nombre', array_keys($fotos))
                ->where(fn ($q) => $q->whereNull('imagen_url')->orWhere('imagen_url', ''))
                ->orderBy('id')->lockForUpdate()->get(['id', 'nombre']);
            $archivos = collect($fotos)->keyBy(fn ($archivo, $nombre) => mb_strtolower($nombre));
            $agregadas = 0;
            foreach ($productos as $producto) {
                $nombre = $archivos->get(mb_strtolower($producto->nombre));
                if (!$nombre) {
                    continue;
                }
                $binario = file_get_contents($ruta.'/'.$nombre.'.jpg');
                $id = (string) Str::uuid();
                DB::table('imagenes_producto')->insert(['id' => $id, 'datos' => $binario, 'tipo' => 'image/jpeg']);
                DB::table('productos')->where('id', $producto->id)->update(['imagen_url' => '/media/productos/'.$id.'.png']);
                $agregadas++;
            }

            return $agregadas;
        }, 3);

        return back()->with('estado', $cantidad === 0 ? 'El catálogo ya tiene fotos o no hay productos de ejemplo.' : 'Fotos agregadas: '.$cantidad.'.');
    }

    public function editar(Request $request, ?int $producto = null)
    {
        abort_unless($request->user()->esOperador(), 403);
        if ($producto !== null) {
            $producto = DB::table('productos')->where('id', $producto)->first();
            abort_unless($producto, 404);
        }
        $categorias = DB::table('categorias')->orderBy('orden')->orderBy('nombre')->get(['id', 'nombre']);
        $impuesto = $producto && $request->user()->esAdministrador() ? DB::table('productos_fiscales')->where('producto_id', $producto->id)->first() : null;

        return view('catalogo.formulario', compact('categorias', 'producto', 'impuesto'));
    }

    public function guardar(Request $request, ?int $producto = null)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'categoria_id' => ['required', 'integer', 'exists:categorias,id'],
            'precio' => ['required', 'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/'],
            'disponible' => ['sometimes', 'boolean'],
            'quitar_imagen' => ['sometimes', 'accepted'],
            'imagen' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120', 'dimensions:max_width=4096,max_height=4096'],
        ], [
            'imagen.uploaded' => 'PHP rechazó la carga. Revisa upload_max_filesize y post_max_size del servidor.',
            'imagen.max' => 'La imagen original debe pesar hasta 5 MB.',
            'imagen.dimensions' => 'La imagen original admite hasta 4096 × 4096 píxeles.',
            'imagen.mimes' => 'Selecciona una imagen PNG o JPEG válida.',
        ]);
        $archivo = $request->file('imagen');
        $imagen = null;
        if ($archivo) {
            $binario = $archivo->get();
            $tipo = $archivo->getMimeType();
            if (!is_string($binario) || !in_array($tipo, ['image/jpeg', 'image/png'], true)) {
                throw ValidationException::withMessages(['imagen' => 'No se pudo leer la imagen como PNG o JPEG.']);
            }
            $imagen = ['id' => (string) Str::uuid(), 'datos' => $this->ajustarImagen($binario, $tipo), 'tipo' => $tipo];
        }

        DB::transaction(function () use ($request, $producto, $datos, $imagen) {
            $actual = $producto === null ? null : DB::table('productos')->where('id', $producto)->lockForUpdate()->first();
            abort_if($producto !== null && !$actual, 404);
            $valores = [
                'nombre' => $datos['nombre'], 'descripcion' => $datos['descripcion'] ?? null,
                'categoria_id' => $datos['categoria_id'], 'precio' => $datos['precio'],
                'disponible' => $request->boolean('disponible'),
            ];
            if ($imagen) {
                DB::table('imagenes_producto')->insert($imagen);
                $valores['imagen_url'] = '/media/productos/'.$imagen['id'].'.png';
            } elseif ($request->boolean('quitar_imagen')) {
                $valores['imagen_url'] = null;
            }
            if ($producto === null) {
                DB::table('productos')->insert($valores);

                return;
            }
            DB::table('productos')->where('id', $producto)->update($valores);
            if (array_key_exists('imagen_url', $valores)) {
                $this->retirarImagenSinUso($actual->imagen_url);
            }
        }, 3);

        return redirect()->route('productos')->with('estado', 'Producto guardado.');
    }

    public function crearCategoria(Request $request)
    {
        abort_unless($request->user()->esOperador(), 403);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:60', 'unique:categorias,nombre'],
            'orden' => ['required', 'integer', 'between:0,999'],
        ]);
        DB::table('categorias')->insert($datos);

        return redirect()->route('productos')->with('estado', 'Categoría creada.');
    }

    private function retirarImagenSinUso(?string $url): void
    {
        $id = self::idImagen($url);
        if ($id && !DB::table('productos')->where('imagen_url', $url)->exists()) {
            DB::table('imagenes_producto')->where('id', $id)->delete();
        }
    }

    private function ajustarImagen(string $datos, string $tipo): string
    {
        $dimensiones = getimagesizefromstring($datos);
        if (!$dimensiones) {
            throw ValidationException::withMessages(['imagen' => 'La imagen está dañada o tiene un formato inválido.']);
        }
        [$ancho, $alto] = $dimensiones;
        if (max($ancho, $alto) <= 1600) {
            return $datos;
        }
        if (!extension_loaded('gd')) {
            throw ValidationException::withMessages(['imagen' => 'Este servidor no puede reducir imágenes. Usa una de hasta 1600 píxeles en su lado más largo.']);
        }
        $origen = @imagecreatefromstring($datos);
        if (!$origen) {
            throw ValidationException::withMessages(['imagen' => 'La imagen está dañada o no se pudo decodificar.']);
        }
        $escala = 1600 / max($ancho, $alto);
        $salida = imagescale($origen, max(1, (int) round($ancho * $escala)), max(1, (int) round($alto * $escala)));
        if (!$salida) {
            throw ValidationException::withMessages(['imagen' => 'No se pudo reducir la resolución de la imagen.']);
        }
        if ($tipo === 'image/png') {
            imagealphablending($salida, false);
            imagesavealpha($salida, true);
        }
        ob_start();
        try {
            $guardada = $tipo === 'image/png' ? imagepng($salida, null, 6) : imagejpeg($salida, null, 86);
            $resultado = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!$guardada || !$resultado || strlen($resultado) > 5 * 1024 * 1024) {
            throw ValidationException::withMessages(['imagen' => 'La imagen procesada supera los 5 MB o no se pudo guardar.']);
        }

        return $resultado;
    }

    public function imagen(string $imagen)
    {
        $url = "/media/productos/{$imagen}.png";
        abort_unless(DB::table('productos')->where('imagen_url', $url)->exists(), 404);
        $archivo = DB::table('imagenes_producto')->where('id', $imagen)->first(['tipo', 'datos']);
        abort_unless($archivo && in_array($archivo->tipo, ['image/png', 'image/jpeg'], true), 404);

        return response($archivo->datos, 200, [
            'Content-Type' => $archivo->tipo,
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public static function idImagen(?string $url): ?string
    {
        if ($url && preg_match('~\A/media/productos/([a-f0-9-]{36})\.png\z~', $url, $partes)) {
            return $partes[1];
        }

        return null;
    }
}
