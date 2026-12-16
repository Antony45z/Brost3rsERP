    <div class="table-scroll ab-tableWrap" tabindex="0" role="region" aria-label="Proveedores registrados">
        <table class="ab-table">
            <thead><tr><th scope="col">Proveedor</th><th scope="col">RUC</th><th scope="col">Contacto</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead>
            <tbody>
                @forelse($proveedores as $proveedor)
                    <tr><th scope="row">{{ $proveedor->razon_social }}<small>{{ $proveedor->direccion ?? "" }}</small></th><td>{{ $proveedor->ruc ?? 'Sin RUC' }}</td><td>{{ $proveedor->telefono ?? '—' }}<small>{{ $proveedor->email ?? '' }}</small></td><td>{{ $proveedor->activo ? 'Activo' : 'Inactivo' }}</td><td><a class="ab-control" aria-haspopup="dialog" data-dialogo-ruta="ab-dialog" data-dialogo-fragmento="proveedor" href="{{ route('compras.proveedor.editar', $proveedor->id) }}">Editar <span class="sr-only">{{ $proveedor->razon_social }}</span></a></td></tr>
                @empty
                    <tr><td colspan="5">No hay proveedores registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('layouts.paginacion', ['paginas' => $proveedores])
