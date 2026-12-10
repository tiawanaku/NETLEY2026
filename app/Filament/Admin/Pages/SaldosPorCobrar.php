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
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pagos › Saldos por cobrar: los casos cerrados con pérdida (perdido,
 * transacción / acuerdo, desistimiento o abandono, ver
 * CierreCasoSchema::CON_PERDIDA) con el monto que quedó sin cobrar según su
 * informe de cierre: total, parte de Hand i Hand (patrocinio) y parte de
 * Netley (saldo pendiente), cada una con su responsable. Solo consulta.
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

    public function table(Table $table): Table
    {
        $parte = fn (mixed $monto, ?string $responsable): ?string => (float) $monto > 0
            ? self::bs($monto).($responsable ? ' · '.$responsable : '')
            : null;

        return $table
            ->query(fn () => InformeCierreCaso::query()
                ->whereIn('resultado', CierreCasoSchema::CON_PERDIDA)
                ->where('perdida', '>', 0)
                ->whereHas('caso')
                // Abogado / procuradora: solo los casos que le tocan (ver AlcancePersonal).
                ->when(\App\Support\AlcancePersonal::idsRelevantes(auth()->user()), fn (Builder $q, array $ids) => $q
                    ->whereHas('caso.personal', fn (Builder $p) => $p->whereIn('personal.id', $ids)))
                ->with(['caso.cliente', 'caso.delito']))
            // Búsqueda con el selector "buscar por" (cliente del caso o NUREJ / CUD).
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search) => $query->whereHas('caso', fn ($c) => \App\Support\BusquedaClientes::casos($c, $search, $this->campoBusqueda)))
            ->defaultSort('fecha_cierre', 'desc')
            ->recordUrl(fn (InformeCierreCaso $r) => CasoResource::getUrl('edit', ['record' => $r->caso_id]))
            ->columns([
                TextColumn::make('caso.cliente.nro_cliente')->label('ID cliente')->placeholder('—'),
                TextColumn::make('caso.cliente.nombre_completo')->label('Nombre')->placeholder('—'),
                TextColumn::make('caso_id')->label('Caso')->formatStateUsing(fn ($state) => 'N° '.$state),
                TextColumn::make('caso.materia_legal')->label('Materia')->placeholder('—'),
                TextColumn::make('resultado_texto')->label('Resultado')->badge()->color('gray'),
                TextColumn::make('fecha_cierre')->label('Cerrado el')->date('d/m/Y')->sortable()->placeholder('—'),
                TextColumn::make('hih')->label('Hand i Hand')->wrap()->placeholder('—')
                    ->state(fn (InformeCierreCaso $r) => $parte($r->perdida_hih, $r->responsable_hih)),
                TextColumn::make('netley')->label('Netley')->wrap()->placeholder('—')
                    ->state(fn (InformeCierreCaso $r) => $parte($r->perdida_netley, $r->responsable_netley)),
                TextColumn::make('perdida')->label('Por cobrar')
                    ->formatStateUsing(fn ($state) => self::bs($state))
                    ->color('danger')->weight('bold')->sortable()
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state) => self::bs($state))),
            ])
            ->recordActions([
                Action::make('ver')
                    ->label('Ver')
                    ->icon('heroicon-o-eye')
                    ->url(fn (InformeCierreCaso $r) => CasoResource::getUrl('edit', ['record' => $r->caso_id])),
            ])
            ->emptyStateHeading('No hay casos cerrados con pérdida')
            ->emptyStateDescription('Aquí aparecen los casos cerrados como perdidos, por acuerdo, desistimiento o abandono que quedaron con saldo sin cobrar.');
    }
}
