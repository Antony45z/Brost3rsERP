<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title') · Brost3rs ERP</title>
<link rel="icon" href="{{ asset('assets/brand/brosters-logo.webp') }}">
@foreach(array_unique(['fuentes', 'variables', 'reset', 'Gestion', ...($estilos ?? []), 'theme', 'AppShell', 'UI', 'blade']) as $estilo)
    @php($integridad = config('assets.css.'.$estilo))
    <link rel="stylesheet" href="{{ asset('css/'.$estilo.'.css') }}?v={{ rawurlencode(substr($integridad, 7, 12)) }}" integrity="{{ $integridad }}" crossorigin="anonymous">
@endforeach
@php($integridadTema = config('assets.js.theme'))
<script src="{{ asset('js/theme.js') }}?v={{ rawurlencode(substr($integridadTema, 7, 12)) }}" integrity="{{ $integridadTema }}" crossorigin="anonymous"></script>
