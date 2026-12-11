{{-- "Buscar por" al borde derecho de la barra de búsqueda (ver Concerns\BusquedaPorCampo). --}}
@php
    // Desde la barra de las tablas (render hook) llega $componente; en las
    // barras propias, $this es la página.
    $pagina = $componente ?? $this;
    // Campo de fecha elegido (solo en tablas): Día / Mes / Año en lugar del texto.
    $esFecha = isset($componente) && method_exists($pagina, 'campoBusquedaEsFecha') && $pagina->campoBusquedaEsFecha();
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
            {{-- Día / Mes / Año a mano, en una fila: Enter pasa al siguiente y en
                 el año aplica (también al salir de cada casilla). Lo que se deje
                 vacío es "cualquiera" (ver BusquedaGenerica::patronFecha). --}}
            <div class="netley-buscar-fecha" wire:key="buscar-fecha-{{ $pagina->campoBusqueda }}"
                x-data="{
                    d: '', m: '', a: '',
                    init() {
                        const t = String($wire.tableSearch ?? '').match(/^([\d_]{2})\/([\d_]{2})\/([\d_]{4})$/);
                        if (t) { this.d = t[1].includes('_') ? '' : t[1]; this.m = t[2].includes('_') ? '' : t[2]; this.a = t[3].includes('_') ? '' : t[3]; }
                    },
                    dos(v, max) { const n = parseInt(v, 10); return (n >= 1 && n <= max) ? String(n).padStart(2, '0') : ''; },
                    aplicar() {
                        const d = this.dos(this.d, 31), m = this.dos(this.m, 12), a = /^\d{4}$/.test(this.a) ? this.a : '';
                        if (this.d) this.d = d;
                        if (this.m) this.m = m;
                        const v = (d || m || a) ? (d || '__') + '/' + (m || '__') + '/' + (a || '____') : '';
                        if (v !== ($wire.tableSearch ?? '')) $wire.set('tableSearch', v);
                    },
                    limpiar() { this.d = this.m = this.a = ''; this.aplicar(); this.$refs.d.focus(); },
                }">
                <x-filament::input.wrapper class="netley-buscar-fecha-dia">
                    <x-filament::input type="text" inputmode="numeric" maxlength="2" placeholder="DD" aria-label="Día"
                        x-ref="d" x-model="d" x-on:input="d = d.replace(/\D/g, '')" x-on:change="aplicar()"
                        x-on:keydown.enter.prevent="aplicar(); $refs.m.focus(); $refs.m.select()" />
                </x-filament::input.wrapper>
                <span class="netley-buscar-fecha-sep">/</span>
                <x-filament::input.wrapper class="netley-buscar-fecha-mes">
                    <x-filament::input type="text" inputmode="numeric" maxlength="2" placeholder="MM" aria-label="Mes"
                        x-ref="m" x-model="m" x-on:input="m = m.replace(/\D/g, '')" x-on:change="aplicar()"
                        x-on:keydown.enter.prevent="aplicar(); $refs.a.focus(); $refs.a.select()" />
                </x-filament::input.wrapper>
                <span class="netley-buscar-fecha-sep">/</span>
                <x-filament::input.wrapper class="netley-buscar-fecha-anio">
                    <x-filament::input type="text" inputmode="numeric" maxlength="4" placeholder="AAAA" aria-label="Año"
                        x-ref="a" x-model="a" x-on:input="a = a.replace(/\D/g, '')" x-on:change="aplicar()"
                        x-on:keydown.enter.prevent="aplicar()" />
                </x-filament::input.wrapper>
                <button type="button" class="netley-buscar-fecha-limpiar" x-show="d || m || a" x-cloak
                    x-on:click="limpiar()" title="Quitar la fecha" aria-label="Quitar la fecha">✕</button>
            </div>
        @endif
    </div>
@endif
