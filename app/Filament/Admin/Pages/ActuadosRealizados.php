<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Concerns\MigasDeNavegacion;
use App\Filament\Admin\Resources\Casos\CasoResource;
use App\Models\ActuadoCaso;
use App\Support\BusquedaClientes;
use App\Support\BusquedaGenerica;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * Seguimiento › Actuados realizados: los informes registrados (lo que se
 * hizo de cada actuado solicitado, ver ActuadoCaso). Arriba, "Diario"
 * (informes con fecha de hoy) y "Anteriores" (fecha anterior a hoy); la
 * barra de búsqueda con "Buscar en" busca por los datos del cliente / caso
 * o por los del actuado. Como en "Ejecutar actuados": agrupados por
 * instancia (Juzgado…, Fiscalía…, Otros), con casillas por fila y por
 * sección; "Imprimir" saca en PDF las filas marcadas (o todas).
 */
class ActuadosRealizados extends Page implements HasTable
{
    use InteractsWithTable;
    use \App\Filament\Admin\Concerns\BusquedaPorCampo {
        aplicarBusqueda as protected aplicarBusquedaGenerica;
    }
    use MigasDeNavegacion;

    public const VISTAS = ['diario' => 'Diario', 'anteriores' => 'Anteriores'];

    /** Campos del cliente / caso (ver Support\BusquedaClientes). */
    private const CAMPOS_CLIENTE = ['id', 'nombre', 'ci', 'nurej', 'cud'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Actuados realizados';

    protected static \UnitEnum|string|null $navigationGroup = 'Seguimiento';

    protected static ?int $navigationSort = 40; // Seguimiento: Registrar (37), Ejecutar (38), Registrar realizados (39).

    protected static ?string $slug = 'seguimiento/actuados-realizados';

    #[Url]
    public string $vista = 'diario';

    public static function canAccess(): bool
    {
        return auth()->user()?->puede('seguimiento_diario') ?? false;
    }

    public function getTitle(): string
    {
        return 'Actuados realizados';
    }

    protected function migas(): array
    {
        return [['Seguimiento'], ['Actuados realizados']];
    }

    public function mount(): void
    {
        if (! array_key_exists($this->vista, self::VISTAS)) {
            $this->vista = 'diario';
        }
    }

    public function elegirVista(string $vista): void
    {
        $this->vista = array_key_exists($vista, self::VISTAS) ? $vista : 'diario';

        // "Fecha" solo existe en Anteriores.
        if (! array_key_exists($this->campoBusqueda, $this->opcionesBusqueda())) {
            $this->campoBusqueda = 'todos';
        }
        $this->resetPage($this->getTablePaginationPageName());
    }

    /** @return array<string, int> vista => cantidad de informes */
    public function conteos(): array
    {
        return collect(self::VISTAS)->map(fn ($t, string $v) => $this->consulta($v)->count())->all();
    }

    protected function consulta(string $vista): Builder
    {
        $hoy = today()->toDateString();

        return ActuadoCaso::query()
            ->whereNotNull('origen_id')
            ->whereHas('caso')
            // Abogado / procuradora: solo los casos que le tocan (ver AlcancePersonal).
            ->when(\App\Support\AlcancePersonal::idsRelevantes(auth()->user()), fn (Builder $q, array $ids) => $q
                ->whereHas('caso.personal', fn (Builder $p) => $p->whereIn('personal.id', $ids)))
            ->when($vista === 'anteriores',
                fn (Builder $q) => $q->whereDate('fecha', '<', $hoy),
                fn (Builder $q) => $q->whereDate('fecha', $hoy));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.admin.pages.actuados-realizados-vistas'),
            EmbeddedTable::make(),
        ]);
    }

    /** "Buscar en": datos del cliente / caso y del actuado (y la fecha en Anteriores). */
    public function camposBusqueda(): array
    {
        return [
            ...($this->vista === 'anteriores' ? ['fecha' => ['Fecha', []]] : []),
            'id' => ['ID cliente', []],
            'nombre' => ['Nombre', []],
            'ci' => ['CI', []],
            'nurej' => ['NUREJ', []],
            'cud' => ['CUD', []],
            'actuado' => ['Actuado', ['tipo']],
            'detalle' => ['Detalle', ['detalle']],
            'instancia' => ['Instancia', ['instancia']],
            'responsable' => ['Responsable', ['personal.nombres', 'personal.ap_paterno', 'personal.ap_materno']],
        ];
    }

    public function aplicarBusqueda(Builder $query, string $texto): Builder
    {
        $campo = $this->campoBusqueda;

        if (trim($texto) === '') {
            return $query;
        }

        if ($campo === 'fecha') {
            return $this->porFecha($query, $texto);
        }

        if (in_array($campo, self::CAMPOS_CLIENTE, true)) {
            return $query->whereHas('caso', fn (Builder $c) => BusquedaClientes::casos($c, $texto, $campo));
        }

        if ($campo !== 'todos') {
            return $this->aplicarBusquedaGenerica($query, $texto);
        }

        // Todos: cliente / caso o los datos del actuado.
        $propios = array_diff_key($this->camposBusqueda(), array_flip([...self::CAMPOS_CLIENTE, 'fecha']));
        // En "todos", solo si se escribió como fecha (con / o -): un número suelto es ID o N° de caso.
        $conFecha = $this->vista === 'anteriores' && str_contains(strtr($texto, '-.', '//'), '/') && self::textoFecha($texto) !== null;

        return $query->where(fn (Builder $w) => $w
            ->whereHas('caso', fn (Builder $c) => BusquedaClientes::casos($c, $texto, 'todos'))
            ->orWhere(fn (Builder $p) => BusquedaGenerica::aplicar($p, $texto, null, $propios))
            ->when($conFecha, fn (Builder $f) => $f->orWhere(fn (Builder $x) => $this->porFecha($x, $texto))));
    }

    /**
     * Fecha escrita como se ve en la tabla, completa o en parte: "04/12/2026",
     * "4-12-2026", "04/12", "12/2026" o "2026-12-04". Null si no parece fecha.
     */
    protected static function textoFecha(string $texto): ?string
    {
        $texto = trim($texto);

        // Año primero (2026-12-04): se da vuelta a día/mes/año.
        if (preg_match('/^(\d{4})[\/\-.](\d{1,2})(?:[\/\-.](\d{1,2}))?$/', $texto, $m)) {
            return (isset($m[3]) ? sprintf('%02d/', $m[3]) : '').sprintf('%02d/%s', $m[2], $m[1]);
        }

        if (! preg_match('/^\d{1,4}(?:[\/\-.]\d{1,4}){0,2}$/', $texto)) {
            return null;
        }

        $partes = preg_split('/[\/\-.]/', $texto);

        // Día y mes de un dígito como en la tabla (4 → 04); el año se deja.
        return implode('/', array_map(fn (string $p) => strlen($p) === 1 ? '0'.$p : $p, $partes));
    }

    protected function porFecha(Builder $query, string $texto): Builder
    {
        $fecha = self::textoFecha($texto);

        return $fecha === null
            ? $query->whereRaw('1 = 0')
            : $query->whereRaw("DATE_FORMAT(fecha, '%d/%m/%Y') like ?", ['%'.$fecha.'%']);
    }

    /** Clave de la sección: tipo de instancia y, salvo en "Otros", su nombre. */
    public static function claveGrupo(ActuadoCaso $a): string
    {
        return $a->instancia_tipo.'|'.($a->instancia_tipo === 'otros' ? '' : trim((string) $a->instancia));
    }

    /** "JUZGADO: Juzgado Público…", "FISCALÍA: …" u "OTROS" (como en Ejecutar actuados). */
    public static function tituloGrupo(string $clave): string
    {
        [$tipo, $nombre] = array_pad(explode('|', $clave, 2), 2, '');

        return mb_strtoupper(ActuadoCaso::INSTANCIAS[$tipo] ?? 'Otros').($nombre !== '' ? ': '.$nombre : '');
    }

    protected static function grupoInstancia(): Group
    {
        return Group::make('instancia')
            ->label('Instancia')
            ->titlePrefixedWithLabel(false)
            ->getKeyFromRecordUsing(fn (ActuadoCaso $a): string => self::claveGrupo($a))
            ->getTitleFromRecordUsing(fn (ActuadoCaso $a): string => self::tituloGrupo(self::claveGrupo($a)))
            // Juzgado primero, luego Fiscalía y Otros; dentro, por nombre de la instancia.
            ->orderQueryUsing(fn (Builder $query) => $query
                ->orderByRaw("FIELD(instancia_tipo, 'juzgado', 'fiscalia', 'otros')")
                ->orderByRaw("CASE WHEN instancia_tipo = 'otros' THEN '' ELSE TRIM(instancia) END"))
            // Casilla de la sección: marca solo las filas de esa sección.
            ->scopeQueryByKeyUsing(function (Builder $query, string $key) {
                [$tipo, $nombre] = array_pad(explode('|', $key, 2), 2, '');

                return $query->where('instancia_tipo', $tipo)
                    ->when($tipo !== 'otros', fn (Builder $q) => $q->whereRaw('TRIM(instancia) = ?', [$nombre]));
            });
    }

    /** PDF con los actuados indicados, agrupados por sección. */
    protected function imprimir(Collection $actuados)
    {
        $grupos = $actuados
            ->sortBy(fn (ActuadoCaso $a) => (array_search($a->instancia_tipo, array_keys(ActuadoCaso::INSTANCIAS), true) ?: 0).'|'.self::claveGrupo($a))
            ->groupBy(fn (ActuadoCaso $a) => self::tituloGrupo(self::claveGrupo($a)))
            ->map(fn (Collection $lista) => $lista->sortByDesc(fn (ActuadoCaso $a) => ($a->fecha?->format('Y-m-d') ?? '').' '.$a->hora.' '.str_pad((string) $a->id, 10, '0', STR_PAD_LEFT))->values());

        return response()->streamDownload(
            fn () => print (Pdf::loadView('pdf.actuados-a-realizar', [
                'titulo' => 'LISTA DE ACTUADOS REALIZADOS',
                'vacio' => 'No hay actuados realizados.',
                'grupos' => $grupos,
                'fecha' => now(),
                'hasta' => null,
                'responsable' => auth()->user()?->personal?->nombre_completo ?? auth()->user()?->name,
            ])->setPaper('letter', 'landscape')->output()),
            'actuados-realizados-'.now()->toDateString().'.pdf'
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            // Sin marcar: imprime todo lo que muestra la tabla (vista y búsqueda actuales).
            Action::make('imprimir')
                ->label('Imprimir')
                ->icon('heroicon-o-printer')
                ->action(fn () => $this->imprimir(
                    $this->getFilteredSortedTableQuery()->with(['caso.cliente', 'personal'])->get()
                )),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->consulta($this->vista)->with(['caso.cliente', 'personal', 'origen']))
            ->groups([self::grupoInstancia()])
            ->defaultGroup(self::grupoInstancia())
            ->groupingSettingsHidden()
            // En el resto del panel la selección está apagada (AppServiceProvider).
            ->selectable()
            ->toolbarActions([
                BulkAction::make('imprimirMarcados')
                    ->label('Imprimir marcados')
                    ->icon('heroicon-o-printer')
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (EloquentCollection $records) => $this->imprimir($records->load(['caso.cliente', 'personal']))),
            ])
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search) => $this->aplicarBusqueda($query, $search))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('fecha')->orderByDesc('hora')->orderByDesc('id'))
            ->recordUrl(fn (ActuadoCaso $a) => CasoResource::getUrl('edit', ['record' => $a->caso_id]).'?relation=2')
            ->columns([
                TextColumn::make('fecha')->label('Fecha')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('hora_corta')->label('Hora')->placeholder('—'),
                TextColumn::make('caso.cliente.nro_cliente')->label('ID cliente')->placeholder('—'),
                TextColumn::make('caso.cliente.nombre_completo')->label('Nombre')->wrap()->placeholder('—')
                    ->description(fn (ActuadoCaso $a) => 'Caso N° '.$a->caso_id),
                TextColumn::make('instancia')->label('Instancia')->wrap()->limit(60)->placeholder('—'),
                TextColumn::make('tipo')->label('Actuado')->wrap()->placeholder('—'),
                TextColumn::make('detalle')->label('Detalle')->wrap()->placeholder('—')
                    ->description(fn (ActuadoCaso $a) => $a->origen?->detalle ? 'Solicitado: '.$a->origen->detalle : null),
                TextColumn::make('personal.nombre_completo')->label('Responsable')->wrap()->placeholder('—'),
                TextColumn::make('pendiente')->label('Pendiente')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Sí' : 'No')
                    ->color(fn ($state) => $state ? 'danger' : 'gray'),
            ])
            ->recordActions([
                Action::make('ver')
                    ->label('Ver')
                    ->icon('heroicon-o-eye')
                    ->url(fn (ActuadoCaso $a) => CasoResource::getUrl('edit', ['record' => $a->caso_id]).'?relation=2'),
            ])
            ->emptyStateHeading($this->vista === 'anteriores' ? 'No hay actuados realizados anteriores' : 'Hoy no se registraron actuados realizados')
            ->emptyStateDescription('Aquí aparecen los informes registrados en "Registrar actuados realizados".');
    }
}
