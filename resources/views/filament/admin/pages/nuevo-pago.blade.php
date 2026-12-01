<x-filament-panels::page>
    @if ($this->cliente)
        {{-- Cliente elegido: su nombre y "Cambiar cliente" para volver a buscar. --}}
        <div class="netley-pago-elegido">
            <div>
                <span class="netley-pago-elegido-etiqueta">Cliente</span>
                <strong>{{ $this->cliente->nombre_completo }}</strong>
                <span class="netley-pago-elegido-datos">
                    CI {{ $this->cliente->ci }}{{ $this->cliente->telefono ? ' · Tel. '.$this->cliente->telefono : '' }}
                </span>
            </div>
            <x-filament::button color="gray" icon="heroicon-m-magnifying-glass" wire:click="cambiarCliente">
                Cambiar cliente
            </x-filament::button>
        </div>

        @forelse ($this->casos as $caso)
            {{-- Plan de pagos del caso: la misma tabla de su pestaña Pagos (historial + "Registrar pago"). --}}
            <div class="netley-pago-caso" wire:key="nuevo-pago-caso-{{ $caso->id }}">
                <div class="netley-pago-caso-titulo">
                    <a href="{{ \App\Filament\Admin\Resources\Casos\CasoResource::getUrl('edit', ['record' => $caso]) }}">Caso N° {{ $caso->id }}</a>
                    <span>{{ $caso->materia_legal }}{{ $caso->delito?->delito ? ' · '.$caso->delito->delito : '' }}</span>
                    @if ($caso->estado)
                        <span class="netley-pago-caso-estado">{{ $caso->estado->getLabel() }}</span>
                    @endif
                </div>

                @livewire(\App\Filament\Admin\Resources\Casos\RelationManagers\PlanesPagoRelationManager::class, [
                    'ownerRecord' => $caso,
                    'pageClass' => \App\Filament\Admin\Resources\Casos\Pages\EditCaso::class,
                ], key('nuevo-pago-plan-'.$caso->id))
            </div>
        @empty
            <x-filament::section>
                Este cliente no tiene casos registrados.
            </x-filament::section>
        @endforelse
    @else
        {{-- Listado de clientes ejecutivos: "Pagos" abre su plan de pagos para cobrar. --}}
        @include('filament.admin.pagos.lista-clientes', ['boton' => 'Pagos', 'icono' => 'heroicon-m-banknotes'])
    @endif
</x-filament-panels::page>
