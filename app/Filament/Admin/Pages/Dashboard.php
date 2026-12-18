<?php

namespace App\Filament\Admin\Pages;

use App\Enums\EstadoCaso;
use App\Enums\EstadoConsulta;
use App\Enums\EstadoCuota;
use App\Filament\Admin\Resources\Casos\CasoResource;
use App\Filament\Admin\Resources\Clientes\ClienteResource;
use App\Filament\Admin\Support\IndicadoresCliente;
use App\Models\ActuadoCaso;
use App\Models\Caso;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\PlanPago;
use App\Support\AlcancePersonal;
use App\Support\BusquedaClientes;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Escritorio: nueve tarjetas que funcionan como botones (Agenda del año,
 * Clientes agendados, Clientes ejecutivos, Casos pendientes, Pagos
 * pendientes, Pagos por cobrar, Datos financieros no registrados, Documentos faltantes,
 * Requerimientos de hoy). Cada una con su detalle: por materia, vencidos /
 * por vencer, o una línea por abogado (EA = personal 1, Ernesto Arancibia,
 * y los que tengan rol Abogado en el sistema). Debajo
 * una sola lista: por defecto los clientes ejecutivos; al pulsar una
 * tarjeta, lo de esa tarjeta (pulsarla otra vez vuelve a los clientes).
 *
 * Administración ve todo; un abogado (o una procuradora, con sus abogados)
 * solo lo suyo — ver AlcancePersonal::idsRelevantes().
 */
class Dashboard extends BaseDashboard implements HasTable
{
    use \App\Filament\Admin\Concerns\BusquedaPorCampo;
    use InteractsWithTable;

    /** clientes | agendados | casos | pagos | por_cobrar | financieros | documentos | requerimientos | agenda */
    #[Url(as: 'ver')]
    public string $panel = 'clientes';

    /** Detalle de cada tarjeta (al elegirla): filtra la lista de abajo. ?filtro=clave */
    #[Url(as: 'filtro')]
    public ?string $filtro = null;

    /** [clave => [texto, tono, explicación]] — tono: peligro | aviso | normal */
    public const DETALLES = [
        'casos' => ['vencidos' => ['Vencidos', 'peligro', 'Fecha fin ya pasada'], 'por_vencer' => ['Por vencer', 'aviso', 'Fecha fin en los próximos 15 días']],
        'pagos' => ['vencidos' => ['Vencidos', 'peligro', 'Cuotas atrasadas'], 'por_vencer' => ['Por vencer', 'aviso', 'Cuotas que vencen hoy o en los próximos 7 días']],
    ];

    /** Cuadritos de "Casos cerrados": filtro => resultado del informe de cierre. */
    public const RESULTADOS_CIERRE = ['ganados' => 'se_gano_proceso', 'perdidos' => 'se_perdio_proceso', 'conciliados' => 'transaccion', 'abandonados' => 'abandono'];

    /** En este orden se muestran (el título de 'agenda' lleva el año en curso, ver paneles()). */
    public const PANELES = [
        'agenda' => ['Agenda', 'heroicon-o-clock', 'Citas de hoy'],
        'agendados' => ['Clientes agendados', 'heroicon-o-calendar-days', 'Consultas con cita agendada para hoy'],
        'clientes' => ['Clientes ejecutivos', 'heroicon-o-user-group', 'Clientes con casos activos'],
        'casos' => ['Casos pendientes', 'heroicon-o-briefcase', 'Casos activos'],
        'pagos' => ['Pagos pendientes', 'heroicon-o-banknotes', 'Cuotas atrasadas y que vencen en los próximos 7 días'],
        'por_cobrar' => ['Pagos por cobrar', 'heroicon-o-exclamation-circle', 'Casos cerrados que quedaron con saldo sin cobrar'],
        'financieros' => ['Datos financieros no registrados', 'heroicon-o-calculator', 'Casos activos sin datos financieros de la contraparte'],
        'documentos' => ['Documentos faltantes', 'heroicon-o-document-arrow-up', 'Casos con documentos por subir'],
        'requerimientos' => ['Requerimientos de hoy', 'heroicon-o-clipboard-document-check', 'Actuados a realizar hoy'],
    ];

