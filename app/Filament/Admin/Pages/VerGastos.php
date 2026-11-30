<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Concerns\MigasDeNavegacion;
use App\Models\Cliente;
use App\Models\GastoJudicial;
use App\Models\Personal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Gastos judiciales › Ver gastos: los movimientos (caja chica +, gastos −)
 * agrupados por cliente, cada grupo con su saldo; filtros por cliente,
 * proceso, responsable y fechas. Arriba, el total de caja chica, gastos y
 * saldo de lo filtrado.
 */
class VerGastos extends Page implements HasTable
{
    use InteractsWithTable;
    use MigasDeNavegacion;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Ver gastos';

    protected static \UnitEnum|string|null $navigationGroup = 'Gastos judiciales';

    protected static ?int $navigationSort = 44;

    protected static ?string $slug = 'gastos-judiciales/ver';

    public static function canAccess(): bool
    {
        return auth()->user()?->puede('gastos_judiciales') ?? false;
    }

    public function getTitle(): string
    {
        return 'Gastos judiciales';
    }

    protected function migas(): array
    {
        return [['Gastos judiciales'], ['Ver gastos']];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('registrar')
                ->label('Registrar gastos')
                ->icon('heroicon-o-plus')
                ->url(fn () => RegistrarGastos::getUrl()),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.admin.gastos.totales'),
            EmbeddedTable::make(),
        ]);
    }

    /** Totales de lo filtrado: caja chica, gastos y saldo. */
    public function getTotalesProperty(): array
    {
        $query = $this->getFilteredTableQuery();

        $caja = (float) (clone $query)->where('tipo', 'caja_chica')->sum('monto');
        $gastos = (float) (clone $query)->where('tipo', 'gasto')->sum('monto');

        return ['caja' => $caja, 'gastos' => $gastos, 'saldo' => $caja - $gastos];
    }

    public static function saldoCliente(int $clienteId): float
    {
        return GastoJudicial::saldo(GastoJudicial::query()->where('cliente_id', $clienteId));
    }

    public function table(Table $table): Table
    {
        $bs = fn (float $m) => ($m < 0 ? '- ' : '').'Bs. '.number_format(abs($m), 0, ',', '.');

        return $table
            ->query(GastoJudicial::query()->with(['cliente', 'caso', 'personal']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc("fecha")->orderByDesc("id"))
            ->defaultGroup(
                Group::make('cliente_id')
                    ->label('Cliente')
                    ->getTitleFromRecordUsing(fn (GastoJudicial $r) => 'ID '.$r->cliente_id.' · '.($r->cliente?->nombre_completo ?? 'Sin cliente')
                        .' — saldo '.$bs(self::saldoCliente($r->cliente_id)))
                    ->collapsible()
            )
            ->groupingSettingsHidden()
            ->columns([
                TextColumn::make('fecha')->label('Fecha')->date('d-m-Y')->sortable(),
                TextColumn::make('monto')
                    ->label('Monto Bs.')
                    ->state(fn (GastoJudicial $r) => $r->importe)
                    ->formatStateUsing(fn ($state) => $bs((float) $state))
                    ->color(fn (GastoJudicial $r) => $r->tipo === 'gasto' ? 'danger' : 'success')
                    ->weight('semibold'),
                TextColumn::make('detalle')->label('Detalle')->wrap()->searchable(),
                IconColumn::make('con_recibo')->label('Recibo / factura')->boolean()->alignCenter(),
                TextColumn::make('cliente_id')->label('ID cliente')->sortable(),
                TextColumn::make('caso_id')->label('Proceso')->formatStateUsing(fn ($state) => $state ? 'N° '.$state : '—')->placeholder('—'),
                TextColumn::make('personal.nombre_completo')->label('Responsable')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('cliente_id')
                    ->label('Cliente')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => NuevoPago::buscar($search)->mapWithKeys(fn (Cliente $c) => [$c->id => 'ID '.$c->id.' · '.$c->nombre_completo])->all())
                    ->getOptionLabelUsing(fn ($value) => ($c = Cliente::withTrashed()->find($value)) ? 'ID '.$c->id.' · '.$c->nombre_completo : null),
                SelectFilter::make('personal_id')
                    ->label('Responsable')
                    ->options(fn () => Personal::query()->whereIn('id', GastoJudicial::query()->select('personal_id'))->get()->mapWithKeys(fn (Personal $p) => [$p->id => $p->nombre_completo])),
                SelectFilter::make('tipo')->label('Tipo')->options(GastoJudicial::TIPOS),
                Filter::make('fechas')
                    ->schema([
                        DatePicker::make('desde')->label('Desde'),
                        DatePicker::make('hasta')->label('Hasta'),
                    ])
                    ->query(fn (Builder $q, array $data) => $q
                        ->when($data['desde'] ?? null, fn ($q2, $d) => $q2->whereDate('fecha', '>=', $d))
                        ->when($data['hasta'] ?? null, fn ($q2, $d) => $q2->whereDate('fecha', '<=', $d))),
            ])
            ->recordActions([
                Action::make('editar')
                    ->label('Editar')
                    ->icon('heroicon-o-pencil-square')
                    ->color('warning')
                    ->button()
                    ->size('sm')
                    ->visible(fn () => auth()->user()?->puede('editar'))
                    ->fillForm(fn (GastoJudicial $r) => ['fecha' => $r->fecha?->toDateString(), 'monto' => (float) $r->monto, 'detalle' => $r->detalle, 'con_recibo' => $r->con_recibo])
                    ->schema([
                        DatePicker::make('fecha')->required(),
                        TextInput::make('monto')->label(fn (GastoJudicial $r) => $r->tipo === 'gasto' ? 'Monto del gasto (−)' : 'Monto del ingreso (+)')->numeric()->minValue(0.01)->prefix('Bs.')->required(),
                        TextInput::make('detalle')->required()->maxLength(500),
                        Toggle::make('con_recibo')->label('Recibo / factura'),
                    ])
                    ->modalSubmitActionLabel('Guardar')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(fn (GastoJudicial $r, array $data) => $r->update($data)),
                DeleteAction::make()
                    ->button()
                    ->size('sm')
                    ->visible(fn () => auth()->user()?->puede('eliminar')),
            ])
            ->emptyStateHeading('Sin gastos registrados')
            ->emptyStateDescription('Usa "Registrar gastos" para anotar la caja chica y los gastos de cada cliente.');
    }
}
