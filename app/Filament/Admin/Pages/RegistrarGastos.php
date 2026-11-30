<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Concerns\MigasDeNavegacion;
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
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gastos judiciales › Registrar gastos: responsable y fecha (automáticos,
 * se pueden cambiar) y una fila por movimiento: monto de caja chica (lo
 * que el cliente deja, suma) o gasto (resta), detalle, si tiene recibo y el
 * ID del cliente (y su proceso, si tiene más de uno). "Agregar más gastos +"
 * suma filas. El saldo se lleva por cliente / proceso (ver Ver gastos).
 */
class RegistrarGastos extends Page
{
    use MigasDeNavegacion;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $navigationLabel = 'Registrar gastos';

    protected static \UnitEnum|string|null $navigationGroup = 'Gastos judiciales';

    protected static ?int $navigationSort = 43;

    protected static ?string $slug = 'gastos-judiciales/registrar';

    /** @var array<string, mixed> */
    public ?array $data = [];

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

    public function mount(): void
    {
        $this->form->fill([
            'personal_id' => auth()->user()?->personal_id,
            'fecha' => now()->toDateString(),
            'gastos' => [self::filaVacia(request()->integer('cliente') ?: null)],
        ]);
    }

    protected static function filaVacia(?int $clienteId = null): array
    {
        return ['caja_chica' => null, 'gasto' => null, 'detalle' => null, 'con_recibo' => false, 'cliente_id' => $clienteId, 'caso_id' => $clienteId ? self::casoPorDefecto($clienteId) : null];
    }

    /** Proceso más reciente (vigente primero) del cliente. */
    public static function casoPorDefecto(?int $clienteId): ?int
    {
        if (! $clienteId) {
            return null;
        }

        return Caso::query()->where('cliente_id', $clienteId)
            ->orderByRaw("estado in ('".implode("','", array_map(fn ($e) => $e->value, \App\Enums\EstadoCaso::cerrados()))."')")
            ->orderByDesc('id')
            ->value('id');
    }

    /** @return array<int, string> */
    public static function opcionesCasos(?int $clienteId): array
    {
        if (! $clienteId) {
            return [];
        }

        return Caso::query()->where('cliente_id', $clienteId)->with('delito')->orderByDesc('id')->get()
            ->mapWithKeys(fn (Caso $c) => [$c->id => 'N° '.$c->id.' · '.$c->materia_legal.($c->delito?->delito ? ' · '.$c->delito->delito : '')])
            ->all();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('personal_id')
                        ->label('Responsable')
                        ->options(fn () => Personal::query()->orderBy('nombres')->get()->mapWithKeys(fn (Personal $p) => [$p->id => $p->nombre_completo]))
                        ->searchable()
                        ->required(),
                    DatePicker::make('fecha')
                        ->label('Fecha')
                        ->required(),
                ]),
                Repeater::make('gastos')
                    ->hiddenLabel()
                    ->table([
                        TableColumn::make('Monto caja chica (+)')->width('8.5rem'),
                        TableColumn::make('Gasto (−)')->width('8.5rem'),
                        TableColumn::make('Detalle')->markAsRequired()->width('30%'),
                        TableColumn::make('Recibo')->width('5rem'),
                        TableColumn::make('ID cliente')->markAsRequired()->width('6rem'),
                        TableColumn::make('Proceso')->width('15rem'),
                    ])
                    ->schema([
                        TextInput::make('caja_chica')->numeric()->minValue(0)->placeholder('Bs.'),
                        TextInput::make('gasto')->numeric()->minValue(0)->placeholder('Bs.'),
                        TextInput::make('detalle')->required()->maxLength(500),
                        Toggle::make('con_recibo'),
                        TextInput::make('cliente_id')
                            ->numeric()->integer()
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, Set $set) => $set('caso_id', self::casoPorDefecto(filled($state) ? (int) $state : null))),
                        Select::make('caso_id')
                            ->options(fn (Get $get) => self::opcionesCasos(filled($get('cliente_id')) ? (int) $get('cliente_id') : null))
                            ->placeholder('—')
                            ->native(false),
                    ])
                    ->default([self::filaVacia()])
                    ->minItems(1)
                    ->itemNumbers()
                    ->reorderable(false)
                    ->addActionLabel('Agregar más gastos +')
                    ->columnSpanFull(),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('guardar')
                ->footer([
                    Actions::make([
                        Action::make('guardar')->label('Guardar')->submit('guardar'),
                        Action::make('cancelar')->label('Cancelar')->color('gray')->url(fn () => VerGastos::getUrl()),
                    ]),
                ]),
        ]);
    }

    public function guardar(): void
    {
        $data = $this->form->getState();
        $errores = [];

        foreach (array_values($data['gastos'] ?? []) as $i => $fila) {
            $n = $i + 1;
            $caja = (float) ($fila['caja_chica'] ?? 0);
            $gasto = (float) ($fila['gasto'] ?? 0);

            if (($caja > 0) === ($gasto > 0)) {
                $errores[] = "Fila {$n}: llena el monto de caja chica o el gasto (uno de los dos).";
            }

            if (! Cliente::query()->whereKey($fila['cliente_id'])->whereHas('casos')->exists()) {
                $errores[] = "Fila {$n}: el ID cliente {$fila['cliente_id']} no es de un cliente ejecutivo.";
            } elseif (filled($fila['caso_id'] ?? null) && ! Caso::query()->whereKey($fila['caso_id'])->where('cliente_id', $fila['cliente_id'])->exists()) {
                $errores[] = "Fila {$n}: el proceso elegido no es de ese cliente.";
            }
        }

        if ($errores) {
            Notification::make()->title('Revisa los gastos')->body(implode("\n", $errores))->danger()->persistent()->send();

            throw ValidationException::withMessages(['data.gastos' => $errores]);
        }

        DB::transaction(function () use ($data) {
            foreach ($data['gastos'] as $fila) {
                $caja = (float) ($fila['caja_chica'] ?? 0);

                GastoJudicial::create([
                    'cliente_id' => (int) $fila['cliente_id'],
                    'caso_id' => filled($fila['caso_id'] ?? null) ? (int) $fila['caso_id'] : self::casoPorDefecto((int) $fila['cliente_id']),
                    'personal_id' => $data['personal_id'],
                    'fecha' => $data['fecha'],
                    'tipo' => $caja > 0 ? 'caja_chica' : 'gasto',
                    'monto' => $caja > 0 ? $caja : (float) $fila['gasto'],
                    'detalle' => trim((string) $fila['detalle']),
                    'con_recibo' => (bool) ($fila['con_recibo'] ?? false),
                    'registrado_por' => auth()->id(),
                ]);
            }
        });

        Notification::make()->title('Gastos registrados')->success()->send();

        $this->redirect(VerGastos::getUrl());
    }
}
