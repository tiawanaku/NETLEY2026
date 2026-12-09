{{--
    Actuados realizados: Diario / Anteriores (ver Pages\ActuadosRealizados).
    Mismo estilo que las pestañas del proceso (Datos del proceso, Pagos…):
    centradas, del ancho de sus opciones y con ícono.
--}}
@php $conteos = $this->conteos(); @endphp
<x-filament::tabs label="Actuados realizados" class="netley-tabs-centro">
    @foreach (\App\Filament\Admin\Pages\ActuadosRealizados::VISTAS as $clave => $texto)
        <x-filament::tabs.item
            :active="$this->vista === $clave"
            :icon="$clave === 'diario' ? 'heroicon-o-calendar-days' : 'heroicon-o-clock'"
            :badge="$conteos[$clave]"
            wire:click="elegirVista('{{ $clave }}')">
            {{ $texto }}
        </x-filament::tabs.item>
    @endforeach
</x-filament::tabs>
