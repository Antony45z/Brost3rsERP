@extends('layouts.publico', ['estilos' => ['InicioPage'], 'claseCuerpo' => 'home-body'])
@section('title', 'Página no encontrada')
@section('content')
<main class="home-wrap home-error"><img src="{{ asset('assets/brand/brosters-logo.webp') }}" alt="Brost3rs" width="96" height="96"><p class="home-kicker">ERROR 404</p><h1>Esta página no está en la carta.</h1><p>El enlace puede haber cambiado. Regresa al inicio para continuar.</p><a class="home-button" href="{{ route('home') }}">Volver al inicio →</a></main>
@endsection
