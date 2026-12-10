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
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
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
 * Estadísticas › Lista gastos (antes Gastos judiciales › Lista total): todos los movimientos (caja chica +, gastos −)
 * agrupados por cliente, cada grupo con su saldo; filtros por cliente,
 * proceso, responsable y fechas. Arriba, el total de caja chica, gastos y
 * saldo de lo filtrado.
 */
class VerGastos extends Page implements HasTable
{
    use \App\Filament\Admin\Concerns\BusquedaPorCampo;

    /** Campos del selector "buscar en" de la barra de búsqueda (ver Support\BusquedaGenerica). */
    public function camposBusqueda(): array
    {
        return [
            'detalle' => ['Detalle', ['detalle']],
            'id_cliente' => ['ID cliente', ['=cliente.nro_cliente']],
            'cliente' => ['Cliente', ['cliente.nombres', 'cliente.ap_paterno', 'cliente.ap_materno']],
            'caso' => ['N° proceso', ['=caso_id']],
        ];
    }

    use InteractsWithTable;
    use MigasDeNavegacion;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Lista gastos';

    protected static \UnitEnum|string|null $navigationGroup = 'Estadísticas';

    protected static ?int $navigationSort = 71;

    protected static ?string $slug = 'gastos-judiciales/ver';

    public static function canAccess(): bool
    {
        // No es del menú de abogados y muestra los gastos de todos: un abogado no entra.
        return (auth()->user()?->puede('gastos_judiciales') ?? false) && \App\Support\AlcancePersonal::abogado() === null;
    }

    public function getTitle(): string
    {
        return 'Lista de gastos judiciales';
    }

    protected function migas(): array
    {
        return [['Estadísticas'], ['Lista gastos']];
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

    /**
     * Desde–hasta (Y-m-d) del filtro Período; null = sin límite.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function rangoPeriodo(array $data): array
    {
        $fecha = filled($data['fecha'] ?? null) ? \Carbon\Carbon::parse($data['fecha']) : now();

        return match ($data['periodo'] ?? 'todo') {
            'dia' => [$fecha->toDateString(), $fecha->toDateString()],
            'semana' => [$fecha->copy()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString(), $fecha->copy()->endOfWeek(\Carbon\Carbon::SUNDAY)->toDateString()],
            'mes' => [$fecha->copy()->startOfMonth()->toDateString(), $fecha->copy()->endOfMonth()->toDateString()],
            'rango' => [
                filled($data['desde'] ?? null) ? \Carbon\Carbon::parse($data['desde'])->toDateString() : null,
                filled($data['hasta'] ?? null) ? \Carbon\Carbon::parse($data['hasta'])->toDateString() : null,
            ],
            default => [null, null],
        };
    }

    public static function saldoCliente(int $clienteId): float
    {
        return GastoJudicial::saldo(GastoJudicial::query()->where('cliente_id', $clienteId));
    }

    public function table(Table $table): Table
    {
        $bs = fn (float $m) => ($m < 0 ? '- ' : '').'Bs. '.number_format(abs($m), 0, ',', '.');

        return $table
            // Búsqueda con el selector "buscar en" (campos de la página: camposBusqueda()).
            ->searchable()
            ->searchUsing(fn (\Illuminate\Database\Eloquent\Builder $query, string $search, $livewire) => method_exists($livewire, 'aplicarBusqueda') ? $livewire->aplicarBusqueda($query, $search) : $query)
            ->query(GastoJudicial::query()->with(['cliente', 'caso', 'personal']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc("fecha")->orderByDesc("id"))
            ->defaultGroup(
                Group::make('cliente_id')
                    ->label('Cliente')
                    ->getTitleFromRecordUsing(fn (GastoJudicial $r) => 'ID '.($r->cliente?->numero ?? $r->cliente_id).' · '.($r->cliente?->nombre_completo ?? 'Sin cliente')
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
                TextColumn::make('cliente.nro_cliente')->label('ID cliente')->placeholder('—'),
                TextColumn::make('caso_id')->label('Proceso')->formatStateUsing(fn ($state) => $state ? 'N° '.$state : '—')->placeholder('—'),
                TextColumn::make('personal.nombre_completo')->label('Responsable')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('cliente_id')
                    ->label('Cliente')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => NuevoPago::buscar($search)->mapWithKeys(fn (Cliente $c) => [$c->id => 'ID '.$c->numero.' · '.$c->nombre_completo])->all())
                    ->getOptionLabelUsing(fn ($value) => ($c = Cliente::withTrashed()->find($value)) ? 'ID '.$c->numero.' · '.$c->nombre_completo : null),
                SelectFilter::make('personal_id')
                    ->label('Responsable')
                    ->options(fn () => Personal::query()->whereIn('id', GastoJudicial::query()->select('personal_id'))->get()->mapWithKeys(fn (Personal $p) => [$p->id => $p->nombre_completo])),
                SelectFilter::make('tipo')->label('Tipo')->options(GastoJudicial::TIPOS),
                // Período: día, semana (lunes a domingo) o mes de una fecha, o
                // un rango desde–hasta. Los totales de arriba siguen lo filtrado.
                Filter::make('periodo')
                    ->schema([
                        Select::make('periodo')
                            ->label('Período')
                            ->options(['todo' => 'Todo', 'dia' => 'Día', 'semana' => 'Semana', 'mes' => 'Mes', 'rango' => 'Rango de fechas'])
                            ->default('todo')
                            ->selectablePlaceholder(false)
                            ->live(),
                        DatePicker::make('fecha')
                            ->label(fn (Get $get) => match ($get('periodo')) {
                                'semana' => 'Una fecha de la semana',
                                'mes' => 'Una fecha del mes',
                                default => 'Fecha',
                            })
                            ->default(now()->toDateString())
                            ->visible(fn (Get $get) => in_array($get('periodo'), ['dia', 'semana', 'mes'], true)),
                        DatePicker::make('desde')->label('Desde')->visible(fn (Get $get) => $get('periodo') === 'rango'),
                        DatePicker::make('hasta')->label('Hasta')->visible(fn (Get $get) => $get('periodo') === 'rango'),
                    ])
                    ->columns(['default' => 1, 'md' => 3])
                    ->columnSpanFull()
                    // El parámetro tiene que llamarse $query (Filament lo inyecta por nombre).
                    ->query(function (Builder $query, array $data): Builder {
                        [$desde, $hasta] = self::rangoPeriodo($data);

                        return $query
                            ->when($desde, fn ($q2) => $q2->whereDate('fecha', '>=', $desde))
                            ->when($hasta, fn ($q2) => $q2->whereDate('fecha', '<=', $hasta));
                    })
                    ->indicateUsing(function (array $data): ?string {
                        [$desde, $hasta] = self::rangoPeriodo($data);

                        return match (true) {
                            $desde === null && $hasta === null => null,
                            $desde === $hasta => 'Día '.\Carbon\Carbon::parse($desde)->format('d-m-Y'),
                            default => ($desde ? \Carbon\Carbon::parse($desde)->format('d-m-Y') : '…').' al '.($hasta ? \Carbon\Carbon::parse($hasta)->format('d-m-Y') : '…'),
                        };
                    }),
            ])
            ->filtersLayout(\Filament\Tables\Enums\FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->deferFilters(false)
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
