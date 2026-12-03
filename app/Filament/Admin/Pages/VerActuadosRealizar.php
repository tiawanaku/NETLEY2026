<?php

namespace App\Filament\Admin\Pages;

use App\Enums\EstadoCaso;
use App\Filament\Admin\Concerns\MigasDeNavegacion;
use App\Filament\Admin\Resources\Casos\CasoResource;
use App\Models\ActuadoCaso;
use App\Models\Caso;
use App\Support\AlcancePersonal;
use Barryvdh\DomPDF\Facade\Pdf;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * Seguimiento › Ver actuados a realizar: todos los actuados pendientes de
 * los casos vigentes, agrupados por instancia (Juzgado…, Fiscalía…, Otros),
 * con el ID y nombre del cliente y el NUREJ. "Imprimir" saca la lista en
 * PDF para salir a hacer los actuados; "Ver" abre Datos judiciales del caso.
 */
class VerActuadosRealizar extends Page
{
    use MigasDeNavegacion;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?string $navigationLabel = 'Ver actuados a realizar';

    protected static \UnitEnum|string|null $navigationGroup = 'Seguimiento';

    protected static ?int $navigationSort = 38;

    protected static ?string $slug = 'seguimiento/actuados-a-realizar';

    protected string $view = 'filament.admin.pages.ver-actuados-realizar';

    /** Filtro opcional: solo hasta esta fecha (incluye los sin fecha). */
    public ?string $hasta = null;

