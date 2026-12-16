@extends('layouts.erp')
@section('title', 'Proveedores')
@section('content')
<div class="ab-page erp-vista">
    <p><a href="{{ route('compras') }}">Volver a Compras</a></p>
    <header class="ab-header"><div><h1>Proveedores</h1></div></header>
    <details class="form-panel" data-dialogo-fragmento="proveedor" data-dialogo-panel="ab-dialog" @if($registro || $errors->any()) open @endif>
    <summary>{{ $registro ? 'Editar proveedor' : 'Nuevo proveedor' }}</summary>
    <form class="form-panel" method="post" action="{{ $registro ? route('compras.proveedor.actualizar', $registro->id) : route('compras.proveedor.guardar') }}">
        @csrf
        @if($registro) @method('PUT') @endif
        <label for="razon-social">Razón social</label>
        <input id="razon-social" name="razon_social" maxlength="150" value="{{ old('razon_social', $registro->razon_social ?? '') }}" required>
        <label for="ruc">RUC</label>
        <input id="ruc" name="ruc" inputmode="numeric" maxlength="11" pattern="[0-9]{11}" value="{{ old('ruc', $registro->ruc ?? '') }}">
        @include('personal.contacto', ['maxCorreo' => 100])
        <label><input type="checkbox" name="activo" value="1" @checked(old('activo', $errors->isEmpty() && ($registro->activo ?? true)))> Proveedor activo</label>
        <button type="submit" class="action">Guardar proveedor</button>
    </form>
    </details>
    @include('compras.proveedores-tabla')
</div>
@endsection
