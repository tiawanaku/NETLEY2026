<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Concerns\ListaClientesEjecutivos;
use App\Filament\Admin\Concerns\MigasDeNavegacion;
use App\Filament\Admin\Resources\Pagos\PagoResource;
use App\Filament\Admin\Support\ResumenPago;
use App\Models\Caso;
use Barryvdh\DomPDF\Facade\Pdf;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * Pagos › Resumen de pagos: el listado de clientes ejecutivos; al elegir uno se
 * ve su "Resumen de pago" por cada proceso (iguala, patrocinio HiH, iguala
 * Netley, anticipo, saldo y plan de pagos cobrado), con Imprimir. Los
 * resúmenes por gestión, mes y abogado siguen en su propia página
 * (botón de arriba, PagoResource).
 */
class VerPagos extends Page
{
    use ListaClientesEjecutivos;
    use MigasDeNavegacion;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Resumen de pagos';

    protected static \UnitEnum|string|null $navigationGroup = 'Pagos';

    protected static ?int $navigationSort = 41;

    protected static ?string $slug = 'pagos/ver-pagos';

    protected string $view = 'filament.admin.pages.ver-pagos';

    public static function canAccess(): bool
    {
        return auth()->user()?->puede('pagos') ?? false;
    }

    public function getTitle(): string
    {
        return $this->cliente ? 'Resumen de pago' : 'Resumen de pagos';
    }

    protected function migas(): array
    {
        // Con un cliente elegido, "Resumen de pagos" enlaza a la lista (la X vuelve ahí).
        return $this->clienteId
            ? [['Pagos'], ['Resumen de pagos', static::getUrl()], ['Cliente ID '.($this->cliente?->numero ?? $this->clienteId)]]
            : [['Pagos'], ['Resumen de pagos']];
    }

    /** @return Collection<int, array> Un resumen por proceso del cliente, el más nuevo primero. */
    public function getResumenesProperty(): Collection
    {
        if (! $this->cliente) {
            return collect();
        }

        // Abogado: solo sus casos del cliente (ver AlcancePersonal).
        return \App\Support\AlcancePersonal::casosDelAbogado($this->cliente->casos()->getQuery())
            ->with(['delito', 'cliente'])->orderByDesc('id')->get()
            ->map(fn (Caso $caso) => ResumenPago::de($caso));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('imprimirResumen')
                ->label('Imprimir')
                ->icon('heroicon-o-printer')
                ->visible(fn (): bool => $this->cliente !== null)
                ->action(fn () => response()->streamDownload(
                    fn () => print (Pdf::loadView('pdf.resumen-pago', ['resumenes' => $this->resumenes, 'cliente' => $this->cliente])->output()),
                    'resumen-de-pago-'.$this->cliente->id.'.pdf'
                )),
            Action::make('porGestion')
                ->label('Resumen por gestión, mes y abogado')
                ->icon('heroicon-o-chart-bar')
                ->color('gray')
                ->visible(fn (): bool => $this->cliente === null && PagoResource::canAccess())
                ->url(fn (): string => PagoResource::getUrl('index')),
        ];
    }
}
