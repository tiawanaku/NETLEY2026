<?php

namespace App\Filament\Admin\Concerns;

use App\Support\BusquedaClientes;
use App\Support\BusquedaGenerica;

/**
 * Selector "buscar en" al borde derecho de la barra de búsqueda. Por
 * defecto, los campos de clientes ejecutivos (Todos, ID cliente, Nombre, CI,
 * Teléfono, NUREJ, CUD; ver Support\BusquedaClientes). Una pantalla con
 * otros datos define camposBusqueda() (ver Support\BusquedaGenerica).
 * En las tablas de Filament se dibuja con el render hook de la barra de
 * búsqueda (AdminPanelProvider); en las barras propias, con
 * filament.admin.busqueda.selector-campo.
 */
trait BusquedaPorCampo
{
    public string $campoBusqueda = 'todos';

    /** Si antes del cambio de campo se buscaba por fecha (ver updatedCampoBusqueda). */
    protected bool $eraFechaBusqueda = false;

    /**
     * Campos propios de la pantalla; vacío = los de clientes ejecutivos.
     *
     * @return array<string, array{0: string, 1: array<int, string>}>
     */
    public function camposBusqueda(): array
    {
        return [];
    }

    /** @return array<string, string> valor => texto del selector */
    public function opcionesBusqueda(): array
    {
        return $this->camposBusqueda() !== []
            ? BusquedaGenerica::opciones($this->camposBusqueda())
            : ['todos' => 'Buscar en: todos'] + array_slice(BusquedaClientes::CAMPOS, 1, null, true);
    }

    /** Aplica la búsqueda de esta pantalla (para ->searchUsing() de la tabla). */
    public function aplicarBusqueda(\Illuminate\Database\Eloquent\Builder $query, string $texto): \Illuminate\Database\Eloquent\Builder
    {
        return BusquedaGenerica::aplicar($query, $texto, $this->campoBusqueda === 'todos' ? null : $this->campoBusqueda, $this->camposBusqueda());
    }

    /** Si el campo elegido es una fecha: la barra muestra Día / Mes / Año. */
    public function campoBusquedaEsFecha(): bool
    {
        return BusquedaGenerica::esCampoFecha($this->camposBusqueda(), $this->campoBusqueda);
    }

    /** Si el selector se muestra en esta pantalla (ej. Ver gastos: solo "Por cliente"). */
    public function mostrarSelectorBusqueda(): bool
    {
        return true;
    }

    public function updatingCampoBusqueda(): void
    {
        $this->eraFechaBusqueda = $this->campoBusquedaEsFecha();
    }

    public function updatedCampoBusqueda(): void
    {
        if (! array_key_exists($this->campoBusqueda, $this->opcionesBusqueda())) {
            $this->campoBusqueda = 'todos';
        }

        // Al entrar o salir de "Fecha" se limpia lo buscado: el texto de una
        // fecha ("04/__/____") no sirve para otro campo, ni al revés.
        if ($this->eraFechaBusqueda !== $this->campoBusquedaEsFecha() && property_exists($this, 'tableSearch')) {
            $this->tableSearch = '';
        }

        // Vuelve a la primera página de resultados.
        if (method_exists($this, 'getTablePaginationPageName')) {
            $this->resetPage($this->getTablePaginationPageName());
        } elseif (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }
}
