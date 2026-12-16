@extends('layouts.erp')
@section('title', 'Facturación de prueba')
@section('content')
<div class="cfg-page erp-vista">
    <p data-dialogo-omitir><a href="{{ route('facturacion') }}">Volver a Comprobantes</a></p>
    <header class="cfg-header"><div><h1>Facturación de prueba</h1></div></header>
    <p>La activación comprueba que la llave y el RUC configurados correspondan al entorno demo.</p>
    <form method="post" class="form-panel" action="{{ route('facturacion.configurar') }}">
        @csrf
        @method('PUT')
        <label><input type="checkbox" name="habilitado" value="1" @checked(old('habilitado', $errors->isEmpty() && $config->habilitado))> Habilitar FactuSmart</label>
        @foreach(['serie_boleta' => 'Serie de boleta', 'serie_factura' => 'Serie de factura', 'serie_credito_boleta' => 'Serie de nota para boleta', 'serie_credito_factura' => 'Serie de nota para factura'] as $campo => $texto)
            <label for="{{ $campo }}">{{ $texto }}</label>
            <input id="{{ $campo }}" name="{{ $campo }}" maxlength="4" value="{{ old($campo, $config->$campo) }}">
        @endforeach
        <label for="anexo">Código de anexo</label>
        <input id="anexo" name="codigo_anexo" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" value="{{ old('codigo_anexo', $config->codigo_anexo) }}">
        <label for="igv">Tasa general del catálogo de prueba</label>
        <select id="igv" name="porcentaje_igv">
            <option value="18" @selected(old('porcentaje_igv', $config->porcentaje_igv) == 18)>18 %</option>
            <option value="10.5" @selected(old('porcentaje_igv', $config->porcentaje_igv) == 10.5)>10,5 %</option>
        </select>
        <button class="action" type="submit">Guardar configuración</button>
    </form>
</div>
@endsection