    /** Filas marcadas (ids de actuados): "Imprimir" sale solo con ellas; sin marcar, con todas. */
    public array $seleccionados = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->puede('seguimiento_diario') ?? false;
    }

    public function getTitle(): string
    {
        return 'Lista de actuados a realizar';
    }

    protected function migas(): array
    {
        return [['Seguimiento'], ['Ver actuados a realizar']];
    }

    /**
     * Pendientes agrupados: [título => actuados], Juzgado primero, luego
     * Fiscalía y Otros; dentro, por fecha y hora.
     *
     * @return Collection<string, Collection<int, ActuadoCaso>>
     */
    public function getGruposProperty(): Collection
    {
        $ids = AlcancePersonal::idsRelevantes(auth()->user());
        $orden = array_flip(array_keys(ActuadoCaso::INSTANCIAS));

        return ActuadoCaso::query()
            ->pendientes()
            ->whereHas('caso', fn ($q) => $q->whereNotIn('estado', EstadoCaso::cerrados())
                ->when($ids !== null, fn ($q2) => $q2->whereHas('personal', fn ($q3) => $q3->whereIn('personal.id', $ids))))
            ->when(filled($this->hasta), fn ($q) => $q->where(fn ($q2) => $q2->whereNull('fecha')->orWhereDate('fecha', '<=', $this->hasta)))
            ->with(['caso.cliente', 'personal'])
            // "Pendiente": ya se informó y se marcó Pendiente (hay que volver a hacerlo).
            ->withExists(['informes as informe_pendiente' => fn ($q) => $q->where('pendiente', true)])
            ->orderByRaw('fecha is null')->orderBy('fecha')->orderBy('hora')->orderBy('id')
            ->get()
            ->groupBy(fn (ActuadoCaso $a) => $a->instancia_tipo.'|'.($a->instancia_tipo === 'otros' ? '' : trim((string) $a->instancia)))
            ->sortBy(fn ($lista, string $clave) => ($orden[explode('|', $clave)[0]] ?? 9).'|'.explode('|', $clave)[1])
            ->mapWithKeys(function ($lista, string $clave) {
                [$tipo, $nombre] = explode('|', $clave, 2);
                $etiqueta = mb_strtoupper(ActuadoCaso::INSTANCIAS[$tipo] ?? 'Otros');

                return [$etiqueta.($nombre !== '' ? ': '.$nombre : '') => $lista];
            });
    }

    /** Botón "Marcar todos": todas las filas de la lista. */
    public function marcarTodos(): void
    {
        $this->seleccionados = $this->grupos->flatten(1)->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    /** Botón "Desmarcar todos". */
    public function desmarcarTodos(): void
    {
        $this->seleccionados = [];
    }

    /**
     * Casilla de la cabecera de un grupo (juzgado/fiscalía): si todas sus
     * filas ya están marcadas las desmarca; si no, las marca todas.
     */
    public function alternarGrupo(array $ids): void
    {
        $ids = array_map('strval', $ids);
        $todas = array_diff($ids, $this->seleccionados) === [];

        $this->seleccionados = $todas
            ? array_values(array_diff($this->seleccionados, $ids))
            : array_values(array_unique([...$this->seleccionados, ...$ids]));
    }
    /** Grupos para imprimir: solo las filas marcadas (si hay), sin grupos vacíos. */
    protected function gruposAImprimir(): Collection
    {
        $marcados = array_map('intval', $this->seleccionados);

        if ($marcados === []) {
            return $this->grupos;
        }

        return $this->grupos
            ->map(fn (Collection $lista) => $lista->filter(fn (ActuadoCaso $a) => in_array($a->id, $marcados, true))->values())
            ->filter(fn (Collection $lista) => $lista->isNotEmpty());
    }

    public static function nurej(?Caso $caso): string
    {
        if (! $caso) {
            return '—';
        }

        return $caso->caso_tipo === 'nurej' ? ($caso->caso_detalle ?: '—') : ($caso->caso_texto ?? '—');
    }

    public function urlCaso(ActuadoCaso $actuado): string
    {
        return CasoResource::getUrl('edit', ['record' => $actuado->caso_id]).'?relation=2';
    }

    /**
     * Ver actuados a realizar: solo la lista (e Imprimir). El botón
     * "Registrar informe" de cada actuado va en "Registrar actuados
     * realizados" (InformeSeguimientoDiario, que hereda de esta página).
     */
    public function conRegistro(): bool
    {
        return false;
    }

    /**
     * Actuado pendiente de la lista (respeta el mismo alcance: un abogado
     * solo los de sus casos); null si no está en la lista.
     */
    protected function actuadoDeLista(array $arguments): ?ActuadoCaso
    {
        $id = (int) ($arguments['actuado'] ?? 0);

        return $this->grupos->flatten(1)->first(fn (ActuadoCaso $a) => $a->id === $id);
    }

    /**
     * "Registrar informe" de una fila: ventana con el actuado solicitado
     * arriba y, debajo, el informe que se está llenando.
     */
    public function registrarInformeAction(): Action
    {
        return Action::make('registrarInforme')
            ->visible(fn () => $this->conRegistro())
            ->modalHeading('Registrar informe del actuado')
            // Ancha: la ficha del solicitado y el informe van en una sola fila.
            ->modalWidth(\Filament\Support\Enums\Width::SevenExtraLarge)
            ->schema(fn (array $arguments) => ($a = $this->actuadoDeLista($arguments))
                ? \App\Filament\Admin\Support\SeguimientoProceso::formularioInforme($a->caso, soloUno: true)
                : [])
            ->fillForm(fn (array $arguments) => ($a = $this->actuadoDeLista($arguments))
                ? \App\Filament\Admin\Support\SeguimientoProceso::datosInforme($a->caso, $a->id)
                : [])
            ->modalSubmitActionLabel('Guardar')
            ->modalCancelActionLabel('Cancelar')
            ->action(function (array $data, array $arguments): void {
                $a = $this->actuadoDeLista($arguments);

                if (! $a) {
                    \Filament\Notifications\Notification::make()->title('Ese actuado ya no está pendiente')->warning()->send();

                    return;
                }

                \App\Filament\Admin\Support\SeguimientoProceso::guardarInforme($a->caso, $data);
                // La lista se calculó antes de guardar: se recalcula sin el actuado concluido.
                unset($this->grupos);
                \Filament\Notifications\Notification::make()->title('Informe registrado')->success()->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('imprimir')
                ->label(fn () => count($this->seleccionados) ? 'Imprimir marcados ('.count($this->seleccionados).')' : 'Imprimir')
                ->icon('heroicon-o-printer')
                ->action(fn () => response()->streamDownload(
                    fn () => print (Pdf::loadView('pdf.actuados-a-realizar', [
                        'grupos' => $this->gruposAImprimir(),
                        'fecha' => now(),
                        'hasta' => $this->hasta,
                        'responsable' => auth()->user()?->personal?->nombre_completo ?? auth()->user()?->name,
                    ])->setPaper('letter', 'landscape')->output()),
                    'actuados-a-realizar-'.now()->toDateString().'.pdf'
                )),
        ];
    }
}
