<?php

namespace App\Filament\Admin\Pages;

use App\Enums\EstadoCaso;
use App\Filament\Admin\Concerns\MigasDeNavegacion;
use App\Filament\Admin\Support\TelefonoColumna;
use App\Models\Caso;
use App\Models\Cliente;
use App\Models\GastoJudicial;
use App\Models\Personal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * Gastos judiciales › Registrar gastos: tabla de clientes ejecutivos (como
 * en Clientes ejecutivos) con un caso activo que no sea de costas y costos.
 * El botón "Gastos judiciales" abre los gastos de ese cliente (caja chica
 * +, gastos −, saldo) y ahí "Registrar ingreso o gasto" los asigna a uno
 * de sus procesos. Los gastos van aparte de la parte financiera del caso
 * (iguala, pagos y saldo no cambian).
 */
class RegistrarGastos extends Page implements HasTable
{
    use InteractsWithTable;
    use MigasDeNavegacion;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $navigationLabel = 'Registrar gastos';

    protected static \UnitEnum|string|null $navigationGroup = 'Gastos judiciales';

    protected static ?int $navigationSort = 43;

    protected static ?string $slug = 'gastos-judiciales/registrar';

    /** Cliente elegido (?cliente=ID): se ven sus gastos judiciales. */
    #[Url(as: 'cliente')]
    public ?int $clienteId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->puede('gastos_judiciales') ?? false;
    }

    public function getTitle(): string
    {
        return $this->cliente ? 'Gastos judiciales' : 'Registrar gastos';
    }

    protected function migas(): array
    {
        return [['Gastos judiciales'], ['Registrar gastos']];
    }

    /** Casos a los que se pueden asignar gastos: activos y que no sean de costas y costos. */
    public static function casosElegibles(): Builder
    {
        return Caso::query()->where('estado', EstadoCaso::Activo)->whereNull('caso_origen_id');
    }

    /** @return array<int, string> */
    public static function opcionesCasos(?int $clienteId): array
    {
        if (! $clienteId) {
            return [];
        }

        return self::casosElegibles()->where('cliente_id', $clienteId)->with('delito')->orderByDesc('id')->get()
            ->mapWithKeys(fn (Caso $c) => [$c->id => 'N° '.$c->id.' · '.$c->materia_legal.($c->delito?->delito ? ' · '.$c->delito->delito : '')])
            ->all();
    }

    public function getClienteProperty(): ?Cliente
    {
        return $this->clienteId ? Cliente::find($this->clienteId) : null;
    }

    /** @return Collection<int, GastoJudicial> */
    public function getMovimientosProperty(): Collection
    {
        return $this->clienteId
            ? GastoJudicial::query()->where('cliente_id', $this->clienteId)->with(['personal', 'caso'])->orderByDesc('fecha')->orderByDesc('id')->get()
            : collect();
    }

    public function volver(): void
    {
        $this->clienteId = null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.admin.gastos.cliente')->visible(fn () => $this->cliente !== null),
            EmbeddedTable::make()->visible(fn () => $this->cliente === null),
        ]);
    }

    public function table(Table $table): Table
    {
        $saldo = GastoJudicial::query()
            ->selectRaw("coalesce(sum(case when tipo = 'gasto' then -monto else monto end), 0)")
            ->whereColumn('gastos_judiciales.cliente_id', 'clientes.id');

        return $table
            ->query(Cliente::query()
                ->whereIn('id', self::casosElegibles()->select('cliente_id'))
                ->addSelect(['clientes.*', 'saldo_gastos' => $saldo])
                ->with(['casos' => fn ($q) => $q->where('estado', EstadoCaso::Activo)->whereNull('caso_origen_id')->with('delito')]))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Cliente $record) => static::getUrl(['cliente' => $record->id]))
            ->columns([
                TextColumn::make('id')->label('ID cliente')->sortable()->searchable(),
                TextColumn::make('nombre_completo')
                    ->label('Nombre')
                    ->searchable(['nombres', 'ap_paterno', 'ap_materno'])
                    ->sortable(['nombres']),
                TextColumn::make('ci')->label('CI')->searchable()->placeholder('—'),
                TextColumn::make('telefono')
                    ->label('Teléfono')
                    ->formatStateUsing(fn (?string $state) => TelefonoColumna::html($state))
                    ->html()
                    ->searchable(),
                TextColumn::make('procesos')
                    ->label('Proceso(s) activo(s)')
                    ->state(fn (Cliente $record): array => $record->casos
                        ->map(fn (Caso $c) => 'N° '.$c->id.' · '.$c->materia_legal.($c->delito?->delito ? ' · '.$c->delito->delito : ''))
                        ->all())
                    ->listWithLineBreaks()
                    ->wrap()
                    ->extraAttributes(['style' => 'max-width:22rem']),
                TextColumn::make('saldo_gastos')
                    ->label('Saldo gastos')
                    ->formatStateUsing(fn ($state) => self::bs((float) $state))
                    ->color(fn ($state) => (float) $state < 0 ? 'danger' : null)
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('verGastos')
                    ->label('Gastos judiciales')
                    ->icon('heroicon-o-receipt-percent')
                    ->button()
                    ->size('sm')
                    ->url(fn (Cliente $record) => static::getUrl(['cliente' => $record->id])),
            ])
            ->emptyStateHeading('No hay clientes ejecutivos con casos activos');
    }

    public static function bs(float $monto): string
    {
        return ($monto < 0 ? '- ' : '').'Bs. '.number_format(abs($monto), 0, ',', '.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('volverLista')
                ->label('Volver al listado')
                ->icon('heroicon-m-arrow-uturn-left')
                ->color('gray')
                ->visible(fn () => $this->cliente !== null)
                ->action(fn () => $this->volver()),
            $this->registrarMovimientoAction(),
        ];
    }

    /** "Registrar ingreso o gasto" del cliente elegido: una o varias filas. */
    public function registrarMovimientoAction(): Action
    {
        return Action::make('registrarMovimiento')
            ->label('Registrar ingreso o gasto')
            ->icon('heroicon-o-plus')
            ->visible(fn () => $this->cliente !== null)
            ->modalHeading(fn () => 'Registrar ingreso o gasto · '.$this->cliente?->nombre_completo)
            ->modalWidth(Width::FiveExtraLarge)
            ->modalSubmitActionLabel('Guardar')
            ->modalCancelActionLabel('Cancelar')
            ->fillForm(fn () => [
                'caso_id' => array_key_first(self::opcionesCasos($this->clienteId)),
                'personal_id' => auth()->user()?->personal_id,
                'fecha' => now()->toDateString(),
                'gastos' => [['tipo' => null, 'monto' => null, 'detalle' => null, 'con_recibo' => false]],
            ])
            ->schema(fn () => [
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('caso_id')
                        ->label('Proceso')
                        ->options(self::opcionesCasos($this->clienteId))
                        ->required()
                        ->native(false),
                    Select::make('personal_id')
                        ->label('Responsable')
                        ->options(fn () => Personal::query()->orderBy('nombres')->get()->mapWithKeys(fn (Personal $p) => [$p->id => $p->nombre_completo]))
                        ->searchable()
                        ->required(),
                    DatePicker::make('fecha')->label('Fecha')->required(),
                ]),
                Repeater::make('gastos')
                    ->hiddenLabel()
                    ->table([
                        TableColumn::make('Tipo')->markAsRequired()->width('15rem'),
                        TableColumn::make('Monto Bs.')->markAsRequired()->width('9rem'),
                        TableColumn::make('Detalle')->markAsRequired(),
                        TableColumn::make('Recibo')->width('5rem'),
                    ])
                    ->schema([
                        // Ingreso: lo que deja el cliente para gastos (suma). Gasto: lo que se gastó (resta).
                        ToggleButtons::make('tipo')
                            ->options(['caja_chica' => 'Ingreso', 'gasto' => 'Gasto'])
                            ->colors(['caja_chica' => 'success', 'gasto' => 'danger'])
                            ->icons(['caja_chica' => 'heroicon-m-plus', 'gasto' => 'heroicon-m-minus'])
                            ->inline()
                            ->required(),
                        TextInput::make('monto')->numeric()->minValue(0.01)->placeholder('Bs.')->required(),
                        TextInput::make('detalle')->required()->maxLength(500),
                        Toggle::make('con_recibo'),
                    ])
                    ->minItems(1)
                    ->itemNumbers()
                    ->reorderable(false)
                    ->addActionLabel('Agregar otro ingreso o gasto +')
                    ->columnSpanFull(),
            ])
            ->action(function (array $data, Action $action): void {
                $errores = [];

                if (! self::casosElegibles()->whereKey($data['caso_id'] ?? 0)->where('cliente_id', $this->clienteId)->exists()) {
                    $errores[] = 'Elige uno de los procesos activos del cliente (no de costas y costos).';
                }

                if ($errores) {
                    Notification::make()->title('Revisa los datos')->body(implode("\n", $errores))->danger()->send();
                    $action->halt();
                }

                DB::transaction(function () use ($data) {
                    foreach ($data['gastos'] as $fila) {
                        GastoJudicial::create([
                            'cliente_id' => $this->clienteId,
                            'caso_id' => (int) $data['caso_id'],
                            'personal_id' => $data['personal_id'],
                            'fecha' => $data['fecha'],
                            'tipo' => $fila['tipo'] === 'gasto' ? 'gasto' : 'caja_chica',
                            'monto' => (float) $fila['monto'],
                            'detalle' => trim((string) $fila['detalle']),
                            'con_recibo' => (bool) ($fila['con_recibo'] ?? false),
                            'registrado_por' => auth()->id(),
                        ]);
                    }
                });

                Notification::make()->title('Gastos registrados')->success()->send();
            });
    }

    /** Eliminar un movimiento (con permiso "Eliminar registros"). */
    public function eliminarMovimientoAction(): Action
    {
        return Action::make('eliminarMovimiento')
            ->requiresConfirmation()
            ->modalHeading('¿Eliminar este movimiento?')
            ->modalSubmitActionLabel('Eliminar')
            ->modalCancelActionLabel('Cancelar')
            ->color('danger')
            ->visible(fn () => auth()->user()?->puede('eliminar'))
            ->action(function (array $arguments): void {
                GastoJudicial::query()->where('cliente_id', $this->clienteId)->whereKey($arguments['id'] ?? 0)->delete();
                Notification::make()->title('Movimiento eliminado')->success()->send();
            });
    }
}
