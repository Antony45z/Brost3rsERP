@php($integridadScript = config('assets.js.'.$script))
<script src="{{ asset('js/'.$script.'.js') }}?v={{ rawurlencode(substr($integridadScript, 7, 12)) }}" integrity="{{ $integridadScript }}" crossorigin="anonymous" defer></script>
