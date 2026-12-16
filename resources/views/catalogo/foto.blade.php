@if($id = \App\Http\Controllers\CatalogoController::idImagen($url))
    <img class="foto-producto" src="{{ route('productos.imagen', $id) }}" alt="" width="96" height="72" loading="lazy" decoding="async">
@endif
