<?php

namespace App\Filament\Admin\Pages;

use App\Models\Cliente;
use App\Models\GastoJudicial;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Gastos judiciales › Ver gastos, solo para consultar (registrar es en
 * "Registrar gastos"), con dos opciones:
 *  - General: todos los movimientos, del más reciente al más antiguo.
 *  - Por cliente: los clientes con gastos y su saldo; al elegir uno, sus
 *    ingresos, gastos y saldo.
 * La lista agrupada por cliente con filtros y totales es "Lista total" (VerGastos).
 */
class VerGastosCliente extends RegistrarGastos
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEye;

    protected static ?string $navigationLabel = 'Ver gastos';

    protected static ?int $navigationSort = 44;

    protected static ?string $slug = 'gastos-judiciales/por-cliente';

    /** 'general' | 'cliente' (?vista=…; cambiar recarga la página). */
    #[Url(as: 'vista')]
    public string $vista = 'general';

    public function mount(): void
    {
        if (! in_array($this->vista, ['general', 'cliente'], true)) {
            $this->vista = 'general';
        }

        // Con un cliente elegido se está en "Por cliente".
        if ($this->clienteId) {
            $this->vista = 'cliente';
        }
    }

    public function getTitle(): string
    {
        return $this->cliente ? 'Gastos judiciales' : 'Ver gastos';
    }

    protected function migas(): array
    {
        return [['Gastos judiciales'], ['Ver gastos']];
    }

    public function soloLectura(): bool
    {
        return true;
    }

    public function urlVista(string $vista): string
    {
        return static::getUrl(['vista' => $vista]);
    }

    /** Clientes con al menos un movimiento (aunque su caso ya esté cerrado). */
    protected function consultaClientes(): Builder
    {
        return Cliente::query()->whereIn('id', GastoJudicial::query()->select('cliente_id'));
    }

    public function getClienteProperty(): ?Cliente
    {
        return $this->clienteId ? $this->consultaClientes()->find($this->clienteId) : null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.admin.gastos.opciones-ver')->visible(fn () => $this->cliente === null),
            View::make('filament.admin.gastos.cliente')->visible(fn () => $this->cliente !== null),
            EmbeddedTable::make()->visible(fn () => $this->cliente === null),
        ]);
    }

    public function table(Table $table): Table
    {
        if ($this->vista !== 'general') {
            return parent::table($table)
                ->recordUrl(fn (Cliente $record) => static::getUrl(['vista' => 'cliente', 'cliente' => $record->id]));
        }

        // General: todos los movimientos, el más reciente primero.
        return $table
            ->query(GastoJudicial::query()->with(['cliente', 'personal']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('fecha')->orderByDesc('id'))
            ->columns([
                TextColumn::make('fecha')->label('Fecha')->date('d-m-Y'),
                TextColumn::make('monto')
                    ->label('Monto Bs.')
                    ->state(fn (GastoJudicial $r) => $r->importe)
                    ->formatStateUsing(fn ($state) => self::bs((float) $state))
                    ->color(fn (GastoJudicial $r) => $r->tipo === 'gasto' ? 'danger' : 'success')
                    ->weight('semibold'),
                TextColumn::make('tipo')->label('Tipo')->formatStateUsing(fn ($state) => GastoJudicial::TIPOS[$state] ?? $state),
                TextColumn::make('detalle')->label('Detalle')->wrap()->searchable(),
                IconColumn::make('con_recibo')->label('Recibo / factura')->boolean()->alignCenter(),
                TextColumn::make('cliente_id')->label('ID cliente'),
                TextColumn::make('cliente.nombre_completo')
                    ->label('Cliente')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('cliente', fn ($q) => $q
                        ->where('nombres', 'like', "%{$search}%")
                        ->orWhere('ap_paterno', 'like', "%{$search}%")
                        ->orWhere('ap_materno', 'like', "%{$search}%"))),
                TextColumn::make('caso_id')->label('Proceso')->formatStateUsing(fn ($state) => $state ? 'N° '.$state : '—')->placeholder('—'),
                TextColumn::make('personal.nombre_completo')->label('Responsable')->placeholder('—'),
            ])
            ->recordUrl(fn (GastoJudicial $r) => static::getUrl(['vista' => 'cliente', 'cliente' => $r->cliente_id]))
            ->emptyStateHeading('Sin gastos judiciales registrados');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('volverLista')
                ->label('Volver al listado')
                ->icon('heroicon-m-arrow-uturn-left')
                ->color('gray')
                ->visible(fn () => $this->cliente !== null)
                ->url(fn () => static::getUrl(['vista' => 'cliente'])),
        ];
    }

    public function eliminarMovimientoAction(): Action
    {
        return parent::eliminarMovimientoAction()->visible(false);
    }
}
