<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Concerns\MigasDeNavegacion;
use App\Filament\Admin\Resources\Casos\CasoResource;
use App\Filament\Admin\Resources\Casos\Schemas\CierreCasoSchema;
use App\Models\InformeCierreCaso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pagos › Saldos por cobrar: los casos cerrados con pérdida (perdido,
 * transacción / acuerdo, desistimiento o abandono, ver
 * CierreCasoSchema::CON_PERDIDA) con lo que quedó sin cobrar según su
 * informe de cierre. Columnas (a pedido): fecha de cierre, saldo de Netley,
 * abogado responsable y "Ver", que lleva a la pestaña Pagos del caso.
 */
class SaldosPorCobrar extends Page implements HasTable
{
    use InteractsWithTable;
    use \App\Filament\Admin\Concerns\BusquedaPorCampo;
    use MigasDeNavegacion;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationCircle;

    protected static ?string $navigationLabel = 'Saldos por cobrar';

    protected static \UnitEnum|string|null $navigationGroup = 'Pagos';

    protected static ?int $navigationSort = 43; // Pagos: Registrar (40), Resumen (41), Anulados (42), Saldos por cobrar.

    protected static ?string $slug = 'pagos/saldos-por-cobrar';

    public static function canAccess(): bool
    {
        return auth()->user()?->puede('pagos') ?? false;
    }

    public function getTitle(): string
    {
        return 'Saldos por cobrar';
    }

    protected function migas(): array
    {
        return [['Pagos'], ['Saldos por cobrar']];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public static function bs(mixed $monto): string
    {
        return 'Bs. '.number_format((float) $monto, 0, ',', '.');
    }

    /** Parte de Netley que quedó sin cobrar (si no se guardó aparte: total menos la de Hand i Hand). */
    public static function saldoNetley(InformeCierreCaso $r): float
    {
        return $r->perdida_netley !== null
            ? (float) $r->perdida_netley
            : max((float) $r->perdida - (float) $r->perdida_hih, 0);
    }

    /** Pestaña "Pagos" de la ficha del caso. */
    public static function urlPagos(InformeCierreCaso $r): string
    {
        return CasoResource::getUrl('edit', ['record' => $r->caso_id, 'relation' => 0]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => InformeCierreCaso::query()
                ->whereIn('resultado', CierreCasoSchema::CON_PERDIDA)
                ->where('perdida', '>', 0)
                ->whereHas('caso')
                // Abogado / procuradora: solo los casos que le tocan (ver AlcancePersonal).
                ->when(\App\Support\AlcancePersonal::idsRelevantes(auth()->user()), fn (Builder $q, array $ids) => $q
                    ->whereHas('caso.personal', fn (Builder $p) => $p->whereIn('personal.id', $ids)))
                ->with(['caso.personal']))
            // Búsqueda con el selector "buscar por" (cliente del caso o NUREJ / CUD).
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search) => $query->whereHas('caso', fn ($c) => \App\Support\BusquedaClientes::casos($c, $search, $this->campoBusqueda)))
            ->defaultSort('fecha_cierre', 'desc')
            ->recordUrl(fn (InformeCierreCaso $r) => self::urlPagos($r))
            // Solo: Cerrado el, Saldo Netley, Abogado responsable y "Ver" (a Pagos).
            ->columns([
                TextColumn::make('fecha_cierre')->label('Cerrado el')->date('d/m/Y')->sortable()->placeholder('—'),
                TextColumn::make('perdida_netley')->label('Saldo Netley')
                    ->state(fn (InformeCierreCaso $r) => self::saldoNetley($r))
                    ->formatStateUsing(fn ($state) => self::bs($state))
                    ->color('danger')->weight('bold')->sortable()
                    ->summarize(\Filament\Tables\Columns\Summarizers\Summarizer::make()->label('Total')
                        ->using(fn (\Illuminate\Database\Query\Builder $query) => self::bs(
                            $query->get(['perdida', 'perdida_hih', 'perdida_netley'])->sum(fn ($r) => $r->perdida_netley !== null
                                ? (float) $r->perdida_netley
                                : max((float) $r->perdida - (float) $r->perdida_hih, 0))
                        ))),
                TextColumn::make('abogado_responsable')->label('Abogado responsable')->wrap()->placeholder('—')
                    ->state(fn (InformeCierreCaso $r) => $r->abogado_responsable
                        ?: ($r->responsable_netley ?: $r->caso?->personal->pluck('nombre_completo')->join(', '))),
            ])
            ->recordActions([
                Action::make('ver')
                    ->label('Ver')
                    ->icon('heroicon-o-eye')
                    ->tooltip('Ir a los pagos del caso')
                    ->url(fn (InformeCierreCaso $r) => self::urlPagos($r)),
            ])
            ->emptyStateHeading('No hay casos cerrados con pérdida')
            ->emptyStateDescription('Aquí aparecen los casos cerrados como perdidos, por acuerdo, desistimiento o abandono que quedaron con saldo sin cobrar.');
    }
}
