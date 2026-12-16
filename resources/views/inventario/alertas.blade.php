@extends('layouts.erp')
@section('title', 'Alertas de inventario')
@section('content')
<div class="inv-page erp-vista">
    <p><a href="{{ route('inventario') }}">Volver a Inventario</a></p>
    <header class="inv-header"><div><h1 class="inv-pageTitle">Alertas de inventario</h1></div></header>
    @if($alertas->contains(fn ($alerta) => !$alerta->leida))
        <form method="post" action="{{ route('alertas.leer') }}">
            @csrf
            <input type="hidden" name="hasta" value="{{ $alertas->max('id') }}">
            <button class="action" type="submit">Marcar como leídas</button>
        </form>
    @endif
    <ul>
        @forelse($alertas as $alerta)
            <li>
                {{ $alerta->resuelta ? 'Resuelta' : ($alerta->leida ? 'Leída' : 'Nueva') }} · {{ $alerta->fecha }} · {{ $alerta->mensaje }}
                <a href="{{ route('inventario.kardex', $alerta->insumo_id) }}">Ver Kardex</a>
            </li>
        @empty
            <li>Sin alertas de stock.</li>
        @endforelse
    </ul>
    @include('layouts.paginacion', ['paginas' => $alertas])
</div>
@endsection
