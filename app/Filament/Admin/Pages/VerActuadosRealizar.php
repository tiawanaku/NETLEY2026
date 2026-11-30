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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('imprimir')
                ->label('Imprimir')
                ->icon('heroicon-o-printer')
                ->action(fn () => response()->streamDownload(
                    fn () => print (Pdf::loadView('pdf.actuados-a-realizar', [
                        'grupos' => $this->grupos,
                        'fecha' => now(),
                        'hasta' => $this->hasta,
                        'responsable' => auth()->user()?->personal?->nombre_completo ?? auth()->user()?->name,
                    ])->setPaper('letter', 'landscape')->output()),
                    'actuados-a-realizar-'.now()->toDateString().'.pdf'
                )),
        ];
    }
}
