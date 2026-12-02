<?php

namespace App\Filament\Admin\Concerns;

use App\Enums\EstadoCaso;
use App\Filament\Admin\Resources\Casos\CasoResource;
use App\Models\ActuadoCaso;
use App\Models\Caso;
use App\Support\AlcancePersonal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;

/**
 * Lista de casos vigentes de Seguimiento diario e Informe seguimiento
 * diario (mismo alcance que el resto del panel, ver AlcancePersonal):
 * casillas con Marcar / Desmarcar todos, y "Ver" abre el caso en Datos
 * judiciales con el formulario correspondiente ya abierto. Al guardar se
 * vuelve a esta lista para seguir con el próximo cliente.
 */
trait ListaSeguimientoCasos
{
    /** @var array<int, int|string> */
    public array $seleccionados = [];

    /** Cuadro de búsqueda: ID cliente, N° de caso, nombre, apellidos o CI. */
    public string $busqueda = '';

    /** 'realizar' (Seguimiento diario) o 'informe' (Informe seguimiento diario). */
    abstract public function modo(): string;

    /** @return Collection<int, Caso> */
    public function getCasosProperty(): Collection
    {
        $ids = AlcancePersonal::idsRelevantes(auth()->user());
        $hoy = now()->toDateString();

        return Caso::query()
            ->whereNotIn('estado', EstadoCaso::cerrados())
            ->when($ids !== null, fn ($q) => $q->whereHas('personal', fn ($q2) => $q2->whereIn('personal.id', $ids)))
            // Búsqueda. Un número: el ID de cliente EXACTO (va primero) o un
            // CI que empiece así — ya no el N° de caso, que mezclaba clientes
            // (buscar "63" mostraba primero al cliente cuyo CASO es el 63).
            // Con letras: cada palabra en el nombre, apellidos o CI.
            ->when(filled($texto = trim($this->busqueda)), function ($q) use ($texto) {
                if (ctype_digit($texto)) {
                    $q->where(fn ($q2) => $q2
                        ->whereHas('cliente', fn ($c) => $c->where('nro_cliente', (int) $texto))
                        ->orWhereHas('cliente', fn ($c) => $c->where('ci', 'like', $texto.'%')))
                        ->orderByRaw('(select clientes.nro_cliente from clientes where clientes.id = casos.cliente_id) = ? desc', [(int) $texto]);

                    return;
                }

                foreach (preg_split('/\s+/', $texto) as $palabra) {
                    $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $palabra).'%';
                    $q->whereHas('cliente', fn ($c) => $c->where(fn ($c2) => $c2
                        ->where('nombres', 'like', $like)
                        ->orWhere('ap_paterno', 'like', $like)
                        ->orWhere('ap_materno', 'like', $like)
                        ->orWhere('ci', 'like', $like)));
                }
            })
            ->with(['cliente', 'delito'])
            ->withCount([
                'actuados as pendientes_count' => fn ($q) => $q->pendientes(),
                'actuados as vencidos_count' => fn ($q) => $q->pendientes()->whereDate('fecha', '<', $hoy),
                // Informes cargados hoy (filas de "Registrar actuados realizados").
                'actuados as concluidos_hoy_count' => fn ($q) => $q->whereNotNull('origen_id')->whereDate('created_at', $hoy),
                'seguimientos as seguimiento_hoy_count' => fn ($q) => $q->where('tipo_registro', 'seguimiento')->whereDate('fecha_seguimiento', $hoy),
                'seguimientos as informe_hoy_count' => fn ($q) => $q->where('tipo_registro', 'informe')->whereDate('fecha_seguimiento', $hoy),
            ])
            ->orderBy('cliente_id')
            ->orderBy('id')
            ->get();
    }

    public function marcarTodos(): void
    {
        $this->seleccionados = $this->casos->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    public function desmarcarTodos(): void
    {
        $this->seleccionados = [];
    }

    /** "Registrar": Datos judiciales del caso con el formulario abierto. */
    public function urlRegistrar(Caso $caso): string
    {
        return $this->urlVer($caso).'&seguimiento='.$this->modo();
    }

    /** "Ver": Datos judiciales del caso, solo para consultar (sin formulario). */
    public function urlVer(Caso $caso): string
    {
        return CasoResource::getUrl('edit', ['record' => $caso]).'?relation=2';
    }

    public static function tipoProceso(Caso $caso): string
    {
        return $caso->delito?->delito ?? $caso->delito_texto ?? '—';
    }

    /** PDF de los casos marcados (o de todos, si no hay ninguno marcado). */
    protected function imprimir(string $titulo): mixed
    {
        $casos = $this->casos;

        if ($this->seleccionados !== []) {
            $marcados = array_map('intval', $this->seleccionados);
            $casos = $casos->filter(fn (Caso $c) => in_array($c->id, $marcados, true))->values();
        }

        $hoy = now()->toDateString();
        $actuados = ActuadoCaso::query()
            ->whereIn('caso_id', $casos->pluck('id'))
            ->with('personal')
            // Informe: lo realizado hoy y lo que sigue sin informar; a
            // realizar: solo los solicitados pendientes.
            ->where(fn ($q) => $this->modo() === 'informe'
                ? $q->where(fn ($q2) => $q2->whereNull('origen_id')->where('concluido', false))
                    ->orWhere(fn ($q2) => $q2->whereNotNull('origen_id')->whereDate('created_at', $hoy))
                : $q->whereNull('origen_id')->where('concluido', false))
            ->orderByRaw('fecha is null')->orderBy('fecha')->orderBy('hora')->orderBy('id')
            ->get()
            ->groupBy('caso_id');

        return response()->streamDownload(
            fn () => print (Pdf::loadView('pdf.seguimiento-diario', [
                'titulo' => $titulo,
                'modo' => $this->modo(),
                'fecha' => now(),
                'responsable' => auth()->user()?->personal?->nombre_completo ?? auth()->user()?->name,
                'casos' => $casos,
                'actuados' => $actuados,
            ])->output()),
            str($titulo)->slug().'-'.$hoy.'.pdf'
        );
    }
}
