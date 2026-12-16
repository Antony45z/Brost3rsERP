@extends('layouts.publico', ['estilos' => ['InicioPage'], 'claseCuerpo' => 'home-body'])
@section('title', 'Acceso restringido')
@section('content')
<main class="home-wrap home-error">
    <h1>Tu cuenta no tiene acceso a esta pantalla</h1>
    <p>Vuelve al resumen para consultar las opciones de tu rol.</p>
    <a class="home-button" href="{{ auth()->check() ? route('dashboard') : route('login') }}">Continuar</a>
</main>
@endsection
