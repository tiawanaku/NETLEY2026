<?php

namespace App\Filament\Admin\Concerns;

use App\Filament\Admin\Pages\NuevoPago;
use App\Models\Cliente;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Listado de clientes ejecutivos (clientes con al menos un caso) con el
 * mismo cuadro de búsqueda de Registrar pagos (nombre, apellido, CI o
 * teléfono). Lo usan Pagos › Registrar pagos y Pagos › Ver pagos: al
 * elegir un cliente, cada página muestra lo suyo (plan de pagos para
 * cobrar, o el resumen de pago). Vista: filament.admin.pagos.lista-clientes.
 */
trait ListaClientesEjecutivos
{
    use WithPagination;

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
        $query = filled(trim($this->busqueda))
            ? NuevoPago::consultaBusqueda($this->busqueda)
            : Cliente::query()->whereHas('casos');

        return $query
            ->withCount('casos')
            ->withSum('casos as saldo_total', 'saldo')
            ->orderByDesc('id')
            ->paginate(50);
    }

    public function getClienteProperty(): ?Cliente
    {
        return $this->clienteId ? Cliente::find($this->clienteId) : null;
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
