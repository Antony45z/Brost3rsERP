@extends('layouts.erp')
@section('title', $producto ? 'Editar producto' : 'Nuevo producto')
@section('content')
<div class="erp-formulario">
    <p data-dialogo-omitir><a href="{{ route('productos') }}">Volver a Productos</a></p>
    <h1>{{ $producto ? 'Editar producto' : 'Nuevo producto' }}</h1>
    @if($categorias->isEmpty())
        <p>Crea una categoría en Productos para registrar el primer plato.</p>
    @else
        <form method="post" class="form-panel" enctype="multipart/form-data" action="{{ $producto ? route('productos.actualizar', $producto->id) : route('productos.crear') }}">
            @csrf
            @if($producto)
                @method('PUT')
            @endif
            <label for="nombre">Nombre</label>
            <input id="nombre" name="nombre" value="{{ old('nombre', $producto->nombre ?? '') }}" maxlength="120" required>
            <label for="descripcion">Descripción</label>
            <input id="descripcion" name="descripcion" value="{{ old('descripcion', $producto->descripcion ?? '') }}" maxlength="255">
            <label for="categoria">Categoría</label>
            <select id="categoria" name="categoria_id" required>
                @foreach($categorias as $categoria)
                    <option value="{{ $categoria->id }}" @selected(old('categoria_id', $producto->categoria_id ?? '') == $categoria->id)>{{ $categoria->nombre }}</option>
                @endforeach
            </select>
            <label for="precio">Precio (S/)</label>
            <input id="precio" name="precio" type="number" min="0" step="0.01" value="{{ old('precio', $producto->precio ?? '') }}" required>
            <label for="estado-producto">Estado</label>
            <select id="estado-producto" name="disponible">
                <option value="1" @selected(old('disponible', $producto->disponible ?? 1) == 1)>Activo</option>
                <option value="0" @selected(old('disponible', $producto->disponible ?? 1) == 0)>Pausado</option>
            </select>
            <label for="imagen">Imagen del producto</label>
            <input id="imagen" name="imagen" data-foto-previa type="file" accept="image/png,image/jpeg" aria-describedby="imagen-ayuda">
            <small id="imagen-ayuda">PNG o JPEG. Hasta 5 MB y 4096 × 4096 píxeles. Con GD habilitado, las imágenes grandes se reducen a 1600 píxeles en el lado más largo.</small>
            <canvas data-foto-lienzo aria-label="Vista previa de la imagen del producto" role="img" hidden></canvas>
            <p data-foto-estado role="status"></p>
            @if($producto?->imagen_url)
                @include('catalogo.foto', ['url' => $producto->imagen_url])
                <label><input name="quitar_imagen" type="checkbox" value="1" @checked(old('quitar_imagen'))> Quitar la imagen actual</label>
            @endif
            <button type="submit" class="action">Guardar producto</button>
        </form>
        @if($producto)
            <p><a aria-haspopup="dialog" data-dialogo-ruta="inv-modalWide rec-modalXL" href="{{ route('productos.receta', $producto->id) }}">Configurar receta</a></p>
            @if(auth()->user()->esAdministrador())
                @include('facturacion.producto')
            @endif
        @endif
    @endif
</div>
@endsection
