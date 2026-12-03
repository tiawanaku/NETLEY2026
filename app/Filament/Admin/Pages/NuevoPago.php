<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Concerns\ListaClientesEjecutivos;
use App\Filament\Admin\Concerns\MigasDeNavegacion;
use App\Models\Caso;
use App\Models\Cliente;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Pagos › Registrar pagos: el listado de clientes ejecutivos (con buscador
 * por nombre, apellido, CI o teléfono); al elegir uno aparece, por cada
 * uno de sus casos, el plan de pagos con su historial y el botón "Pagar"
 * en la cuota que toca — la misma tabla de la pestaña Pagos del caso
 * (PlanesPagoRelationManager), así se cobra igual desde los dos lados.
 * Con ?cliente=ID abre ya con ese cliente elegido.
 */
class NuevoPago extends Page
{
    use ListaClientesEjecutivos;
    use MigasDeNavegacion;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlusCircle;

    protected static ?string $navigationLabel = 'Registrar pagos';

    protected static \UnitEnum|string|null $navigationGroup = 'Pagos';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'pagos/nuevo-pago';

    protected string $view = 'filament.admin.pages.nuevo-pago';

    public static function canAccess(): bool
    {
        return auth()->user()?->puede('pagos') ?? false;
    }

    public function getTitle(): string
    {
        return 'Registrar pagos';
    }

    protected function migas(): array
    {
        // Con un cliente elegido, "Registrar pagos" enlaza a la lista (la X vuelve ahí).
        return $this->clienteId
            ? [['Pagos'], ['Registrar pagos', static::getUrl()], ['Cliente ID '.($this->cliente?->numero ?? $this->clienteId)]]
            : [['Pagos'], ['Registrar pagos']];
    }

    /**
     * Un solo cuadro para todo: cada palabra escrita tiene que aparecer en
     * el nombre, algún apellido, el CI, el teléfono o el WhatsApp (en
     * cualquier orden: "torrez mery", "mery 3325599"…). Un número con
     * +591, espacios o guiones se busca solo por sus dígitos, sin el 591.
     * Solo clientes ejecutivos (con al menos un caso).
     */
    public static function consultaBusqueda(string $search): Builder
    {
        $search = trim($search);

        // Solo número (teléfono / CI escrito con formato): una sola "palabra".
        if (preg_match('/^[\d\s+\-().]+$/', $search)) {
            $digitos = preg_replace('/\D/', '', $search);
            $palabras = [strlen($digitos) > 8 ? preg_replace('/^591/', '', $digitos) : $digitos];
        } else {
            $palabras = preg_split('/\s+/', $search);
        }

        $query = Cliente::query()->whereHas('casos');

        foreach (array_filter($palabras, fn ($p) => $p !== '') as $palabra) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $palabra).'%';
            $query->where(fn ($q) => $q
                ->where('nombres', 'like', $like)
                ->orWhere('ap_paterno', 'like', $like)
                ->orWhere('ap_materno', 'like', $like)
                ->orWhere('ci', 'like', $like)
                ->orWhere('telefono', 'like', $like)
                ->orWhere('whatsapp', 'like', $like)
                ->orWhere('nro_cliente', ctype_digit($palabra) ? (int) $palabra : -1));
        }

        // Un número: el cliente con ese ID cliente exacto va primero (antes de
        // los que solo lo tienen dentro del teléfono o del CI).
        if (count($palabras) === 1 && ctype_digit((string) ($palabras[0] ?? ''))) {
            $query->orderByRaw('nro_cliente = ? desc', [(int) $palabras[0]]);
        }

        return $query;
    }

    /** @return Collection<int, Cliente> */
    public static function buscar(string $search): Collection
    {
        return trim($search) === '' ? collect() : self::consultaBusqueda($search)->orderBy('nombres')->orderBy('ap_paterno')->limit(50)->get();
    }

    /**
     * Casos del cliente: primero los que tienen saldo por cobrar, luego el
     * resto (cerrados o ya pagados), del más nuevo al más viejo.
     *
     * @return Collection<int, Caso>
     */
    public function getCasosProperty(): Collection
    {
        if (! $this->cliente) {
            return collect();
        }

        return \App\Support\AlcancePersonal::casosDelAbogado($this->cliente->casos()->getQuery())
            ->orderByRaw('saldo > 0 desc')
            ->orderByDesc('id')
            ->get();
    }
}
