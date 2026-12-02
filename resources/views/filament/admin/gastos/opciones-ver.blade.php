{{-- Ver gastos: opciones General / Por cliente (ver Pages/VerGastosCliente). --}}
<div class="netley-gastos-opciones">
    <x-filament::tabs>
        <x-filament::tabs.item tag="a" :href="$this->urlVista('general')" :active="$this->vista === 'general'" icon="heroicon-m-list-bullet">
            General
        </x-filament::tabs.item>
        <x-filament::tabs.item tag="a" :href="$this->urlVista('cliente')" :active="$this->vista === 'cliente'" icon="heroicon-m-users">
            Por cliente
        </x-filament::tabs.item>
    </x-filament::tabs>
    @if ($this->vista !== 'general')
        <p class="netley-gastos-opciones-nota">Clientes con gastos judiciales y su saldo.</p>
    @endif
</div>