    /** Tarjetas con una línea por abogado en su detalle. */
    public const POR_ABOGADO = ['agenda', 'agendados', 'por_cobrar', 'financieros', 'documentos', 'requerimientos'];

    /** EA: Ernesto Arancibia (personal 1), primera línea de Clientes agendados ("Ernesto Arancibia"). */
    public const PERSONAL_EA = 1;

    public function getTitle(): string
    {
        return 'Escritorio';
    }

    /** El Abogado no ve la tarjeta "Clientes ejecutivos": su lista inicial es Casos. */
    protected function esAbogado(): bool
    {
        return (bool) auth()->user()?->hasRole(\App\Enums\Rol::Abogado);
    }

    /** Tarjetas visibles para el usuario. */
    public function paneles(): array
    {
        $paneles = self::PANELES;
        $paneles['agenda'][0] = 'Agenda '.today()->year;

        // Procuradora: solo Agenda y Requerimientos de hoy (actuados), sin
        // consultas, clientes ejecutivos ni pagos.
        if (\App\Support\AlcancePersonal::procuradora()) {
            return array_intersect_key($paneles, ['agenda' => true, 'requerimientos' => true]);
        }

        return $this->esAbogado() ? array_diff_key($paneles, ['clientes' => true]) : $paneles;
    }

    /**
     * Abogados de las líneas por abogado: el personal con rol Abogado (los
     * que se registren en el sistema); un abogado / procuradora solo ve los
     * suyos. [id => "Dra. Sandra Ticona"]
     *
     * @return array<int, string>
     */
    public function abogados(): array
    {
        $ids = $this->ids();

        return \App\Models\Personal::query()
            ->where('rol', \App\Enums\Rol::Abogado)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('nombres')
            ->get(['id', 'nombres', 'ap_paterno', 'genero'])
            ->mapWithKeys(fn ($p) => [(int) $p->id => self::nombreCorto($p)])
            ->all();
    }

    /** "Dra. Sandra Ticona": título según género, primer nombre y apellido paterno. */
    public static function nombreCorto(\App\Models\Personal $p): string
    {
        $titulo = $p->genero === 'Femenino' ? 'Dra.' : 'Dr.';
        $nombre = mb_convert_case(mb_strtolower(trim(strtok((string) $p->nombres, ' ') ?: '')), MB_CASE_TITLE);
        $apellido = mb_convert_case(mb_strtolower(trim((string) $p->ap_paterno)), MB_CASE_TITLE);

        return trim($titulo.' '.$nombre.' '.$apellido);
    }

    /** Id de personal de una línea "p12" del detalle; null si no es una línea por abogado. */
    protected static function personalDeFiltro(?string $filtro): ?int
    {
        return preg_match('/^p(\d+)$/', (string) $filtro, $m) ? (int) $m[1] : null;
    }

    /** Lista que se muestra sin tarjeta elegida. */
    public function panelInicial(): string
    {
        if (\App\Support\AlcancePersonal::procuradora()) {
            return 'requerimientos';
        }

        return $this->esAbogado() ? 'casos' : 'clientes';
    }

    public function mount(): void
    {
        if (! array_key_exists($this->panel, $this->paneles()) && $this->panel !== 'cerrados') {
            $this->panel = $this->panelInicial();
            $this->filtro = null;
        }
    }

