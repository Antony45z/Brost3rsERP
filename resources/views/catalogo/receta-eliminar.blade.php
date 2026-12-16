<details class="form-panel">
    <summary>Eliminar receta<span class="sr-only"> de {{ $producto->nombre }}</span></summary>
    <form method="post" action="{{ route('productos.receta.eliminar', $producto->id) }}">
        @csrf
        @method('DELETE')
        <p>Se conservarán el producto y su historial. El producto y los combos que lo incluyan quedarán fuera del punto de venta hasta contar con una receta válida.</p>
        <button type="submit" class="prod-danger">Confirmar eliminación de receta</button>
    </form>
</details>
