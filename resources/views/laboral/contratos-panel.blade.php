    <div class="em-panelHeader">
        <h3>Contratos e historial</h3>
    <details class="form-panel" @if($actual || $errors->hasAny(['codigo', 'cargo', 'tipo', 'inicio', 'fin', 'sueldo', 'archivo', 'notas'])) open @endif data-dialogo-panel="mg-dialog" data-dialogo-fragmento="contrato">
        <summary>{{ $actual ? 'Editar contrato' : 'Registrar contrato' }}</summary>
        <form method="post" enctype="multipart/form-data" action="{{ $actual ? route('laboral.contrato.actualizar', [$usuario->id, $actual->id]) : route('laboral.contrato', $usuario->id) }}">
            @csrf
            @if($actual) @method('PUT') @endif
            <label for="contrato-codigo">Código</label>
            <input id="contrato-codigo" name="codigo" maxlength="50" required value="{{ old('codigo', $actual->codigo ?? '') }}">
            <label for="contrato-cargo">Cargo</label>
            <input id="contrato-cargo" name="cargo" maxlength="100" required value="{{ old('cargo', $actual->cargo ?? '') }}">
            <label for="contrato-tipo">Tipo de contrato</label>
            <select id="contrato-tipo" name="tipo">
                <option value="indefinido">Indefinido</option>
                <option value="plazo_fijo" @selected(old('tipo', $actual->tipo ?? '') === 'plazo_fijo')>Plazo fijo</option>
            </select>
            <label for="contrato-inicio">Fecha de inicio</label>
            <input id="contrato-inicio" name="inicio" type="date" required value="{{ old('inicio', $actual->inicio ?? '') }}">
            <label for="contrato-fin">Fecha de fin para plazo fijo</label>
            <input id="contrato-fin" name="fin" type="date" value="{{ old('fin', $actual->fin ?? '') }}">
            <label for="contrato-sueldo">Sueldo (S/)</label>
            <input id="contrato-sueldo" name="sueldo" type="number" min="0.01" step="0.01" required value="{{ old('sueldo', $actual->sueldo ?? '') }}">
            <label for="contrato-archivo">Adjunto del contrato (PDF)</label>
            <input id="contrato-archivo" name="archivo" type="file" accept="application/pdf">
            <label for="contrato-notas">Notas</label>
            <textarea id="contrato-notas" name="notas" maxlength="1000">{{ old('notas', $actual->notas ?? '') }}</textarea>
            <button type="submit" class="action">Guardar contrato</button>
        </form>
    </details>
    </div>
    <p class="mg-note">Conserva contratos anteriores y registra cada renovación. La remuneración es mensual. Se muestran hasta 200 contratos.</p>
    <div class="em-contractList">
        @forelse($contratos->take(200) as $contrato)
            @php
                $hoy = now('America/Lima')->toDateString();
                [$estadoContrato, $tono] = match (true) {
                    $contrato->estado === 'finalizado' => ['Finalizado', 'muted'],
                    $contrato->inicio > $hoy => ['Por iniciar', 'warning'],
                    $contrato->fin && $contrato->fin < $hoy => ['Vencido', 'danger'],
                    default => ['Vigente', 'success']
                };
                $diasAlVencimiento = $contrato->fin && $contrato->estado === 'activo' ?
                    (int) \Illuminate\Support\Carbon::parse($hoy)->diffInDays($contrato->fin, false) : null;
            @endphp
            <article class="em-record">
                <header class="em-recordHeader"><h4>{{ $contrato->codigo }} · {{ $contrato->cargo }}</h4>
                    <div class="em-recordBadges"><span class="em-badge" data-state="{{ $tono }}">{{ $estadoContrato }}</span>
                        @if($diasAlVencimiento !== null && $diasAlVencimiento >= 0 && $diasAlVencimiento <= 30)
                            <span class="em-badge" data-state="warning">{{ $diasAlVencimiento === 0 ? 'Vence hoy' : 'Vence en '.$diasAlVencimiento.' días' }}</span>
                        @endif
                    </div>
                </header>
                <p>{{ $contrato->tipo === 'plazo_fijo' ? 'Plazo fijo' : 'Indefinido' }} · {{ \Illuminate\Support\Carbon::parse($contrato->inicio)->format('d/m/Y') }} — {{ $contrato->fin ? \Illuminate\Support\Carbon::parse($contrato->fin)->format('d/m/Y') : 'Sin fecha de fin' }}</p>
                <p><strong>S/ {{ $contrato->sueldo }}</strong> al mes</p>
                @if($contrato->notas)<p class="mg-note">{{ $contrato->notas }}</p>@endif
                @foreach($archivos->get($contrato->id, collect()) as $archivo)
                    <p><a href="{{ route('laboral.archivo', $archivo->archivo_id) }}">{{ $archivo->nombre }}</a></p>
                @endforeach
                @if($archivos->get($contrato->id, collect())->isEmpty() && $contrato->documento_id)
                    <p><a href="{{ route('laboral.archivo', $contrato->documento_id) }}">Descargar contrato</a></p>
                @endif
                @if($contrato->estado === 'activo')
                    <div class="em-recordActions"><a class="ab-control" aria-haspopup="dialog" data-dialogo-ruta="mg-dialog" data-dialogo-fragmento="contrato" href="{{ route('laboral.editar', [$usuario->id, $contrato->id]) }}">Editar <span class="sr-only">contrato {{ $contrato->codigo }}</span></a>
                    <details class="form-panel" data-dialogo-panel="mg-dialog">
                        <summary>Finalizar <span class="sr-only">contrato</span></summary>
                        <form method="post" action="{{ route('laboral.finalizar', [$usuario->id, $contrato->id]) }}">
                            @csrf
                            <label for="fin-{{ $contrato->id }}">Fecha de finalización</label>
                            <input id="fin-{{ $contrato->id }}" name="fin" type="date" min="{{ $contrato->inicio }}" max="{{ now('America/Lima')->toDateString() }}" required>
                            <button class="action" type="submit">Confirmar finalización</button>
                        </form>
                    </details></div>
                @endif
            </article>
        @empty
            <p class="em-empty">Este empleado aún no tiene contratos. Registra uno para abrir sus periodos de sueldo.</p>
        @endforelse
    </div>
