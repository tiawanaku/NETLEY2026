{{-- Pagos › Resumen de pagos (ver Pages\VerPagos). --}}
@php $bs = fn ($m) => \App\Filament\Admin\Support\ResumenPago::bs((float) $m); @endphp

<x-filament-panels::page>
    @if ($this->cliente)
        <div class="netley-pago-elegido">
            <div>
                <span class="netley-pago-elegido-etiqueta">Cliente</span>
                <strong>{{ $this->cliente->nombre_completo }}</strong>
                <span class="netley-pago-elegido-datos">ID cliente {{ $this->cliente->numero }} · CI {{ $this->cliente->ci }}</span>
            </div>
            <x-filament::button color="gray" icon="heroicon-m-arrow-uturn-left" wire:click="cambiarCliente">
                Volver al listado
            </x-filament::button>
        </div>

        @forelse ($this->resumenes as $r)
            @php $caso = $r['caso']; @endphp
            <div class="netley-rp" wire:key="rp-{{ $caso->id }}">
                <h3 class="netley-rp-titulo">RESUMEN DE PAGO <span>Proceso N° {{ $caso->id }}{{ $caso->estado ? ' · '.$caso->estado->getLabel() : '' }}</span></h3>
                <dl class="netley-rp-datos">
                    <dt>ID cliente</dt><dd>{{ $caso->cliente?->numero ?? $caso->cliente_id }}</dd>
                    <dt>Cliente</dt><dd>{{ $caso->cliente?->nombre_completo }}</dd>
                    <dt>Materia legal</dt><dd>{{ $caso->materia_legal }}</dd>
                    <dt>Tipo de proceso</dt><dd>{{ $caso->delito?->delito ?? $caso->delito_texto ?? '—' }}</dd>
                    <dt>Inicio del proceso</dt><dd>{{ $caso->fecha_inicio?->format('d-m-Y') ?? '—' }}</dd>
                </dl>

                <h4 class="netley-rp-sub">Resumen:</h4>
                <dl class="netley-rp-montos">
                    <dt>Iguala profesional</dt><dd>{{ $bs($r['iguala_profesional']) }}</dd>
                    @if ($r['patrocinio'] > 0)
                        <dt>Patrocinio HiH{{ \App\Filament\Admin\Support\ResumenPago::porcentaje($r['porcentaje_patrocinio']) }}</dt><dd>{{ $bs($r['patrocinio']) }}</dd>
                    @endif
                    <dt>Iguala Netley</dt><dd><strong>{{ $bs($r['iguala_netley']) }}</strong></dd>
                    <dt>Total pagado</dt><dd>{{ $bs($r['pagado']) }}</dd>
                    <dt>Saldo</dt><dd><strong>{{ $bs($r['saldo']) }}</strong></dd>
                </dl>

                <h4 class="netley-rp-sub">Plan de pagos</h4>
                <div class="netley-lseg-tabla">
                    <table>
                        <thead>
                            <tr><th>N° recibo</th><th>Cuota #</th><th>Fecha</th><th>Monto Bs.</th><th>Saldo restante Bs.</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($r['filas'] as $f)
                                <tr>
                                    <td>{{ $f['recibo'] ?? '—' }}</td>
                                    <td>{{ $f['cuota'] }}</td>
                                    <td>{{ $f['fecha'] ?? '—' }}</td>
                                    <td>{{ number_format($f['monto'], 0, ',', '.') }}</td>
                                    <td>{{ number_format($f['saldo'], 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="netley-lseg-vacio">Sin pagos registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <x-filament::section>Este cliente no tiene procesos.</x-filament::section>
        @endforelse
    @else
        @include('filament.admin.pagos.lista-clientes', ['boton' => 'Ver resumen', 'icono' => 'heroicon-m-document-text'])
    @endif
</x-filament-panels::page>
