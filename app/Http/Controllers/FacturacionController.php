<?php

namespace App\Http\Controllers;

use App\Domain\Fiscal\Comprobantes;
use App\Domain\Fiscal\FactuSmart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class FacturacionController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate(['buscar' => ['nullable', 'string', 'max:150'], 'abrir' => ['nullable', 'uuid']]);
        $buscar = trim($filtros['buscar'] ?? '');
        $abrir = strtolower($filtros['abrir'] ?? '');
        $documentos = $this->consulta($request)
            ->when($buscar !== '', fn ($q) => $q->where(function ($criterios) use ($buscar) {
                foreach (['v.codigo', 'd.serie_numero', 'd.receptor_numero', 'd.receptor_nombre'] as $campo) {
                    $criterios->orWhere($campo, 'like', '%'.$buscar.'%');
                }
            }))
            ->when($abrir !== '', fn ($q) => $q->orderByRaw('CASE WHEN d.id = ? THEN 0 ELSE 1 END', [$abrir]))
            ->orderByDesc('d.creado_en')->paginate(25, ['d.id', 'd.tipo', 'd.serie_numero', 'd.estado', 'd.total', 'd.creado_en', 'd.receptor_nombre', 'd.receptor_numero', 'v.codigo', 'v.estado as venta_estado'])->appends(['buscar' => $buscar]);
        $estados = Comprobantes::ESTADOS;

        return view('facturacion.index', compact('documentos', 'estados', 'buscar', 'abrir'));
    }

    public function detalle(Request $request, string $id)
    {
        $documento = $this->documento($request, $id);
        $eventos = DB::table('eventos_fiscales')->where('documento_id', $id)->latest('id')->limit(25)->get();
        $baja = DB::table('bajas_fiscales')->where('documento_id', $id)->first();
        $nota = DB::table('documentos_fiscales')->where('original_id', $id)->value('id');
        $estados = Comprobantes::ESTADOS;

        return view('facturacion.detalle', compact('documento', 'eventos', 'baja', 'nota', 'estados'));
    }

    public function sincronizar(Request $request, Comprobantes $comprobantes, string $id)
    {
        $this->documento($request, $id);
        $comprobantes->sincronizar($id, $request->user());

        return redirect()->route('facturacion.detalle', $id)->with('estado', 'Consulta del comprobante completada.');
    }

    public function reenviar(Request $request, Comprobantes $comprobantes, string $id)
    {
        $comprobantes->reenviar($this->documento($request, $id), $request->user());

        return back()->with('estado', 'Estado del comprobante actualizado.');
    }

    public function archivo(Request $request, Comprobantes $comprobantes, string $id, string $tipo)
    {
        $datos = $request->validate(['formato' => ['nullable', Rule::in(['ticket', 'ticket58'])]]);
        $formato = $tipo === 'pdf' ? ($datos['formato'] ?? '') : '';
        $documento = $this->documento($request, $id);
        $archivo = $comprobantes->archivo($documento, $tipo, $formato);
        [$mime, $extension] = match ($tipo) {
            'pdf' => ['application/pdf', 'pdf'], 'xml' => ['application/xml', 'xml'], 'cdr' => ['application/zip', 'zip'],
        };

        return response($archivo, 200, [
            'Content-Type' => $mime, 'Content-Disposition' => "attachment; filename=\"factusmart-prueba-{$id}.{$extension}\"",
        ]);
    }

    public function baja(Request $request, Comprobantes $comprobantes, string $id)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate(['motivo' => 'required|string|min:8|max:200']);
        $comprobantes->baja($this->documento($request, $id), $datos['motivo'], $request->user());

        return back()->with('estado', 'Solicitud de baja registrada. Revisa su estado.');
    }

    public function estadoBaja(Request $request, Comprobantes $comprobantes, string $id)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $comprobantes->actualizarBaja($this->documento($request, $id), $request->user());

        return back()->with('estado', 'Consulta de baja completada.');
    }

    public function recuperarTicket(Request $request, Comprobantes $comprobantes, string $id)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $ticket = $request->validate(['ticket' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,80}\z/']])['ticket'];
        $comprobantes->vincularTicket($this->documento($request, $id), $ticket, $request->user());

        return back()->with('estado', 'Ticket de baja verificado y vinculado.');
    }

    public function nota(Request $request, Comprobantes $comprobantes, string $id)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate(['motivo' => 'required|string|min:8|max:200']);
        $nota = $comprobantes->notaCredito($this->documento($request, $id), $datos['motivo'], $request->user());

        return redirect()->route('facturacion.detalle', $nota)->with('estado', 'Nota de crédito de prueba guardada.');
    }

    public function corregir(Request $request, Comprobantes $comprobantes, string $id)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate(\App\Http\Requests\Carrito::fiscal());
        $nuevo = $comprobantes->corregir($this->documento($request, $id), $datos, $request->user());

        return redirect()->route('facturacion.detalle', $nuevo)->with('estado', 'Solicitud corregida. Verifica los datos antes del envío.');
    }

    public function configuracion(Request $request)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $config = DB::table('facturacion_config')->where('id', 1)->first();

        return view('facturacion.configuracion', compact('config'));
    }

    public function configurar(Request $request, FactuSmart $api)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        $datos = $request->validate([
            'habilitado' => ['sometimes', 'accepted'],
            'serie_boleta' => ['required_with:habilitado', 'nullable', 'regex:/\AB[A-Z0-9]{3}\z/'],
            'serie_factura' => ['required_with:habilitado', 'nullable', 'regex:/\AF[A-Z0-9]{3}\z/'],
            'serie_credito_boleta' => ['nullable', 'regex:/\AB[A-Z0-9]{3}\z/'],
            'serie_credito_factura' => ['nullable', 'regex:/\AF[A-Z0-9]{3}\z/'],
            'codigo_anexo' => ['nullable', 'digits:4'], 'porcentaje_igv' => ['required', Rule::in(['18', '10.5'])],
        ]);
        if ($request->boolean('habilitado')) {
            try {
                $api->entorno();
            } catch (RuntimeException) {
                throw ValidationException::withMessages(['habilitado' => 'Verifica la llave de prueba y el entorno demo en FactuSmart.']);
            }
        }
        DB::table('facturacion_config')->where('id', 1)->update(array_replace($datos, [
            'habilitado' => $request->boolean('habilitado'), 'actualizado_por' => $request->user()->id, 'actualizado_en' => now('America/Lima'),
        ]));

        return back()->with('estado', 'Configuración de facturación de prueba guardada.');
    }

    public function producto(Request $request, int $producto)
    {
        abort_unless($request->user()->esAdministrador(), 403);
        abort_unless(DB::table('productos')->where('id', $producto)->exists(), 404);
        $datos = $request->validate([
            'unidad' => ['required', 'regex:/\A[A-Z0-9]{3}\z/'], 'afectacion' => ['required', Rule::in(['10', '20', '30'])],
            'porcentaje_igv' => ['required', Rule::in(['18', '10.5', '0'])],
        ]);
        if (($datos['afectacion'] === '10') === ((float) $datos['porcentaje_igv'] === 0.0)) {
            throw ValidationException::withMessages(['porcentaje_igv' => 'Para una operación gravada usa una tasa mayor a cero. Para inafecta o exonerada usa cero.']);
        }
        DB::table('productos_fiscales')->updateOrInsert(['producto_id' => $producto], $datos);

        return back()->with('estado', 'Configuración fiscal del producto guardada.');
    }

    private function consulta(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor->puedeAtenderMesas(), 403);

        return DB::table('documentos_fiscales as d')->join('ventas as v', 'v.id', '=', 'd.venta_id')
            ->when(!$actor->esOperador(), fn ($q) => $q->where('v.usuario_id', $actor->id)->whereNotNull('v.pedido_mesa_id'));
    }

    private function documento(Request $request, string $id): object
    {
        return $this->consulta($request)->where('d.id', $id)->first(['d.*', 'v.codigo']) ?? abort(404);
    }
}
