{{--
    "X" arriba a la derecha: baja un escalón de la ruta de navegación (ver
    Support\BotonCerrar); en una pantalla principal, al Escritorio.
--}}
<a href="{{ $destino ?? $escritorio }}" class="netley-cerrar" title="Cerrar" aria-label="Cerrar">
    <x-filament::icon icon="heroicon-o-x-mark" class="netley-cerrar-icono" />
</a>
