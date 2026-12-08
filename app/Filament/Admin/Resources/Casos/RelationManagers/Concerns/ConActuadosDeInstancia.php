<?php

namespace App\Filament\Admin\Resources\Casos\RelationManagers\Concerns;

use App\Models\ActuadoCaso;
use App\Models\Caso;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/**
 * Tablas Fiscalías / Juzgados / Otras instancias de Datos judiciales en una
 * sola tabla combinada (a pedido): las columnas son las de los actuados, y
 * cada fiscalía / juzgado / instancia es una fila título (con sus datos y
 * sus botones Ver / Editar / Eliminar) con sus actuados debajo. Un actuado
 * va bajo la instancia que se eligió al registrarlo (ActuadoCaso::instancia,
 * mismo texto que EtapasProceso::instancias()); los que no coinciden con
 * ninguna fila quedan al final, en "Sin … asignado".
 */
trait ConActuadosDeInstancia
{
    /** 'juzgado' | 'fiscalia' | 'otros' (ver ActuadoCaso::INSTANCIAS). */
    abstract protected static function tipoInstancia(): string;

    /** Texto cuando no hay filas propias (ej. "Sin juzgados registrados."). */
    abstract protected static function sinRegistros(): string;

    /** Título de la fila de una instancia: el mismo texto que guarda el actuado. */
    abstract protected static function etiquetaInstancia(Model $registro): string;

    /** Datos que acompañan al título (Juez, N° de caso, Vigente…). @return array<string, string> */
    abstract protected static function detallesInstancia(Model $registro): array;

    /**
     * Tabla vacía (sin fiscalía / juzgado / instancia registrada ni actuados
     * de ese tipo): no se muestra.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return parent::canViewForRecord($ownerRecord, $pageClass)
            && ($ownerRecord->{static::getRelationshipName()}()->exists()
                || $ownerRecord->actuados()->solicitados()->where('instancia_tipo', static::tipoInstancia())->exists());
    }

    protected function conActuados(Table $table): Table
    {
        return $table
            // Título: en lugar de "Juzgados" / "Fiscalías" / "Otras…", la
            // instancia del caso con sus datos (ej. "Juzgado Público Civil y
            // Comercial 8° - La Paz — caso 202199001 · Juez: … · Secretaria: …").
            ->heading(fn () => $this->tituloInstancia())
            // Pocas filas: sin la barra "Registros 1 al 1 de 1" (todas iguales).
            ->paginated(false)
            ->content(fn (): View => $this->vistaCombinada())
            ->emptyState(fn (): View => $this->vistaCombinada());
    }

    /**
     * La instancia vigente (o la última registrada) con sus datos, sin
     * "Estado"; si el caso no tiene ninguna, el título de siempre.
     */
    protected function instanciaPrincipal(): ?Model
    {
        $registros = $this->getOwnerRecord()->{static::getRelationshipName()}()->get();

        return $registros->first(fn (Model $r) => (bool) ($r->vigente ?? false)) ?? $registros->sortByDesc($registros->first()?->getKeyName() ?? 'id')->first();
    }

    protected function tituloInstancia(): string|\Illuminate\Support\HtmlString
    {
        $registro = $this->instanciaPrincipal();

        if (! $registro) {
            // Solo actuados sin instancia registrada: el título es la
            // instancia que figura en esos actuados (como en Juzgados), sin
            // una segunda fila de encabezado dentro de la tabla.
            $instancias = $this->getOwnerRecord()->actuados()->solicitados()
                ->where('instancia_tipo', static::tipoInstancia())
                ->pluck('instancia')->map(fn ($i) => trim((string) $i))->filter()->unique();

            $titulo = $instancias->count() === 1 ? $instancias->first() : ActuadoCaso::INSTANCIAS[static::tipoInstancia()];

            return new \Illuminate\Support\HtmlString('<span class="netley-inst-titulo"><strong>'.e($titulo).'</strong></span>');
        }

        $datos = collect(static::detallesInstancia($registro))
            ->except('Estado')
            ->map(fn (string $valor, string $etiqueta) => '<span class="netley-inst-dato"><span>'.e($etiqueta).':</span> '.e($valor).'</span>')
            ->implode('');

        return new \Illuminate\Support\HtmlString(
            '<span class="netley-inst-titulo"><strong>'.e(static::etiquetaInstancia($registro)).'</strong>'.$datos.'</span>'
        );
    }

