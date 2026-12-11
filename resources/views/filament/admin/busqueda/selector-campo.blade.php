{{-- "Buscar por" al borde derecho de la barra de búsqueda (ver Concerns\BusquedaPorCampo). --}}
@php
    // Desde la barra de las tablas (render hook) llega $componente; en las
    // barras propias, $this es la página.
    $pagina = $componente ?? $this;
    // Campo de fecha elegido (solo en tablas): Día / Mes / Año en lugar del texto.
    $esFecha = isset($componente) && method_exists($pagina, 'campoBusquedaEsFecha') && $pagina->campoBusquedaEsFecha();
    $meses = ['01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril', '05' => 'Mayo', '06' => 'Junio',
        '07' => 'Julio', '08' => 'Agosto', '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre'];
@endphp
@if (! method_exists($pagina, 'mostrarSelectorBusqueda') || $pagina->mostrarSelectorBusqueda())
    <div @class(['netley-buscar-por', 'netley-buscar-por--fecha' => $esFecha]) title="Buscar por">
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="campoBusqueda" aria-label="Buscar por">
                @foreach ($pagina->opcionesBusqueda() as $valor => $etiqueta)
                    <option value="{{ $valor }}">{{ $etiqueta }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>

        @if ($esFecha)
            {{-- Día → Mes → Año: Enter pasa al siguiente; cada cambio filtra.
                 Lo que falte queda como "cualquiera" (ver BusquedaGenerica::patronFecha). --}}
            <div class="netley-buscar-fecha" wire:key="buscar-fecha-{{ $pagina->campoBusqueda }}"
                x-data="{
                    d: '', m: '', a: '',
                    init() {
                        const t = String($wire.tableSearch ?? '').match(/^([\d_]{2})\/([\d_]{2})\/([\d_]{4})$/);
                        if (t) { this.d = t[1].includes('_') ? '' : t[1]; this.m = t[2].includes('_') ? '' : t[2]; this.a = t[3].includes('_') ? '' : t[3]; }
                    },
                    aplicar() {
                        const v = (this.d || this.m || this.a) ? (this.d || '__') + '/' + (this.m || '__') + '/' + (this.a || '____') : '';
                        $wire.set('tableSearch', v);
                    },
                    limpiar() { this.d = this.m = this.a = ''; this.aplicar(); this.$refs.d.focus(); },
                }">
                <x-filament::input.wrapper class="netley-buscar-fecha-dia">
                    <x-filament::input.select x-ref="d" x-model="d" x-on:change="aplicar()" aria-label="Día"
                        x-on:keydown.enter.prevent="$refs.m.focus()">
                        <option value="">Día</option>
                        @foreach (range(1, 31) as $n)
                            <option value="{{ sprintf('%02d', $n) }}">{{ $n }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper class="netley-buscar-fecha-mes">
                    <x-filament::input.select x-ref="m" x-model="m" x-on:change="aplicar()" aria-label="Mes"
                        x-on:keydown.enter.prevent="$refs.a.focus()">
                        <option value="">Mes</option>
                        @foreach ($meses as $valor => $nombre)
                            <option value="{{ $valor }}">{{ $nombre }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper class="netley-buscar-fecha-anio">
                    <x-filament::input.select x-ref="a" x-model="a" x-on:change="aplicar()" aria-label="Año"
                        x-on:keydown.enter.prevent="aplicar(); $el.blur()">
                        <option value="">Año</option>
                        @foreach (range((int) now()->year + 1, 2015) as $n)
                            <option value="{{ $n }}">{{ $n }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <button type="button" class="netley-buscar-fecha-limpiar" x-show="d || m || a" x-cloak
                    x-on:click="limpiar()" title="Quitar la fecha" aria-label="Quitar la fecha">✕</button>
            </div>
        @endif
    </div>
@endif
