@extends('layouts.erp')
@section('title', $actual ? 'Editar destino' : 'Agregar destino')
@section('content')
<div class="cfg-page">
    <p data-dialogo-omitir><a href="{{ route('personal.empleado', $empleado) }}">Volver a la ficha</a></p>
    @include('configuracion.medio')
</div>
@endsection