    protected function vistaCombinada(): View
    {
        /** @var Caso $caso */
        $caso = $this->getOwnerRecord();
        $tipo = static::tipoInstancia();

        $actuados = $caso->actuados()->solicitados()
            ->where('instancia_tipo', $tipo)
            ->with(['personal', 'informes.personal'])
            ->orderByDesc('fecha')->orderByDesc('hora')->orderByDesc('id')
            ->get();

        $usados = [];
        $grupos = [];
        $principal = $this->instanciaPrincipal();

        foreach ($this->getTableRecords() as $registro) {
            $esPrincipal = $principal && $registro->getKey() === $principal->getKey();

            $etiqueta = static::etiquetaInstancia($registro);
            $suyos = $actuados->filter(fn (ActuadoCaso $a) => trim((string) $a->instancia) === $etiqueta);
            $usados = [...$usados, ...$suyos->modelKeys()];

            $grupos[] = [
                'clave' => 'reg-'.$registro->getKey(),
                'cabecera' => ! $esPrincipal,
                'titulo' => $etiqueta,
                'detalles' => static::detallesInstancia($registro),
                // Sin botones Ver / Editar / Borrar (a pedido); los datos se editan en Datos del proceso.
                'acciones' => [],
                'actuados' => $suyos->values(),
            ];
        }

        $sueltos = $actuados->reject(fn (ActuadoCaso $a) => in_array($a->getKey(), $usados, true))->values();

        if ($sueltos->isNotEmpty()) {
            $grupos[] = [
                'clave' => 'sueltos',
                // Sin instancias registradas, el título de la tabla ya la nombra.
                'cabecera' => $grupos !== [],
                'titulo' => $grupos === [] ? ActuadoCaso::INSTANCIAS[$tipo] : 'Otros actuados de '.mb_strtolower(ActuadoCaso::INSTANCIAS[$tipo]),
                'detalles' => [],
                'acciones' => [],
                'actuados' => $sueltos,
            ];
        }

        return view('filament.admin.casos.instancia-combinada', [
            'tipo' => $tipo,
            'grupos' => $grupos,
            'sinRegistros' => static::sinRegistros(),
            'puedeEliminar' => (bool) auth()->user()?->puede('eliminar'),
        ]);
    }

    /** Botones de la fila (Ver / Editar / Eliminar) ya ligados al registro. @return array<int, Action|ActionGroup> */
    protected function accionesDe(Model $registro): array
    {
        $acciones = [];

        foreach ($this->getTable()->getRecordActions() as $accion) {
            $accion = $accion->getClone();
            $accion->record($registro);

            if (! $accion->isHidden()) {
                $acciones[] = $accion;
            }
        }

        return $acciones;
    }

    /** Al registrar o eliminar actuados en Seguimiento del proceso. */
    #[On('netley-actuados-actualizados')]
    public function refrescarActuados(): void
    {
        // Solo re-renderiza la tabla.
    }

    /** Elimina un actuado solicitado con sus informes. */
    public function eliminarActuadoAction(): Action
    {
        return Action::make('eliminarActuado')
            ->requiresConfirmation()
            ->modalHeading('¿Eliminar este actuado?')
            ->modalDescription('Se borra el actuado solicitado junto con sus informes.')
            ->modalSubmitActionLabel('Eliminar')
            ->modalCancelActionLabel('Cancelar')
            ->modalFooterActionsAlignment(Alignment::Start)
            ->color('danger')
            ->visible(fn () => auth()->user()?->puede('eliminar'))
            ->action(function (array $arguments): void {
                $this->getOwnerRecord()->actuados()->solicitados()->whereKey($arguments['actuado'] ?? 0)->first()?->delete();
                Notification::make()->title('Actuado eliminado')->success()->send();
                // Las fichas de Seguimiento del proceso (pendientes, alarmas) cambian.
                $this->dispatch('netley-actuados-actualizados');
            });
    }
}
