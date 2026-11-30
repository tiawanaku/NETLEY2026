{{-- Ventana flotante del recibo del anticipo (ver ClienteCasoWizard::botonImprimirRecibo()). --}}
@if ($url)
    <iframe id="netley-recibo-frame" src="{{ $url }}" title="Recibo" style="width:100%;height:65vh;border:1px solid rgb(229 231 235);border-radius:.5rem;background:#fff"></iframe>
@else
    <p>No se encontró el pago del anticipo.</p>
@endif
