<!doctype html>
<html lang="es-PE">
<head>@include('layouts.recursos')</head>
<body @if($claseCuerpo ?? null) class="{{ $claseCuerpo }}" @endif>
    @yield('content')
    @stack('scripts')
</body>
</html>
