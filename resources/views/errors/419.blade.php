@extends('layouts.publico', ['estilos' => ['InicioPage'], 'claseCuerpo' => 'home-body'])
@section('title', 'Sesión vencida')
@section('content')
<main class="home-wrap home-error">
    <h1>La sesión venció</h1>
    <p>Abre la pantalla de nuevo y revisa los datos del formulario antes de enviarlo.</p>
    <a class="home-button" href="{{ auth()->check() ? route('dashboard') : route('login') }}">{{ auth()->check() ? 'Volver al resumen' : 'Ingresar de nuevo' }}</a>
</main>
@endsection
