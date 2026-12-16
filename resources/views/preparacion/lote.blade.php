@extends('layouts.erp')
@section('title', 'Registrar preparación')
@section('content')
<div class="erp-formulario">
    <p data-dialogo-omitir><a href="{{ route('preparacion') }}">Volver a Preparación</a></p>
    <h1>{{ $actual->nombre }}</h1>
    @include('preparacion.lote-formulario', ['encabezadoExterno' => true])
</div>
@endsection
@push('scripts')
    @include('layouts.script', ['script' => 'preparacion-lote'])
@endpush
