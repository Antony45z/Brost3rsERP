<dl class="pos-importes cuenta-importes">
    <div><dt>Subtotal</dt><dd>S/ {{ number_format((float) $subtotal, 2) }}</dd></div>
    <div><dt>Descuento</dt><dd>{{ (float) $descuento > 0 ? '−' : '' }}S/ {{ number_format((float) $descuento, 2) }}</dd></div>
    <div class="pos-importe-total"><dt>{{ $etiquetaTotal ?? 'Total' }}</dt><dd>S/ {{ number_format((float) $total, 2) }}</dd></div>
</dl>
