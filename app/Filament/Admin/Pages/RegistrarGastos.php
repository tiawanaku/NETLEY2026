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
 * Gastos judiciales › Registrar gastos: formulario directo — primero el
 * cliente (ID, nombre o CI; solo clientes con un caso activo que no sea de
 * costas y costos), luego proceso, responsable, fecha y las filas de
 * ingreso (+) o gasto (−). Debajo, los movimientos y el saldo del cliente
 * elegido. Los gastos van aparte de la parte financiera del caso (iguala,
 * pagos y saldo no cambian). La tabla de clientes (table()) la usa "Ver
 * gastos › Por cliente" (VerGastosCliente).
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
        return 'Registrar gastos';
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

    /** Estado del formulario de "Registrar gastos". */
    public ?array $data = [];

    public function mount(): void
    {
        $this->llenarFormulario($this->clienteId);
    }

    protected function llenarFormulario(?int $clienteId): void
    {
        $this->form->fill([
            'cliente_id' => $clienteId,
            'caso_id' => array_key_first(self::opcionesCasos($clienteId)),
            'personal_id' => auth()->user()?->personal_id,
            'fecha' => now()->toDateString(),
            'gastos' => [['tipo' => null, 'monto' => null, 'detalle' => null, 'con_recibo' => false]],
        ]);
    }

    /**
     * Formulario de la página: primero el cliente (por ID, nombre o CI) y
     * luego proceso, responsable, fecha y las filas de ingreso o gasto.
     */
    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Grid::make(['default' => 1, 'md' => 2, 'xl' => 4])->schema([
                    // El cliente elegido en la lista: fijo, no se puede cambiar
                    // aquí (para otro cliente, "Volver a la lista"). Al guardar
                    // se usa el de la lista ($this->clienteId), no lo que llegue.
                    Select::make('cliente_id')
                        ->label('ID cliente')
                        ->options(fn () => ($c = $this->cliente) ? [$c->id => self::etiquetaCliente($c)] : [])
                        ->disabled()
                        ->dehydrated()
                        ->required()
                        ->columnSpan(['default' => 1, 'xl' => 2]),
                    Select::make('caso_id')
                        ->label('Proceso')
                        ->options(fn (callable $get) => self::opcionesCasos(filled($get('cliente_id')) ? (int) $get('cliente_id') : null))
                        ->disabled(fn (callable $get) => blank($get('cliente_id')))
                        ->placeholder('Primero elige el cliente')
                        ->required()
                        ->native(false)
                        ->columnSpan(['default' => 1, 'xl' => 2]),
                    Select::make('personal_id')
                        ->label('Responsable')
                        ->options(fn () => Personal::query()->orderBy('nombres')->get()->mapWithKeys(fn (Personal $p) => [$p->id => $p->nombre_completo]))
                        ->searchable()
                        ->required()
                        ->columnSpan(['default' => 1, 'xl' => 2]),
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
            ]);
    }

    /** Clientes con caso elegible: por ID exacto, nombre, apellidos o CI. @return array<int, string> */
    public static function buscarClientes(string $search): array
    {
        $search = trim($search);

        return Cliente::query()
            ->whereIn('id', self::casosElegibles()->select('cliente_id'))
            ->where(fn ($q) => $q
                ->when(ctype_digit($search), fn ($q2) => $q2->orWhere('nro_cliente', (int) $search))
                ->orWhere('nombres', 'like', "%{$search}%")
                ->orWhere('ap_paterno', 'like', "%{$search}%")
                ->orWhere('ap_materno', 'like', "%{$search}%")
                ->orWhere('ci', 'like', "%{$search}%"))
            ->orderByRaw('nro_cliente = ? desc', [ctype_digit($search) ? (int) $search : 0])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Cliente $c) => [$c->id => self::etiquetaCliente($c)])
            ->all();
    }

    public static function etiquetaCliente(Cliente $c): string
    {
        return 'ID '.$c->numero.' · '.$c->nombre_completo.($c->ci ? ' · CI '.$c->ci : '');
    }

    public function guardar(): void
    {
        $data = $this->form->getState();
        // Siempre el cliente elegido en la lista (el campo no se puede cambiar).
        $clienteId = (int) $this->clienteId;

        if (! self::casosElegibles()->whereKey($data['caso_id'] ?? 0)->where('cliente_id', $clienteId)->exists()) {
            Notification::make()->title('Revisa los datos')->body('Elige uno de los procesos activos del cliente (no de costas y costos).')->danger()->send();

            return;
        }

        DB::transaction(function () use ($data, $clienteId) {
            foreach ($data['gastos'] as $fila) {
                GastoJudicial::create([
                    'cliente_id' => $clienteId,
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

        // Mismo cliente (para seguir registrando y ver su saldo), filas en blanco.
        $this->clienteId = $clienteId;
        $this->llenarFormulario($clienteId);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // Sin cliente elegido: la lista de clientes ejecutivos (con
            // buscador) y en cada uno "Registrar gasto" (?cliente=ID).
            EmbeddedTable::make()->visible(fn () => $this->cliente === null),
            // Con cliente: el formulario ya cargado con sus datos.
            \Filament\Schemas\Components\Form::make([\Filament\Schemas\Components\EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('guardar')
                ->visible(fn () => $this->cliente !== null)
                ->footer([
                    \Filament\Schemas\Components\Actions::make([
                        Action::make('guardar')->label('Guardar')->submit('guardar')->extraAttributes(['data-enter-submit' => 'true']),
                        Action::make('volverAlListado')->label('Volver a la lista')->color('gray')
                            ->url(fn () => static::getUrl()),
                    ]),
                ]),
            // Movimientos y saldo del cliente elegido.
            View::make('filament.admin.gastos.cliente')->visible(fn () => $this->cliente !== null),
        ]);
    }

    public function table(Table $table): Table
    {
        $saldo = GastoJudicial::query()
            ->selectRaw("coalesce(sum(case when tipo = 'gasto' then -monto else monto end), 0)")
            ->whereColumn('gastos_judiciales.cliente_id', 'clientes.id');

        return $table
            ->query($this->consultaClientes()
                ->addSelect(['clientes.*', 'saldo_gastos' => $saldo])
                ->with(['casos' => fn ($q) => $q->where('estado', EstadoCaso::Activo)->whereNull('caso_origen_id')->with('delito')]))
            // Buscar un número: el cliente con ese ID cliente exacto va primero.
            ->modifyQueryUsing(fn (Builder $query) => ctype_digit(trim((string) $this->tableSearch))
                ? $query->orderByRaw('clientes.nro_cliente = ? desc', [(int) trim((string) $this->tableSearch)])
                : $query)
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Cliente $record) => static::getUrl(['cliente' => $record->id]))
            ->columns([
                TextColumn::make('nro_cliente')->label('ID cliente')->sortable()->searchable(),
                // Sin columnas CI ni Teléfono (a pedido); el buscador igual
                // los encuentra por CI o teléfono.
                TextColumn::make('nombre_completo')
                    ->label('Nombre')
                    ->searchable(['nombres', 'ap_paterno', 'ap_materno', 'ci', 'telefono', 'whatsapp'])
                    ->sortable(['nombres']),
                // Sin "Proceso(s) activo(s)" (a pedido): los casos se ven al
                // entrar al cliente.
                TextColumn::make('saldo_gastos')
                    ->label('Saldo gastos')
                    ->formatStateUsing(fn ($state) => self::bs((float) $state))
                    ->color(fn ($state) => (float) $state < 0 ? 'danger' : null)
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('verGastos')
                    ->label($this->soloLectura() ? 'Ver gastos' : 'Registrar gasto')
                    ->icon($this->soloLectura() ? 'heroicon-o-receipt-percent' : 'heroicon-o-plus')
                    ->button()
                    ->size('sm')
                    ->url(fn (Cliente $record) => static::getUrl(['cliente' => $record->id])),
            ])
            ->emptyStateHeading($this->soloLectura() ? 'Ningún cliente tiene gastos judiciales registrados' : 'No hay clientes ejecutivos con casos activos');
    }

    /** Clientes del listado: con un caso al que se le pueden asignar gastos. */
    protected function consultaClientes(): Builder
    {
        return Cliente::query()->whereIn('id', self::casosElegibles()->select('cliente_id'));
    }

    /** Gastos judiciales › Ver gastos (subclase VerGastosCliente): sin registrar ni eliminar. */
    public function soloLectura(): bool
    {
        return false;
    }

    public static function bs(float $monto): string
    {
        return ($monto < 0 ? '- ' : '').'Bs. '.number_format(abs($monto), 0, ',', '.');
    }

    protected function getHeaderActions(): array
    {
        // Con un cliente elegido: volver a la lista de clientes.
        return [
            Action::make('volverLista')
                ->label('Volver a la lista')
                ->icon('heroicon-m-arrow-uturn-left')
                ->color('gray')
                ->visible(fn () => $this->cliente !== null)
                ->url(fn () => static::getUrl()),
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
