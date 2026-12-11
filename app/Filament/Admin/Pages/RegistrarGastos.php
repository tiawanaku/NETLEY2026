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
    use \App\Filament\Admin\Concerns\BusquedaPorCampo;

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
        // Con un cliente elegido, "Registrar gastos" enlaza a la lista (la X vuelve ahí).
        return $this->cliente
            ? [['Gastos judiciales'], ['Registrar gastos', static::getUrl()], ['Cliente ID '.$this->cliente->numero]]
            : [['Gastos judiciales'], ['Registrar gastos']];
    }

    /** Casos a los que se pueden asignar gastos: activos y que no sean de costas y costos. */
    public static function casosElegibles(): Builder
    {
        // Un abogado: solo sus casos (ver AlcancePersonal).
        return \App\Support\AlcancePersonal::casosDelAbogado(Caso::query()->where('estado', EstadoCaso::Activo)->whereNull('caso_origen_id'));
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
        return $this->clienteId ? \App\Support\AlcancePersonal::clientesDelAbogado(Cliente::query())->find($this->clienteId) : null;
    }

    /** @return Collection<int, GastoJudicial> */
    public function getMovimientosProperty(): Collection
    {
        return $this->clienteId
            ? \App\Support\AlcancePersonal::delCasoDelAbogado(GastoJudicial::query())->where('cliente_id', $this->clienteId)->with(['personal', 'caso'])->orderByDesc('fecha')->orderByDesc('id')->get()
            : collect();
    }

    public function volver(): void
    {
        $this->clienteId = null;
    }

    /** Estado del formulario de "Registrar gastos". */
    public ?array $data = [];

    /** El formulario aparece recién al pulsar "Agregar ingreso o gasto +". */
    public bool $mostrarRegistro = false;

    public function abrirRegistro(): void
    {
        $this->llenarFormulario($this->clienteId);
        $this->mostrarRegistro = true;
    }

    public function cerrarRegistro(): void
    {
        $this->mostrarRegistro = false;
        $this->llenarFormulario($this->clienteId);
    }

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
            'gastos' => [['tipo' => null, 'monto' => null, 'detalle' => null, 'con_recibo' => false, 'asume' => 'cliente']],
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
                Grid::make(['default' => 1, 'md' => 2, 'xl' => 5])->schema([
                    // El cliente elegido en la lista: fijo (su nombre va arriba,
                    // fuera del formulario). Al guardar se usa el de la lista
                    // ($this->clienteId), no lo que llegue.
                    \Filament\Forms\Components\Hidden::make('cliente_id'),
                    // Orden: Fecha, Proceso, Responsable.
                    DatePicker::make('fecha')->label('Fecha')->required()->columnSpan(['default' => 1, 'md' => 2, 'xl' => 1]),
                    Select::make('caso_id')
                        ->label('Proceso')
                        ->options(fn (callable $get) => self::opcionesCasos(filled($get('cliente_id')) ? (int) $get('cliente_id') : null))
                        ->disabled(fn (callable $get) => blank($get('cliente_id')))
                        ->required()
                        ->native(false)
                        ->columnSpan(['default' => 1, 'xl' => 2]),
                    Select::make('personal_id')
                        ->label('Responsable')
                        ->options(fn () => Personal::query()->orderBy('nombres')->get()->mapWithKeys(fn (Personal $p) => [$p->id => $p->nombre_completo]))
                        ->searchable()
                        ->required()
                        ->columnSpan(['default' => 1, 'xl' => 2]),
                ]),
                Repeater::make('gastos')
                    ->hiddenLabel()
                    ->table([
                        TableColumn::make('Tipo')->markAsRequired()->width('15rem'),
                        TableColumn::make('Monto Bs.')->markAsRequired()->width('9rem'),
                        TableColumn::make('Detalle')->markAsRequired(),
                        TableColumn::make('Recibo')->width('5rem'),
                        TableColumn::make('Asume')->markAsRequired()->width('13rem'),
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
                        // Quién asume este ingreso o gasto: el cliente o NETLEY.
                        ToggleButtons::make('asume')
                            ->options(GastoJudicial::ASUME)
                            ->colors(['cliente' => 'info', 'netley' => 'warning'])
                            ->default('cliente')
                            ->inline()
                            ->required(),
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
                    'asume' => ($fila['asume'] ?? null) === 'netley' ? 'netley' : 'cliente',
                    'registrado_por' => auth()->id(),
                ]);
            }
        });

        Notification::make()->title('Gastos registrados')->success()->send();

        // Mismo cliente; el formulario se cierra y queda en blanco (lo registrado se ve en la tabla).
        $this->clienteId = $clienteId;
        $this->llenarFormulario($clienteId);
        $this->mostrarRegistro = false;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // Sin cliente elegido: la lista de clientes ejecutivos (con
            // buscador) y en cada uno "Registrar gasto" (?cliente=ID).
            EmbeddedTable::make()->visible(fn () => $this->cliente === null),
            // Con cliente: primero su nombre, luego el registro (Proceso,
            // Responsable, Fecha y las filas) y abajo sus movimientos.
            View::make('filament.admin.gastos.cliente-cabecera')->visible(fn () => $this->cliente !== null),
            // Primero solo el botón; el formulario aparece al pulsarlo.
            \Filament\Schemas\Components\Actions::make([
                Action::make('abrirRegistro')
                    ->label('Agregar ingreso o gasto +')
                    ->action(fn () => $this->abrirRegistro()),
            ])->visible(fn () => $this->cliente !== null && ! $this->mostrarRegistro),
            \Filament\Schemas\Components\Form::make([\Filament\Schemas\Components\EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('guardar')
                ->visible(fn () => $this->cliente !== null && $this->mostrarRegistro)
                ->footer([
                    \Filament\Schemas\Components\Actions::make([
                        Action::make('guardar')->label('Guardar')->submit('guardar')->extraAttributes(['data-enter-submit' => 'true']),
                        Action::make('cancelarRegistro')->label('Cancelar')->color('gray')
                            ->action(fn () => $this->cerrarRegistro()),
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

        // Totales de ingresos (caja chica) y de gastos del cliente (Ver gastos).
        $suma = fn (string $tipo) => GastoJudicial::query()
            ->selectRaw('coalesce(sum(monto), 0)')
            ->whereColumn('gastos_judiciales.cliente_id', 'clientes.id')
            ->where('tipo', $tipo);

        // Cantidad de procesos a los que se les puede registrar gastos (activos, no de costas).
        $procesos = self::casosElegibles()->selectRaw('count(*)')->whereColumn('casos.cliente_id', 'clientes.id');

        return $table
            ->query($this->consultaClientes()
                ->addSelect(['clientes.*', 'saldo_gastos' => $saldo, 'cantidad_procesos' => $procesos, 'ingresos_gastos' => $suma('caja_chica'), 'gastos_total' => $suma('gasto')])
                ->with(['casos' => fn ($q) => $q->where('estado', EstadoCaso::Activo)->whereNull('caso_origen_id')->with('delito')]))
            // Buscar un número: el cliente con ese ID cliente exacto va primero.
            // Búsqueda con el selector "buscar por" (Todos, ID cliente, Nombre,
            // CI, Teléfono, NUREJ, CUD; el ID exacto va primero): ver
            // App\Support\BusquedaClientes.
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search) => \App\Support\BusquedaClientes::clientes($query, $search, $this->campoBusqueda))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Cliente $record) => static::getUrl(['cliente' => $record->id]))
            ->columns([
                TextColumn::make('nro_cliente')->label('ID cliente')->sortable(),
                // Sin columnas CI ni Teléfono (a pedido); el buscador igual
                // los encuentra por CI o teléfono.
                TextColumn::make('nombre_completo')
                    ->label('Nombre')
                    ->sortable(['nombres']),
                // Sin "Proceso(s) activo(s)" (a pedido): los casos se ven al
                // entrar al cliente. Solo su cantidad, en Registrar gastos.
                TextColumn::make('cantidad_procesos')
                    ->label('Procesos')
                    ->alignCenter()
                    ->badge()
                    ->color('primary')
                    ->sortable()
                    ->visible(fn () => ! $this->soloLectura()),
                TextColumn::make('ingresos_gastos')
                    ->label('Ingresos (+)')
                    ->formatStateUsing(fn ($state) => self::bs((float) $state))
                    ->color('success')
                    ->sortable()
                    ->visible(fn () => $this->soloLectura()),
                TextColumn::make('gastos_total')
                    ->label('Gastos (−)')
                    ->formatStateUsing(fn ($state) => self::bs(-(float) $state))
                    ->color('danger')
                    ->sortable()
                    ->visible(fn () => $this->soloLectura()),
                TextColumn::make('saldo_gastos')
                    ->label('Saldo gastos')
                    ->formatStateUsing(fn ($state) => self::bs((float) $state))
                    ->color(fn ($state) => (float) $state < 0 ? 'danger' : null)
                    ->sortable(),
            ])
            ->recordActions([
                // Ver gastos (solo lectura): entra al cliente con sus movimientos.
                Action::make('verGastos')
                    ->label('Ver gastos')
                    ->icon('heroicon-o-receipt-percent')
                    ->button()
                    ->size('sm')
                    ->visible(fn () => $this->soloLectura())
                    ->url(fn (Cliente $record) => static::getUrl(['cliente' => $record->id])),
                // Registrar gasto: formulario flotante, sin la tabla de movimientos.
                $this->accionRegistrarGasto(),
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

    /**
     * "Registrar gasto" de cada cliente de la lista: el formulario (fecha,
     * proceso, responsable y una o varias filas) en una ventana flotante.
     */
    public function accionRegistrarGasto(): Action
    {
        return Action::make('registrarMovimiento')
            ->label('Registrar gasto')
            ->icon('heroicon-o-plus')
            ->button()
            ->size('sm')
            ->visible(fn () => ! $this->soloLectura())
            ->modalHeading(fn (Cliente $record) => 'Registrar ingreso o gasto · '.$record->nombre_completo)
            ->modalWidth(Width::FiveExtraLarge)
            ->modalSubmitActionLabel('Guardar')
            ->modalCancelActionLabel('Cancelar')
            ->fillForm(fn (Cliente $record) => [
                'caso_id' => array_key_first(self::opcionesCasos($record->id)),
                'personal_id' => auth()->user()?->personal_id,
                'fecha' => now()->toDateString(),
                'gastos' => [['tipo' => null, 'monto' => null, 'detalle' => null, 'con_recibo' => false, 'asume' => 'cliente']],
            ])
            ->schema(fn (Cliente $record) => [
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    DatePicker::make('fecha')->label('Fecha')->required(),
                    Select::make('caso_id')
                        ->label('Proceso')
                        ->options(self::opcionesCasos($record->id))
                        ->required()
                        ->native(false),
                    Select::make('personal_id')
                        ->label('Responsable')
                        ->options(fn () => Personal::query()->orderBy('nombres')->get()->mapWithKeys(fn (Personal $p) => [$p->id => $p->nombre_completo]))
                        ->searchable()
                        ->required(),
                ]),
                Repeater::make('gastos')
                    ->hiddenLabel()
                    ->table([
                        TableColumn::make('Tipo')->markAsRequired()->width('15rem'),
                        TableColumn::make('Monto Bs.')->markAsRequired()->width('9rem'),
                        TableColumn::make('Detalle')->markAsRequired(),
                        TableColumn::make('Recibo')->width('5rem'),
                        TableColumn::make('Asume')->markAsRequired()->width('13rem'),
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
                        // Quién asume este ingreso o gasto: el cliente o NETLEY.
                        ToggleButtons::make('asume')
                            ->options(GastoJudicial::ASUME)
                            ->colors(['cliente' => 'info', 'netley' => 'warning'])
                            ->default('cliente')
                            ->inline()
                            ->required(),
                    ])
                    ->minItems(1)
                    ->itemNumbers()
                    ->reorderable(false)
                    ->addActionLabel('Agregar otro ingreso o gasto +')
                    ->columnSpanFull(),
            ])
            ->action(function (array $data, Action $action, Cliente $record): void {
                $errores = [];

                if (! self::casosElegibles()->whereKey($data['caso_id'] ?? 0)->where('cliente_id', $record->id)->exists()) {
                    $errores[] = 'Elige uno de los procesos activos del cliente (no de costas y costos).';
                }

                if ($errores) {
                    Notification::make()->title('Revisa los datos')->body(implode("\n", $errores))->danger()->send();
                    $action->halt();
                }

                DB::transaction(function () use ($data, $record) {
                    foreach ($data['gastos'] as $fila) {
                        GastoJudicial::create([
                            'cliente_id' => $record->id,
                            'caso_id' => (int) $data['caso_id'],
                            'personal_id' => $data['personal_id'],
                            'fecha' => $data['fecha'],
                            'tipo' => $fila['tipo'] === 'gasto' ? 'gasto' : 'caja_chica',
                            'monto' => (float) $fila['monto'],
                            'detalle' => trim((string) $fila['detalle']),
                            'con_recibo' => (bool) ($fila['con_recibo'] ?? false),
                            'asume' => ($fila['asume'] ?? null) === 'netley' ? 'netley' : 'cliente',
                            'registrado_por' => auth()->id(),
                        ]);
                    }
                });

                Notification::make()->title('Gastos registrados')->success()->send();
            });
    }

    /** Eliminar un movimiento (con permiso "Eliminar registros"). */
    /** Movimiento del cliente elegido (null si no es suyo). */
    protected function movimiento(array $arguments): ?GastoJudicial
    {
        return \App\Support\AlcancePersonal::delCasoDelAbogado(GastoJudicial::query())->where('cliente_id', $this->clienteId)->find($arguments['id'] ?? 0);
    }

    /**
     * "Editar" de cada movimiento (reemplaza al antiguo "Eliminar", a pedido):
     * los mismos datos del registro, con el proceso limitado a los del cliente.
     */
    public function editarMovimientoAction(): Action
    {
        return Action::make('editarMovimiento')
            ->modalHeading('Editar ingreso o gasto')
            ->modalIcon('heroicon-o-pencil-square')
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitActionLabel('Guardar')
            ->modalCancelActionLabel('Cancelar')
            ->visible(fn () => ! $this->soloLectura() && auth()->user()?->puede('editar'))
            ->fillForm(fn (array $arguments) => ($m = $this->movimiento($arguments)) ? [
                'caso_id' => $m->caso_id,
                'personal_id' => $m->personal_id,
                'fecha' => $m->fecha?->toDateString(),
                'tipo' => $m->tipo,
                'monto' => (float) $m->monto,
                'detalle' => $m->detalle,
                'con_recibo' => (bool) $m->con_recibo,
                'asume' => $m->asume ?? 'cliente',
            ] : [])
            ->schema(fn (array $arguments) => [
                // Arriba: de quién es el movimiento.
                \Filament\Forms\Components\Placeholder::make('cliente_edicion')
                    ->hiddenLabel()
                    ->content(fn () => new \Illuminate\Support\HtmlString(
                        '<div class="netley-reg-cliente"><span>Cliente</span><strong>ID '.e($this->cliente?->numero).' · '.e($this->cliente?->nombre_completo).'</strong></div>'
                    )),
                \Filament\Schemas\Components\Section::make('Datos del registro')
                    ->compact()
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema([
                        DatePicker::make('fecha')->label('Fecha')->required(),
                        Select::make('caso_id')
                            ->label('Proceso')
                            // Los procesos del cliente; si el movimiento es de uno que ya no está activo, también ese.
                            ->options(self::opcionesCasos($this->clienteId)
                                + (($m = $this->movimiento($arguments)) && $m->caso_id ? [$m->caso_id => 'N° '.$m->caso_id] : []))
                            ->required()
                            ->native(false),
                        Select::make('personal_id')
                            ->label('Responsable')
                            ->options(fn () => Personal::query()->orderBy('nombres')->get()->mapWithKeys(fn (Personal $p) => [$p->id => $p->nombre_completo]))
                            ->searchable()
                            ->required(),
                    ]),
                \Filament\Schemas\Components\Section::make('Movimiento')
                    ->compact()
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema([
                        ToggleButtons::make('tipo')
                            ->label('Tipo')
                            ->options(['caja_chica' => 'Ingreso', 'gasto' => 'Gasto'])
                            ->colors(['caja_chica' => 'success', 'gasto' => 'danger'])
                            ->icons(['caja_chica' => 'heroicon-m-plus', 'gasto' => 'heroicon-m-minus'])
                            ->grouped()
                            ->required(),
                        TextInput::make('monto')
                            ->label('Monto')
                            ->prefix('Bs.')
                            ->numeric()
                            ->minValue(0.01)
                            ->required(),
                        Toggle::make('con_recibo')
                            ->label('Con recibo / factura')
                            ->inline(false)
                            ->onColor('success'),
                        ToggleButtons::make('asume')
                            ->label('Asume')
                            ->options(GastoJudicial::ASUME)
                            ->colors(['cliente' => 'info', 'netley' => 'warning'])
                            ->grouped()
                            ->required(),
                        \Filament\Forms\Components\Textarea::make('detalle')
                            ->label('Detalle')
                            ->required()
                            ->maxLength(500)
                            ->rows(3)
                            ->autosize()
                            ->columnSpanFull(),
                    ]),
            ])
            ->action(function (array $data, array $arguments): void {
                $m = $this->movimiento($arguments);
                $casoValido = $m && ((int) $data['caso_id'] === (int) $m->caso_id
                    || self::casosElegibles()->whereKey($data['caso_id'])->where('cliente_id', $this->clienteId)->exists());

                if (! $casoValido) {
                    Notification::make()->title('No se pudo editar')->body('Elige uno de los procesos del cliente.')->danger()->send();

                    return;
                }

                $m->update([
                    'caso_id' => (int) $data['caso_id'],
                    'personal_id' => $data['personal_id'],
                    'fecha' => $data['fecha'],
                    'tipo' => $data['tipo'] === 'gasto' ? 'gasto' : 'caja_chica',
                    'monto' => (float) $data['monto'],
                    'detalle' => trim((string) $data['detalle']),
                    'con_recibo' => (bool) ($data['con_recibo'] ?? false),
                    'asume' => ($data['asume'] ?? null) === 'netley' ? 'netley' : 'cliente',
                ]);
                Notification::make()->title('Movimiento actualizado')->success()->send();
            });
    }
}
