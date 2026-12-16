@extends('layouts.erp')
@section('title', 'Ficha laboral')
@section('content')
<div class="mg-page erp-vista">
    <p data-dialogo-omitir><a href="{{ route('personal.empleado', $usuario->id) }}">Volver a la cuenta</a></p>
    <header class="mg-header"><div><h1>Ficha laboral de {{ $usuario->nombre }}</h1></div></header>
    @include('laboral.contratos-panel')
    @include('laboral.pagos-panel')
</div>
@endsection
