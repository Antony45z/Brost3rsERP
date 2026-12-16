@extends('layouts.erp')
@section('title', 'Archivo demasiado grande')
@section('content')
    <h1>Archivo demasiado grande</h1>
    <p>La solicitud supera el límite de carga del servidor. Si estás subiendo una foto, reduce su tamaño y vuelve a intentarlo.</p>
    <p><a href="{{ route('productos') }}">Volver a Productos</a></p>
@endsection
