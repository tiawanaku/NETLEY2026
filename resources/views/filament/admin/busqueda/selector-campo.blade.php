{{-- "Buscar por" al borde derecho de la barra de búsqueda (ver Concerns\BusquedaPorCampo). --}}
@php
    // Desde la barra de las tablas (render hook) llega $componente; en las
    // barras propias, $this es la página.
    $pagina = $componente ?? $this;
@endphp
@if (! method_exists($pagina, 'mostrarSelectorBusqueda') || $pagina->mostrarSelectorBusqueda())
    <div class="netley-buscar-por" title="Buscar por">
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="campoBusqueda" aria-label="Buscar por">
                @foreach ($pagina->opcionesBusqueda() as $valor => $etiqueta)
                    <option value="{{ $valor }}">{{ $etiqueta }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </div>
@endif