    /** Clase propia del Escritorio (estilos del buscador de la lista). */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'netley-escritorio'];
    }

    public function getWidgets(): array
    {
        return [];
    }

    /** Pulsar una tarjeta: la abre; pulsarla otra vez vuelve a los clientes ejecutivos. */
    /** Pulsar un detalle: filtra la lista; pulsarlo otra vez lo quita. */
    public function elegirFiltro(string $panel, string $filtro): void
    {
        if (! array_key_exists($panel, $this->paneles()) && $panel !== 'cerrados') {
            return;
        }

        if (! isset($this->detalles($panel)[$filtro]) && ! ($panel === 'cerrados' && isset(self::RESULTADOS_CIERRE[$filtro]))) {
            return;
        }

        $filtro = $this->panel === $panel && $this->filtro === $filtro ? null : $filtro;
        $this->redirect(static::getUrl(array_filter(['ver' => $panel, 'filtro' => $filtro])), navigate: true);
    }

    public function elegir(string $panel): void
    {
        $inicial = $this->panelInicial();
        $this->panel = $this->panel === $panel || ! (array_key_exists($panel, $this->paneles()) || $panel === 'cerrados') ? $inicial : $panel;
        // La tabla cambia de registros y columnas: se rearma desde cero.
        $this->redirect(static::getUrl($this->panel === $inicial ? [] : ['ver' => $this->panel]), navigate: true);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.admin.pages.escritorio-tarjetas'),
            EmbeddedTable::make(),
        ]);
    }

    /* ---------- Alcance: administración todo, abogado lo suyo ---------- */

    /** @return array<int, int>|null */
    protected function ids(): ?array
    {
        return AlcancePersonal::idsRelevantes(auth()->user());
    }

    protected function casosActivos(): Builder
    {
        $ids = $this->ids();

        return Caso::query()
            ->whereNotIn('estado', EstadoCaso::cerrados())
            ->when($ids !== null, fn ($q) => $q->whereHas('personal', fn ($q2) => $q2->whereIn('personal.id', $ids)));
    }

    protected function citas(): Builder
    {
        $ids = $this->ids();

        return Cita::query()
            ->where('anulada', false)
            ->when($ids !== null, fn ($q) => $q->whereHas('personal', fn ($q2) => $q2->whereIn('personal.id', $ids)));
    }

    /* ---------- Consultas de cada tarjeta ---------- */

    protected function consulta(string $panel): Builder
    {
        $ids = $this->ids();

        return match ($panel) {
            'agendados' => $this->citas()
                ->whereNotNull('consulta_id')
                ->whereDate('fecha', today())
                ->whereHas('consulta', fn ($q) => $q->where('estado', EstadoConsulta::Agendado)),
            'casos' => $this->casosActivos(),
            'cerrados' => Caso::query()
                ->whereIn('estado', EstadoCaso::cerrados())
                ->when($ids !== null, fn ($q) => $q->whereHas('personal', fn ($q2) => $q2->whereIn('personal.id', $ids))),
            'pagos' => PlanPago::query()
                ->where('estado', EstadoCuota::Pendiente)
                ->whereDate('fecha', '<=', today()->addDays(7))
                ->whereHas('caso', fn ($q) => $q->whereNotIn('estado', EstadoCaso::cerrados())
                    ->when($ids !== null, fn ($q2) => $q2->whereHas('personal', fn ($q3) => $q3->whereIn('personal.id', $ids)))),
            'documentos' => $this->casosActivos()->where('documentos_pendientes', true),
            'financieros' => $this->casosActivos()->sinDatosFinancierosContraparte(),
            // Igual que Pagos › Saldos por cobrar.
            'por_cobrar' => \App\Models\InformeCierreCaso::query()
                ->whereIn('resultado', \App\Filament\Admin\Resources\Casos\Schemas\CierreCasoSchema::CON_PERDIDA)
                ->where('perdida', '>', 0)
                ->whereHas('caso')
                ->when($ids !== null, fn ($q) => $q->whereHas('caso.personal', fn ($p) => $p->whereIn('personal.id', $ids))),
            'requerimientos' => $this->requerimientos()->whereDate('fecha', today()),
            'agenda' => $this->citas()->whereDate('fecha', today()),
            default => Cliente::query()->whereHas('casos', fn ($q) => $q->whereNotIn('estado', EstadoCaso::cerrados())
                ->when($ids !== null, fn ($q2) => $q2->whereHas('personal', fn ($q3) => $q3->whereIn('personal.id', $ids)))),
        };
    }

    /** Actuados pendientes de casos activos (del abogado), de cualquier fecha. */
    protected function requerimientos(): Builder
    {
        $ids = $this->ids();

        return ActuadoCaso::query()
            ->pendientes()
            ->whereHas('caso', fn ($q) => $q->whereNotIn('estado', EstadoCaso::cerrados())
                ->when($ids !== null, fn ($q2) => $q2->whereHas('personal', fn ($q3) => $q3->whereIn('personal.id', $ids))));
    }

    /** Consulta de la tarjeta con su detalle aplicado (null: toda la tarjeta). */
    public function consultaFiltrada(string $panel, ?string $filtro): Builder
    {
        $hoy = today()->toDateString();
        $en15 = today()->addDays(15)->toDateString();

        $q = $this->consulta($panel);

        // Clientes ejecutivos por materia legal: los que tienen un caso activo de esa materia.
        if ($panel === 'clientes' && filled($filtro)) {
            $ids = $this->ids();

            return $q->whereHas('casos', fn ($c) => $c->whereNotIn('estado', EstadoCaso::cerrados())
                ->when($filtro === 'otros', fn ($x) => $x->whereNull('especialidad'), fn ($x) => $x->where('especialidad', $filtro))
                ->when($ids !== null, fn ($x) => $x->whereHas('personal', fn ($p) => $p->whereIn('personal.id', $ids))));
        }

        // "Mi agenda": citas de hoy de quien ingresó.
        if ($panel === 'agenda' && $filtro === 'mi') {
            $yo = (int) auth()->user()?->personal?->id;

            return $q->whereHas('personal', fn ($p) => $p->where('personal.id', $yo));
        }

        // Línea por abogado (p{id}): lo de ese abogado.
        if (($personalId = self::personalDeFiltro($filtro)) !== null) {
            $dePersonal = fn ($p) => $p->where('personal.id', $personalId);

            return match ($panel) {
                'agenda', 'agendados', 'financieros', 'documentos' => $q->whereHas('personal', $dePersonal),
                'por_cobrar', 'requerimientos' => $q->whereHas('caso.personal', $dePersonal),
                default => $q,
            };
        }

        if ($panel === 'cerrados' && isset(self::RESULTADOS_CIERRE[$filtro])) {
            return $q->whereHas('informeCierre', fn ($i) => $i->where('resultado', self::RESULTADOS_CIERRE[$filtro]));
        }

        return match ($panel.'.'.$filtro) {
            'casos.vencidos' => $q->whereNotNull('fecha_fin')->whereDate('fecha_fin', '<', $hoy),
            'casos.por_vencer' => $q->whereBetween('fecha_fin', [$hoy, $en15]),
            'pagos.vencidos' => $q->whereDate('fecha', '<', $hoy),
            'pagos.por_vencer' => $q->whereDate('fecha', '>=', $hoy),
            default => $q,
        };
    }

    /**
     * Detalle de una tarjeta: [clave => [texto, tono, explicación]]. En
     * Clientes ejecutivos, una línea por materia legal (Otros: materia
     * escrita a mano, solo si hay).
     */
    public function detalles(string $panel): array
    {
        if (in_array($panel, self::POR_ABOGADO, true)) {
            $lineas = [];

            if ($panel === 'agenda' && auth()->user()?->personal) {
                $lineas['mi'] = ['Mi agenda', 'normal', 'Mis citas de hoy'];
            }

            // Primera línea de Clientes agendados: EA, "Ernesto Arancibia" (sin "Dr.", a pedido).
            if ($panel === 'agendados' && $this->ids() === null && ($ea = \App\Models\Personal::find(self::PERSONAL_EA))) {
                $nombreEa = trim(preg_replace('/^Dra?\.\s*/u', '', self::nombreCorto($ea)));
                $lineas['p'.self::PERSONAL_EA] = [$nombreEa, 'normal', $nombreEa];
            }

            foreach ($this->abogados() as $id => $nombre) {
                $lineas['p'.$id] ??= [$nombre, 'normal', $nombre];
            }

            return $lineas;
        }

        if ($panel !== 'clientes') {
            return self::DETALLES[$panel] ?? [];
        }

        $materias = collect(\App\Enums\Especialidad::cases())
            ->mapWithKeys(fn ($e) => [$e->value => [$e->getLabel(), 'normal', 'Clientes con casos activos de '.$e->getLabel()]])
            ->all();

        if ($this->consultaFiltrada('clientes', 'otros')->exists()) {
            $materias['otros'] = ['Otros', 'normal', 'Clientes con casos activos de otra materia'];
        }

        return $materias;
    }

    /** Números del detalle de una tarjeta. @return array<string, int> */
    public function conteosDetalle(string $panel): array
    {
        return collect($this->detalles($panel))
            ->map(fn ($d, string $clave) => $this->consultaFiltrada($panel, $clave)->count())
            ->all();
    }

    /** Número de cada tarjeta. @return array<string, int> */
    public function conteos(): array
    {
        return collect(array_keys($this->paneles()))->mapWithKeys(fn ($p) => [$p => $this->consulta($p)->count()])->all();
    }

    /**
     * Tarjeta "Casos cerrados" (junto a la bienvenida): total y, según el
     * resultado del informe de cierre, ganados, perdidos, conciliados
     * (transacción / acuerdo) y abandonados. Mismo alcance que el resto.
     *
     * @return array{total: int, ganados: int, perdidos: int, conciliados: int, abandonados: int}
     */
    public function cerrados(): array
    {
        $ids = $this->ids();

        $resultados = Caso::query()
            ->whereIn('estado', EstadoCaso::cerrados())
            ->when($ids !== null, fn ($q) => $q->whereHas('personal', fn ($q2) => $q2->whereIn('personal.id', $ids)))
            ->with('informeCierre')
            ->get(['id'])
            ->map(fn (Caso $c) => $c->informeCierre?->resultado);

        return [
            'total' => $resultados->count(),
            'ganados' => $resultados->filter(fn ($r) => $r === 'se_gano_proceso')->count(),
            'perdidos' => $resultados->filter(fn ($r) => $r === 'se_perdio_proceso')->count(),
            'conciliados' => $resultados->filter(fn ($r) => $r === 'transaccion')->count(),
            'abandonados' => $resultados->filter(fn ($r) => $r === 'abandono')->count(),
        ];
    }

    /* ---------- La lista de abajo ---------- */

    /*
     * Buscador: el mismo del sistema (BusquedaPorCampo), con el selector
     * "Buscar en: todos / ID cliente / Nombre / CI / Teléfono / NUREJ / CUD"
     * al lado (ver Support\BusquedaClientes). En Agendados (consultas, aún
     * sin cliente) los campos son Nombre y Teléfono de la consulta.
     */

    /** @return array<string, array{0: string, 1: array<int, string>}> */
    public function camposBusqueda(): array
    {
        return $this->panel === 'agendados'
            ? [
                'nombre' => ['Nombre', ['consulta.nombres', 'consulta.ap_paterno', 'consulta.ap_materno']],
                'telefono' => ['Teléfono', ['#consulta.telefono', '#consulta.whatsapp']],
            ]
            : [];
    }

    /** Aplica el texto y el campo elegido a la lista de la tarjeta actual. */
    protected function buscar(Builder $query, string $search): Builder
    {
        $campo = $this->campoBusqueda;
        // En "todos", un número también puede ser el N° de caso.
        $nroCaso = $campo === 'todos' && preg_match('/^(?:n[°º]?|#)?\s*(\d+)$/iu', trim($search), $m) ? (int) $m[1] : null;
        $casos = fn (Builder $c) => BusquedaClientes::casos($c, $search, $campo);

        return match ($this->panel) {
            'agendados' => $this->aplicarBusqueda($query, $search),
            'casos', 'documentos', 'financieros', 'cerrados' => $query->where(fn (Builder $w) => $casos($w)->when($nroCaso, fn ($x) => $x->orWhere('casos.id', $nroCaso))),
            'pagos', 'requerimientos', 'por_cobrar' => $query->where(fn (Builder $w) => $w->whereHas('caso', $casos)->when($nroCaso, fn ($x) => $x->orWhere('caso_id', $nroCaso))),
            // Citas de clientes ejecutivos (por el caso) o de consultas (por nombre / teléfono).
            'agenda' => $query->where(fn (Builder $w) => $w->whereHas('caso', $casos)
                ->when(in_array($campo, ['todos', 'nombre', 'telefono'], true), fn ($x) => $x->orWhereHas('consulta', fn (Builder $c) => \App\Support\BusquedaGenerica::aplicar($c, $search, $campo === 'todos' ? null : $campo, [
                    'nombre' => ['Nombre', ['nombres', 'ap_paterno', 'ap_materno']],
                    'telefono' => ['Teléfono', ['#telefono', '#whatsapp']],
                ])))),
            default => BusquedaClientes::clientes($query, $search, $campo),
        };
    }

    /** Botón "Ver" de las listas de casos: abre la ficha del caso (en Documentos faltantes, en su pestaña). */
    protected function botonVerCaso(): Action
    {
        return Action::make('ver')
            ->label('Ver')
            ->icon('heroicon-o-eye')
            ->url(fn (Caso $record): string => CasoResource::getUrl('edit', ['record' => $record]).match ($this->panel) {
                'documentos' => '?relation=1',
                default => '',
            });
    }

    public function table(Table $table): Table
    {
        $clienteNro = fn (?Cliente $c) => $c?->numero;
        $abogados = fn ($registro) => $registro?->personal?->map(fn ($p) => $p->nombre_completo)->implode(', ') ?: '—';

        $table = $table
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25);

        return match ($this->panel) {
            'agendados' => $table
                ->query($this->consultaFiltrada('agendados', $this->filtro)->with(['consulta', 'personal']))
                ->searchable()->searchUsing(fn (Builder $query, string $search) => $this->buscar($query, $search))
                ->defaultSort(fn (Builder $query) => $query->orderBy('fecha')->orderBy('hora'))
                ->recordUrl(fn (Cita $c) => AgendaCalendario::urlCita($c))
                ->columns([
                    TextColumn::make('fecha')->label('Fecha')->date('d/m/Y'),
                    TextColumn::make('hora')->label('Hora')->formatStateUsing(fn ($state, Cita $record) => $record->horario),
                    TextColumn::make('consulta.nombre_completo')->label('Nombre'),
                    TextColumn::make('abogados')->label('Abogado(s)')->state(fn (Cita $c) => $abogados($c)),
                    TextColumn::make('detalle')->label('Nota')->limit(60)->placeholder('—'),
                ])
                ->emptyStateHeading('No hay consultas agendadas'),
            'financieros' => $table
                ->query($this->consultaFiltrada('financieros', $this->filtro)->with(['cliente', 'personal']))
                ->searchable()->searchUsing(fn (Builder $query, string $search) => $this->buscar($query, $search))
                ->defaultSort('id', 'desc')
                ->recordUrl(fn (Caso $c) => CasoResource::getUrl('edit', ['record' => $c]))
                ->columns([
                    TextColumn::make('cliente.nro_cliente')->label('ID cliente'),
                    TextColumn::make('cliente.nombre_completo')->label('Nombre'),
                    TextColumn::make('id')->label('Caso')->formatStateUsing(fn ($state) => 'N° '.$state),
                    TextColumn::make('materia_legal')->label('Materia')->placeholder('—'),
                    TextColumn::make('abogados')->label('Abogado(s)')->state(fn (Caso $c) => $abogados($c)),
                ])
                ->recordActions([$this->botonVerCaso()])
                ->emptyStateHeading('Todos los casos activos tienen datos financieros de la contraparte'),
            'por_cobrar' => $table
                ->query($this->consultaFiltrada('por_cobrar', $this->filtro)->with(['caso.cliente', 'caso.personal']))
                ->searchable()->searchUsing(fn (Builder $query, string $search) => $this->buscar($query, $search))
                ->defaultSort('fecha_cierre', 'desc')
                ->recordUrl(fn (\App\Models\InformeCierreCaso $r) => SaldosPorCobrar::urlPagos($r))
                ->columns([
                    TextColumn::make('caso.cliente.nro_cliente')->label('ID cliente'),
                    TextColumn::make('caso.cliente.nombre_completo')->label('Nombre'),
                    TextColumn::make('caso_id')->label('Caso')->formatStateUsing(fn ($state) => 'N° '.$state),
                    TextColumn::make('fecha_cierre')->label('Cerrado el')->date('d/m/Y')->placeholder('—'),
                    TextColumn::make('perdida_netley')->label('Saldo Netley')->color('danger')->weight('bold')
                        ->state(fn (\App\Models\InformeCierreCaso $r) => SaldosPorCobrar::saldoNetley($r))
                        ->formatStateUsing(fn ($state) => SaldosPorCobrar::bs($state)),
                    TextColumn::make('abogado_responsable')->label('Abogado responsable')->wrap()->placeholder('—')
                        ->state(fn (\App\Models\InformeCierreCaso $r) => $r->abogado_responsable
                            ?: ($r->responsable_netley ?: $r->caso?->personal->pluck('nombre_completo')->join(', '))),
                ])
                ->emptyStateHeading('No hay saldos por cobrar'),
            'casos', 'documentos' => $table
                ->query($this->consultaFiltrada($this->panel, $this->filtro)->with(['cliente', 'personal', 'planesPago']))
                ->searchable()->searchUsing(fn (Builder $query, string $search) => $this->buscar($query, $search))
                ->defaultSort('id', 'desc')
                ->recordUrl(fn (Caso $c) => CasoResource::getUrl('edit', ['record' => $c]).($this->panel === 'documentos' ? '?relation=1' : ''))
                ->columns([
                    TextColumn::make('cliente.nro_cliente')->label('ID cliente'),
                    TextColumn::make('cliente.nombre_completo')->label('Nombre'),
                    TextColumn::make('id')->label('Caso')->formatStateUsing(fn ($state) => 'N° '.$state),
                    TextColumn::make('materia_legal')->label('Materia')->placeholder('—'),
                    TextColumn::make('abogados')->label('Abogado(s)')->state(fn (Caso $c) => $abogados($c)),
                    TextColumn::make('fecha_fin')->label('Fecha fin')->date('d/m/Y')->placeholder('—'),
                    TextColumn::make('alerta')->label('Alerta')->html()->state(fn (Caso $c) => IndicadoresCliente::renderCaso($c)),
                ])
                ->recordActions([$this->botonVerCaso()])
                ->emptyStateHeading($this->panel === 'documentos' ? 'No hay documentos faltantes' : 'No hay casos activos'),
            'cerrados' => $table
                ->query($this->consultaFiltrada('cerrados', $this->filtro)->with(['cliente', 'personal', 'informeCierre']))
                ->searchable()->searchUsing(fn (Builder $query, string $search) => $this->buscar($query, $search))
                ->defaultSort('id', 'desc')
                ->recordUrl(fn (Caso $c) => CasoResource::getUrl('edit', ['record' => $c]))
                ->columns([
                    TextColumn::make('cliente.nro_cliente')->label('ID cliente'),
                    TextColumn::make('cliente.nombre_completo')->label('Nombre'),
                    TextColumn::make('id')->label('Caso')->formatStateUsing(fn ($state) => 'N° '.$state),
                    TextColumn::make('materia_legal')->label('Materia')->placeholder('—'),
                    TextColumn::make('abogados')->label('Abogado(s)')->state(fn (Caso $c) => $abogados($c)),
                    TextColumn::make('resultado')->label('Resultado')->badge()->color('gray')
                        ->state(fn (Caso $c) => $c->informeCierre?->resultado_texto)->placeholder('—'),
                    TextColumn::make('cerrado')->label('Cerrado el')
                        ->state(fn (Caso $c) => $c->informeCierre?->created_at?->format('d/m/Y'))->placeholder('—'),
                ])
                ->recordActions([$this->botonVerCaso()])
                ->emptyStateHeading('No hay casos cerrados'),
            'pagos' => $table
                ->query($this->consultaFiltrada('pagos', $this->filtro)->with('caso.cliente'))
                ->searchable()->searchUsing(fn (Builder $query, string $search) => $this->buscar($query, $search))
                ->defaultSort('fecha')
                ->recordUrl(fn (PlanPago $p) => NuevoPago::getUrl(['cliente' => $p->caso?->cliente_id]))
                ->columns([
                    TextColumn::make('fecha')->label('Vence')->date('d/m/Y'),
                    TextColumn::make('situacion')->label('Situación')->badge()
                        ->state(fn (PlanPago $p) => ($d = (int) today()->diffInDays($p->fecha, false)) < 0 ? 'Atrasada '.abs($d).' día(s)' : ($d === 0 ? 'Vence hoy' : 'Vence en '.$d.' día(s)'))
                        ->color(fn (PlanPago $p) => $p->fecha->lt(today()) ? 'danger' : 'warning'),
                    TextColumn::make('caso.cliente.nro_cliente')->label('ID cliente'),
                    TextColumn::make('caso.cliente.nombre_completo')->label('Nombre'),
                    TextColumn::make('caso_id')->label('Caso')->formatStateUsing(fn ($state) => 'N° '.$state),
                    TextColumn::make('numero')->label('Cuota')->formatStateUsing(fn ($state) => 'N° '.$state),
                    TextColumn::make('monto')->label('Monto')->formatStateUsing(fn ($state) => 'Bs. '.number_format((float) $state, 0, ',', '.')),
                ])
                ->emptyStateHeading('No hay cuotas atrasadas ni por vencer'),
            'requerimientos' => $table
                ->query($this->consultaFiltrada('requerimientos', $this->filtro)->with(['caso.cliente', 'personal']))
                ->searchable()->searchUsing(fn (Builder $query, string $search) => $this->buscar($query, $search))
                ->defaultSort(fn (Builder $query) => $query->orderBy('fecha')->orderBy('hora'))
                ->recordUrl(fn (ActuadoCaso $a) => CasoResource::getUrl('edit', ['record' => $a->caso_id]).'?relation=2')
                ->columns([
                    // Atrasados / para mañana: la fecha también importa.
                    TextColumn::make('hora_corta')->label('Hora')->placeholder('—'),
                    TextColumn::make('caso.cliente.nro_cliente')->label('ID cliente'),
                    TextColumn::make('caso.cliente.nombre_completo')->label('Nombre'),
                    TextColumn::make('tipo')->label('Actuado'),
                    TextColumn::make('detalle')->label('Detalle')->wrap()->placeholder('—'),
                    TextColumn::make('instancia')->label('Instancia')->wrap()->placeholder('—'),
                    TextColumn::make('personal.nombre_completo')->label('Responsable')->placeholder('—'),
                ])
                ->emptyStateHeading('No hay requerimientos para hoy'),
            'agenda' => $table
                ->query($this->consultaFiltrada('agenda', $this->filtro)->with(['consulta', 'caso.cliente', 'personal']))
                ->searchable()->searchUsing(fn (Builder $query, string $search) => $this->buscar($query, $search))
                ->defaultSort(fn (Builder $query) => $query->orderBy('fecha')->orderBy('hora'))
                ->recordUrl(fn (Cita $c) => AgendaCalendario::urlCita($c))
                ->columns([
                    TextColumn::make('fecha')->label('Fecha')->date('d/m/Y'),
                    TextColumn::make('hora')->label('Hora')->formatStateUsing(fn ($state, Cita $record) => $record->horario),
                    TextColumn::make('nombre')->label('Nombre')
                        ->state(fn (Cita $c) => $c->caso?->cliente?->nombre_completo ?? $c->consulta?->nombre_completo ?? '—'),
                    TextColumn::make('origen')->label('Tipo')->badge()
                        ->state(fn (Cita $c) => $c->caso_id ? 'Cliente ejecutivo' : 'Consulta')
                        ->color(fn (string $state) => $state === 'Consulta' ? 'gray' : 'info'),
                    TextColumn::make('abogados')->label('Abogado(s)')->state(fn (Cita $c) => $abogados($c)),
                    TextColumn::make('detalle')->label('Nota')->limit(60)->placeholder('—'),
                ])
                ->emptyStateHeading('No hay citas en los próximos 7 días'),
            default => $table
                // Abogado / procuradora: solo sus casos del cliente (activos, abogados y alertas).
                ->query($this->consultaFiltrada('clientes', $this->filtro)->with([
                    'casos' => fn ($q) => $q->when($this->ids() !== null, fn ($q2) => $q2->whereHas('personal', fn ($p) => $p->whereIn('personal.id', $this->ids()))),
                    'casos.planesPago', 'casos.personal',
                ]))
                ->defaultSort('id', 'desc')
                ->recordUrl(fn (Cliente $c) => ClienteResource::getUrl('edit', ['record' => $c]))
                ->searchable()->searchUsing(fn (Builder $query, string $search) => $this->buscar($query, $search))
                ->columns([
                    TextColumn::make('nro_cliente')->label('ID cliente'),
                    TextColumn::make('nombre_completo')->label('Nombre'),
                    TextColumn::make('activos')->label('Casos activos')->badge()
                        ->state(fn (Cliente $c) => $c->casos->filter(fn ($caso) => ! $caso->estado?->esCerrado())->count()),
                    TextColumn::make('abogados')->label('Abogado(s)')
                        ->state(fn (Cliente $c) => $c->casos->filter(fn ($caso) => ! $caso->estado?->esCerrado())->flatMap->personal->unique('id')->map(fn ($p) => $p->nombre_completo)->implode(', ') ?: '—'),
                    TextColumn::make('indicadores')->label('Alertas')->html()->state(fn (Cliente $c) => IndicadoresCliente::render($c)),
                ])
                ->emptyStateHeading('No hay clientes ejecutivos'),
        };
    }
}
