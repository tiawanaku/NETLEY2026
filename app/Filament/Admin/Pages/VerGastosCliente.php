<?php

namespace App\Filament\Admin\Pages;

use App\Models\Cliente;
use App\Models\GastoJudicial;
use Barryvdh\DomPDF\Facade\Pdf;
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
 * La lista agrupada por cliente con filtros y totales es "Lista gastos" (VerGastos, en Estadísticas).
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
        return match (true) {
            $this->caso !== null => 'Detalle de gastos del proceso N° '.$this->caso->id,
            $this->cliente !== null => 'Gastos judiciales del cliente',
            default => 'Ver gastos',
        };
    }

    protected function migas(): array
    {
        // Cliente › caso: cada nivel enlaza al anterior (la X vuelve un paso).
        return match (true) {
            $this->caso !== null => [['Gastos judiciales'], ['Ver gastos', static::getUrl(['vista' => 'cliente'])],
                ['Cliente ID '.$this->cliente->numero, static::getUrl(['vista' => 'cliente', 'cliente' => $this->clienteId])], ['Proceso N° '.$this->caso->id]],
            $this->cliente !== null => [['Gastos judiciales'], ['Ver gastos', static::getUrl(['vista' => 'cliente'])], ['Cliente ID '.$this->cliente->numero]],
            default => [['Gastos judiciales'], ['Ver gastos']],
        };
    }

    /** El selector "buscar por" solo en "Por cliente" (General no tiene barra). */
    public function mostrarSelectorBusqueda(): bool
    {
        return $this->vista === 'cliente' && $this->cliente === null;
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
        // Un abogado: solo los gastos de sus casos (ver AlcancePersonal).
        return Cliente::query()->whereIn('id', \App\Support\AlcancePersonal::delCasoDelAbogado(GastoJudicial::query())->select('cliente_id'));
    }

    public function getClienteProperty(): ?Cliente
    {
        return $this->clienteId ? $this->consultaClientes()->find($this->clienteId) : null;
    }

    /** Caso elegido dentro del cliente (?caso=ID): su detalle de gastos. */
    #[Url(as: 'caso')]
    public ?int $casoId = null;

    /** Caso del cliente elegido (null si no es suyo o no se eligió). */
    public function getCasoProperty(): ?\App\Models\Caso
    {
        return $this->cliente && $this->casoId
            ? \App\Support\AlcancePersonal::casosDelAbogado($this->cliente->casos()->withTrashed()->getQuery())->with('delito')->find($this->casoId)
            : null;
    }

    /**
     * Casos del cliente: los mismos que la tabla "Datos del proceso" de su
     * ficha (los no cerrados) más los cerrados que tengan gastos, con sus
     * totales de gastos judiciales.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Caso>
     */
    public function getCasosClienteProperty(): \Illuminate\Support\Collection
    {
        if (! $this->cliente) {
            return collect();
        }

        $suma = fn (string $tipo) => GastoJudicial::query()
            ->selectRaw('coalesce(sum(monto), 0)')
            ->whereColumn('gastos_judiciales.caso_id', 'casos.id')
            ->where('tipo', $tipo);

        return \App\Support\AlcancePersonal::casosDelAbogado($this->cliente->casos()->getQuery())
            ->where(fn ($q) => $q->where('estado', '!=', \App\Enums\EstadoCaso::Cerrado)->orWhereHas('gastos'))
            ->with(['personal', 'delito', 'delitosDenunciados', 'planesPago', 'casosDerivados'])
            ->withCount('gastos as movimientos')
            ->addSelect(['ingresos' => $suma('caja_chica'), 'gastos_total' => $suma('gasto')])
            ->orderByDesc('id')
            ->get();
    }

    /** @return \Illuminate\Support\Collection<int, GastoJudicial> */
    public function getMovimientosCasoProperty(): \Illuminate\Support\Collection
    {
        return $this->caso
            ? GastoJudicial::query()->where('caso_id', $this->caso->id)->with('personal')->orderByDesc('fecha')->orderByDesc('id')->get()
            : collect();
    }

    public function urlDetalleCaso(int $casoId): string
    {
        return static::getUrl(['vista' => 'cliente', 'cliente' => $this->clienteId, 'caso' => $casoId]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.admin.gastos.opciones-ver')->visible(fn () => $this->cliente === null),
            // Cliente elegido: sus casos con sus gastos; con un caso, el detalle.
            View::make('filament.admin.gastos.casos-cliente')->visible(fn () => $this->cliente !== null && $this->caso === null),
            View::make('filament.admin.gastos.detalle-caso')->visible(fn () => $this->caso !== null),
            EmbeddedTable::make()->visible(fn () => $this->cliente === null),
        ]);
    }

    public function table(Table $table): Table
    {
        if ($this->vista !== 'general') {
            return parent::table($table)
                ->recordUrl(fn (Cliente $record) => static::getUrl(['vista' => 'cliente', 'cliente' => $record->id]));
        }

        // General: una fila por RESPONSABLE y FECHA (la más reciente primero),
        // con sus totales; "Ver" abre el detalle de cada ingreso y gasto.
        // La clave de la fila es el menor id del grupo (para las acciones).
        return $table
            ->query(\App\Support\AlcancePersonal::delCasoDelAbogado(GastoJudicial::query())
                ->selectRaw("MIN(gastos_judiciales.id) as id, gastos_judiciales.personal_id, gastos_judiciales.fecha,
                    SUM(CASE WHEN gastos_judiciales.tipo = 'gasto' THEN 0 ELSE gastos_judiciales.monto END) as ingresos,
                    SUM(CASE WHEN gastos_judiciales.tipo = 'gasto' THEN gastos_judiciales.monto ELSE 0 END) as gastos")
                ->groupBy('gastos_judiciales.personal_id', 'gastos_judiciales.fecha')
                ->with('personal'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('fecha'))
            ->columns([
                TextColumn::make('fecha')->label('Fecha')->date('d-m-Y'),
                TextColumn::make('personal.nombre_completo')->label('Responsable')->placeholder('Sin responsable'),
                TextColumn::make('ingresos')->label('Ingresos (+)')->formatStateUsing(fn ($state) => self::bs((float) $state))->color('success'),
                TextColumn::make('gastos')->label('Gastos (−)')->formatStateUsing(fn ($state) => self::bs(-(float) $state))->color('danger'),
                TextColumn::make('saldo_dia')
                    ->label('Saldo')
                    ->state(fn (GastoJudicial $r) => (float) $r->ingresos - (float) $r->gastos)
                    ->formatStateUsing(fn ($state) => self::bs((float) $state))
                    ->weight('semibold'),
            ])
            ->recordActions([
                Action::make('verDetalle')
                    ->label('Ver')
                    ->icon('heroicon-o-eye')
                    ->button()
                    ->size('sm')
                    ->color('gray')
                    ->modalHeading(fn (GastoJudicial $record) => 'Ingresos y gastos del '.$record->fecha?->format('d-m-Y').' · '.($record->personal?->nombre_completo ?? 'Sin responsable'))
                    ->modalWidth(\Filament\Support\Enums\Width::SixExtraLarge)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->modalContent(fn (GastoJudicial $record) => view('filament.admin.gastos.detalle-dia', [
                        'movimientos' => self::movimientosDelDia($record),
                    ]))
                    // Imprimir: la misma tabla del detalle, en PDF.
                    ->extraModalFooterActions(fn (GastoJudicial $record): array => [
                        Action::make('imprimirDetalle')
                            ->label('Imprimir')
                            ->icon('heroicon-o-printer')
                            ->action(fn () => response()->streamDownload(
                                fn () => print (Pdf::loadView('pdf.gastos-detalle-dia', [
                                    'movimientos' => self::movimientosDelDia($record),
                                    'fecha' => $record->fecha,
                                    'responsable' => $record->personal?->nombre_completo ?? 'Sin responsable',
                                ])->output()),
                                'gastos-judiciales-'.$record->fecha?->format('Y-m-d').'.pdf'
                            )),
                    ]),
            ])
            ->emptyStateHeading('Sin gastos judiciales registrados');
    }

    /** Ingresos y gastos de un responsable en una fecha (fila de la vista General). */
    protected static function movimientosDelDia(GastoJudicial $record): \Illuminate\Support\Collection
    {
        return \App\Support\AlcancePersonal::delCasoDelAbogado(GastoJudicial::query())
            ->with(['cliente', 'caso'])
            ->whereDate('fecha', $record->fecha)
            ->when($record->personal_id, fn ($q, $id) => $q->where('personal_id', $id), fn ($q) => $q->whereNull('personal_id'))
            ->orderBy('cliente_id')->orderBy('id')
            ->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            // En el detalle de un caso: imprime su tabla de ingresos y gastos (PDF).
            Action::make('imprimirCaso')
                ->label('Imprimir')
                ->icon('heroicon-o-printer')
                ->visible(fn () => $this->caso !== null)
                ->action(fn () => response()->streamDownload(
                    fn () => print (Pdf::loadView('pdf.gastos-detalle-caso', [
                        'cliente' => $this->cliente,
                        'caso' => $this->caso,
                        'movimientos' => $this->movimientosCaso,
                    ])->output()),
                    'gastos-judiciales-proceso-'.$this->caso->id.'.pdf'
                )),
            // En el detalle de un caso: vuelve a los casos del cliente.
            Action::make('volverCasos')
                ->label('Volver a los casos del cliente')
                ->icon('heroicon-m-arrow-uturn-left')
                ->color('gray')
                ->visible(fn () => $this->caso !== null)
                ->url(fn () => static::getUrl(['vista' => 'cliente', 'cliente' => $this->clienteId])),
            Action::make('volverLista')
                ->label('Volver a la lista de clientes')
                ->icon('heroicon-m-arrow-uturn-left')
                ->color('gray')
                ->visible(fn () => $this->cliente !== null && $this->caso === null)
                ->url(fn () => static::getUrl(['vista' => 'cliente'])),
        ];
    }

    // Solo lectura: sin "Editar" (soloLectura() ya lo oculta; esto lo asegura).
    public function editarMovimientoAction(): Action
    {
        return parent::editarMovimientoAction()->visible(false);
    }
}
