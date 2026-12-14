<?php

namespace App\Filament\Admin\Resources\Clientes\Tables;

use App\Filament\Admin\Support\IndicadoresCliente;
use App\Filament\Admin\Support\TelefonoColumna;
use App\Models\Cliente;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkAction;
use App\Filament\Admin\Support\Eliminacion;
use Filament\Notifications\Notification;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClientesTable
{
    /**
     * Con $soloCerrados ("Casos cerrados", ListClientesCerrados): solo los
     * clientes con algún caso cerrado; las columnas del caso salen del
     * cerrado más reciente, N° de casos cuenta los cerrados y "Ver" abre la
     * ficha con solo los procesos cerrados (?cerrados=1).
     */
    public static function configure(Table $table, bool $soloCerrados = false): Table
    {
        $relacion = $soloCerrados ? 'ultimoCasoCerrado' : 'ultimoCaso';
        $caso = fn (Cliente $record): ?\App\Models\Caso => $record->{$relacion};

        return $table
            // Búsqueda con el selector "buscar por" (Todos, ID cliente, Nombre, CI,
            // Teléfono, NUREJ, CUD): ver App\Support\BusquedaClientes.
            ->searchable()
            ->searchUsing(fn (\Illuminate\Database\Eloquent\Builder $query, string $search, $livewire) => \App\Support\BusquedaClientes::clientes($query, $search, $livewire->campoBusqueda ?? 'todos'))
            // Abogado(s) y fechas del proceso salen del caso más reciente;
            // los indicadores ($/balanza, ver IndicadoresCliente) miran
            // TODOS los casos abiertos, con sus cuotas ya precargadas para
            // no disparar una consulta por fila.
            // Un abogado: caso más reciente, N° de casos y alertas solo de SUS
            // casos, aunque el cliente tenga otros con otro abogado.
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(["{$relacion}.personal", "{$relacion}.delito", "{$relacion}.delitosDenunciados",
                    'casos' => fn ($casos) => \App\Support\AlcancePersonal::casosDelAbogado($casos->getQuery()), 'casos.planesPago'])
                ->when($soloCerrados, fn (Builder $query) => $query->whereHas('casos', fn (Builder $casos) => \App\Support\AlcancePersonal::casosDelAbogado($casos->where('estado', \App\Enums\EstadoCaso::Cerrado)))))
            ->when($soloCerrados, fn (Table $table) => $table
                ->recordUrl(fn (Cliente $record): string => \App\Filament\Admin\Resources\Clientes\ClienteResource::getUrl('edit', ['record' => $record]).'?cerrados=1&relation=0')
                ->emptyStateHeading('No hay casos cerrados'))
            // Orden pedido. Caso, tipo de proceso, abogado y fechas: del caso
            // más reciente del cliente.
            ->columns([
                TextColumn::make('nro_cliente')
                    ->label('ID cliente')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('nombre_completo')
                    ->label('Nombre')
                    ->searchable(['nombres', 'ap_paterno', 'ap_materno'])
                    ->sortable(['nombres']),
                TextColumn::make('telefono')
                    ->label('Teléfono')
                    ->formatStateUsing(fn (?string $state) => TelefonoColumna::html($state))
                    ->html()
                    ->searchable(),
                TextColumn::make('ciudad')
                    ->label('Ciudad')
                    ->formatStateUsing(fn (?string $state) => filled($state) ? mb_convert_case(trim($state), MB_CASE_TITLE) : null)
                    ->placeholder('—')
                    ->searchable(),
                // "Caso" y "Detalle" de Datos del proceso (NUREJ / CUD / otro).
                TextColumn::make('caso')
                    ->label('Caso')
                    ->state(fn (Cliente $record): ?string => $caso($record)?->caso_texto)
                    ->wrap()
                    ->placeholder('—'),
                // Delito principal y los denunciados, uno debajo del otro.
                TextColumn::make('tipo_proceso')
                    ->label('Tipo de proceso')
                    ->state(fn (Cliente $record): array => $caso($record)?->tiposProceso() ?? [])
                    ->listWithLineBreaks()
                    ->placeholder('—'),
                TextColumn::make('abogados')
                    ->label('Abogado')
                    ->state(fn (Cliente $record): array => $caso($record)?->personal
                        ->map(fn ($personal) => $personal->nombre_completo)
                        ->all() ?? [])
                    ->listWithLineBreaks()
                    ->placeholder('—'),
                TextColumn::make("{$relacion}.fecha_inicio")
                    ->label('Fecha inicio')
                    ->date('d/m/Y')
                    ->placeholder('—'),
                TextColumn::make("{$relacion}.fecha_fin")
                    ->label('Fecha fin')
                    ->date('d/m/Y')
                    ->placeholder('—'),
                TextColumn::make('casos_count')
                    ->label($soloCerrados ? 'N° de casos cerrados' : 'N° de casos')
                    ->counts($soloCerrados
                        ? ['casos' => fn (Builder $casos) => \App\Support\AlcancePersonal::casosDelAbogado($casos->where('estado', \App\Enums\EstadoCaso::Cerrado))]
                        : ['casos' => fn (Builder $casos) => \App\Support\AlcancePersonal::casosDelAbogado($casos)])
                    ->badge()
                    ->sortable(),
                TextColumn::make('indicadores')
                    ->label('Alertas')
                    ->html()
                    ->state(fn (Cliente $record) => IndicadoresCliente::render($record, conPatrocinio: true)),
            ])
            ->defaultSort('id', 'desc')
            // Filtros pedidos: ciudad, abogado y N° de procesos (contados
            // igual que la columna "N° de casos").
            ->filters([
                SelectFilter::make('ciudad')
                    ->label('Ciudad')
                    ->options(fn (): array => \App\Filament\Admin\Resources\Clientes\ClienteResource::getEloquentQuery()
                        ->whereNotNull('ciudad')->where('ciudad', '!=', '')
                        ->distinct()->pluck('ciudad')
                        ->mapWithKeys(fn (string $c) => [mb_strtolower(trim($c)) => mb_convert_case(trim($c), MB_CASE_TITLE)])
                        ->sort()
                        ->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when(filled($data['value'] ?? null),
                        fn (Builder $q) => $q->whereRaw('LOWER(TRIM(clientes.ciudad)) = ?', [$data['value']]))),
                SelectFilter::make('abogado')
                    ->label('Abogado')
                    ->options(fn (): array => \App\Models\Personal::query()
                        ->whereHas('casos', fn (Builder $casos) => \App\Support\AlcancePersonal::casosDelAbogado($casos))
                        ->get()
                        ->sortBy('nombre_completo')
                        ->mapWithKeys(fn ($p) => [$p->id => $p->nombre_completo])
                        ->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when(filled($data['value'] ?? null),
                        fn (Builder $q) => $q->whereHas('casos', fn (Builder $casos) => \App\Support\AlcancePersonal::casosDelAbogado($casos)
                            ->when($soloCerrados, fn (Builder $c) => $c->where('estado', \App\Enums\EstadoCaso::Cerrado))
                            ->whereHas('personal', fn (Builder $p) => $p->whereKey($data['value']))))),
                SelectFilter::make('nro_procesos')
                    ->label($soloCerrados ? 'N° de procesos cerrados' : 'N° de procesos')
                    ->options(['1' => '1', '2' => '2', '3' => '3', '4' => '4 o más'])
                    ->query(function (Builder $query, array $data) use ($soloCerrados): Builder {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }

                        $n = (int) $data['value'];
                        $casos = fn (Builder $c) => \App\Support\AlcancePersonal::casosDelAbogado($c)
                            ->when($soloCerrados, fn (Builder $c) => $c->where('estado', \App\Enums\EstadoCaso::Cerrado));

                        return $query->whereHas('casos', $casos, $n >= 4 ? '>=' : '=', $n);
                    }),
            ])
            ->modifyUngroupedRecordActionsUsing(fn ($action) => $action->button())
            ->recordActions([
                // En "Casos cerrados": "Ver" abre la ficha con solo los procesos cerrados.
                \Filament\Actions\Action::make('verCerrados')
                    ->label('Ver')
                    ->icon('heroicon-o-eye')
                    ->visible($soloCerrados)
                    ->url(fn (Cliente $record): string => \App\Filament\Admin\Resources\Clientes\ClienteResource::getUrl('edit', ['record' => $record]).'?cerrados=1&relation=0'),
                EditAction::make()->label('Ver')->icon('heroicon-o-eye')->visible(fn () => ! $soloCerrados && auth()->user()?->puede('editar')),
                // Borrado lógico (ver Cliente::booted()): sus casos pasan a
                // "Casos eliminados" y se pueden restaurar desde ahí.
                DeleteAction::make()
                    ->label('Eliminar')
                    ->visible(fn () => ! $soloCerrados && auth()->user()?->puede('eliminar'))
                    ->modalHeading(fn (Cliente $record) => '¿Eliminar al cliente '.$record->nombre_completo.'?')
                    ->modalDescription(fn (Cliente $record) => ($n = $record->casos()->count()) > 0
                        ? 'Sus '.$n.' '.($n === 1 ? 'caso pasa' : 'casos pasan').' a "Casos eliminados", con sus pagos y documentos intactos. Se pueden restaurar desde ahí (el cliente vuelve con el caso).'
                        : 'El cliente sale del listado.')
                    ->modalWidth('lg')
                    ->fillForm(fn (): array => Eliminacion::valoresIniciales())
                    ->schema(Eliminacion::campos())
                    ->using(function (Cliente $record, array $data): bool {
                        Eliminacion::eliminar($record, $data);

                        return true;
                    })
                    ->modalSubmitActionLabel('Eliminar')
                    ->modalCancelActionLabel('Cancelar')
                    ->modalFooterActionsAlignment(Alignment::Start)
                    ->extraModalWindowAttributes(['class' => 'netley-eliminar-personal'])
                    ->successNotificationTitle('Cliente eliminado'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // Misma fecha y justificación para todos los seleccionados.
                    BulkAction::make('eliminarSeleccionados')
                        ->label('Eliminar seleccionados')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->visible(fn () => auth()->user()?->puede('eliminar'))
                        ->modalHeading('¿Eliminar los clientes seleccionados?')
                        ->modalDescription('Sus casos pasan a "Casos eliminados" y se pueden restaurar desde ahí.')
                        ->modalSubmitActionLabel('Eliminar')
                        ->modalCancelActionLabel('Cancelar')
                        ->fillForm(fn (): array => Eliminacion::valoresIniciales())
                        ->schema(Eliminacion::campos())
                        ->action(function ($records, array $data): void {
                            $records->each(fn (Cliente $cliente) => Eliminacion::eliminar($cliente, $data));
                            Notification::make()->title('Clientes eliminados')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }
}
