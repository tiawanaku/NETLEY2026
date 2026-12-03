<?php

namespace App\Filament\Admin\Concerns;

use App\Filament\Admin\Pages\NuevoPago;
use App\Models\Cliente;
use App\Support\AlcancePersonal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Listado de clientes ejecutivos (clientes con al menos un caso) con el
 * mismo cuadro de búsqueda de Registrar pagos (nombre, apellido, CI o
 * teléfono). Lo usan Pagos › Registrar pagos y Pagos › Resumen de pagos: al
 * elegir un cliente, cada página muestra lo suyo (plan de pagos para
 * cobrar, o el resumen de pago). Vista: filament.admin.pagos.lista-clientes.
 */
trait ListaClientesEjecutivos
{
    use WithPagination;
    use BusquedaPorCampo;

    /** Lo escrito en el cuadro de búsqueda. */
    public string $busqueda = '';

    /** Cliente elegido; va en la URL (?cliente=ID) para poder volver o compartir. */
    #[Url(as: 'cliente')]
    public ?int $clienteId = null;

    public function updatedBusqueda(): void
    {
        $this->resetPage();
    }

    public function getClientesProperty(): LengthAwarePaginator
    {
        // Búsqueda con el selector "buscar por" (Todos, ID cliente, Nombre,
        // CI, Teléfono, NUREJ, CUD): ver Support\BusquedaClientes.
        $query = \App\Support\BusquedaClientes::clientes(Cliente::query()->whereHas('casos'), $this->busqueda, $this->campoBusqueda);

        return AlcancePersonal::clientesDelAbogado($query)
            ->withCount('casos')
            ->withSum('casos as saldo_total', 'saldo')
            ->orderByDesc('id')
            ->paginate(50);
    }

    public function getClienteProperty(): ?Cliente
    {
        // ?cliente=ID de otro abogado en la URL: como si no hubiera cliente elegido.
        return $this->clienteId ? AlcancePersonal::clientesDelAbogado(Cliente::query())->find($this->clienteId) : null;
    }

    public function elegirCliente(int $id): void
    {
        $this->clienteId = $id;
        $this->busqueda = '';
    }

    public function cambiarCliente(): void
    {
        $this->clienteId = null;
        $this->busqueda = '';
    }
}
