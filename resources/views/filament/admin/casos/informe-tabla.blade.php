{{--
    "Registrar informe del actuado": tabla con las mismas columnas (Fecha,
    Hora, Actuado, Detalle, Responsable, Pendiente, Alarma) para el actuado
    SOLICITADO (solo lectura) y el INFORME (lo único editable).
    Campo ViewField "actuados" (ver SeguimientoProceso::formularioInforme
    con $soloUno). $caso, $opcionesActuado, $opcionesPersonal.
--}}
@php
    $statePath = $getStatePath();
    $filas = $getState() ?? [];
    $solicitados = $caso->actuados()->with('personal')->whereIn('id', collect($filas)->pluck('origen_id')->filter())->get()->keyBy('id');
@endphp

<x-filament-forms::field-wrapper :field="$field">
    <div class="netley-inf-tabla-wrap">
        <table class="netley-inf-tabla">
            <colgroup>
                <col style="width:6.5rem"><col style="width:9.5rem"><col style="width:7rem"><col style="width:11rem">
                <col><col style="width:13rem"><col style="width:5.5rem"><col style="width:5rem">
            </colgroup>
            <thead>
                <tr>
                    <th></th><th>Fecha</th><th>Hora</th><th>Actuado</th><th>Detalle</th><th>Responsable</th>
                    <th class="netley-c">Pendiente</th><th class="netley-c">Alarma</th>
                </tr>
            </thead>
            @foreach ($filas as $k => $fila)
                @php $sol = $solicitados->get($fila['origen_id'] ?? 0); @endphp
                <tbody wire:key="inf-{{ $k }}">
                    {{-- Solicitado: solo lectura. --}}
                    <tr class="netley-inf-solicitado">
                        <th>
                            Solicitado
                            @if ($sol?->vencido)
                                <span class="netley-lseg-vencido">Vencido</span>
                            @endif
                        </th>
                        @if ($sol)
                            <td>{{ $sol->fecha?->format('d/m/Y') ?? '—' }}</td>
                            <td>{{ $sol->hora_corta ?? '—' }}</td>
                            <td><strong>{{ $sol->tipo }}</strong></td>
                            <td><strong>{{ $sol->detalle ?: '—' }}</strong></td>
                            <td>{{ $sol->personal?->nombre_completo ?? '—' }}</td>
                            <td class="netley-c">—</td>
                            <td class="netley-c">{!! $sol->alarma ? '<span class="netley-punto netley-punto--alarma is-on"></span>' : '—' !!}</td>
                        @else
                            <td colspan="7" class="netley-inf-nuevo">Actuado realizado que no estaba solicitado.</td>
                        @endif
                    </tr>
                    {{-- Informe: lo único que se llena. --}}
                    <tr class="netley-inf-informe">
                        <th>Informe</th>
                        <td>
                            <x-filament::input.wrapper>
                                <x-filament::input type="date" wire:model="{{ $statePath }}.{{ $k }}.fecha" data-ahora="fecha" data-enter-nav="true" />
                            </x-filament::input.wrapper>
                        </td>
                        <td>
                            <x-filament::input.wrapper>
                                <x-filament::input type="time" wire:model="{{ $statePath }}.{{ $k }}.hora" data-ahora="hora" data-enter-nav="true" />
                            </x-filament::input.wrapper>
                        </td>
                        <td>
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model="{{ $statePath }}.{{ $k }}.tipo" data-enter-nav="true">
                                    @foreach ($opcionesActuado as $valor => $texto)
                                        <option value="{{ $valor }}">{{ $texto }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </td>
                        <td>
                            <x-filament::input.wrapper>
                                {{-- Crece hacia abajo mientras se escribe para ver todo el texto. --}}
                                <textarea rows="1" maxlength="500" placeholder="Qué se hizo"
                                    class="fi-input netley-inf-detalle"
                                    wire:model="{{ $statePath }}.{{ $k }}.detalle" data-enter-nav="true"
                                    x-data="{ ajustar() { $el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 'px' } }"
                                    x-init="$nextTick(() => ajustar())"
                                    x-on:input="ajustar()"></textarea>
                            </x-filament::input.wrapper>
                        </td>
                        <td>
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model="{{ $statePath }}.{{ $k }}.personal_id" data-enter-nav="true">
                                    <option value="">Elegir…</option>
                                    @foreach ($opcionesPersonal as $id => $nombre)
                                        <option value="{{ $id }}">{{ $nombre }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </td>
                        <td class="netley-c">
                            <x-filament::input.checkbox wire:model="{{ $statePath }}.{{ $k }}.pendiente" />
                        </td>
                        <td class="netley-c">
                            <x-filament::input.checkbox wire:model="{{ $statePath }}.{{ $k }}.alarma" />
                        </td>
                    </tr>
                </tbody>
            @endforeach
        </table>
    </div>
</x-filament-forms::field-wrapper>
