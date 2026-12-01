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

    protected function conActuados(Table $table): Table
    {
        return $table
            ->content(fn (): View => $this->vistaCombinada())
            ->emptyState(fn (): View => $this->vistaCombinada());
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

        foreach ($this->getTableRecords() as $registro) {
            $etiqueta = static::etiquetaInstancia($registro);
            $suyos = $actuados->filter(fn (ActuadoCaso $a) => trim((string) $a->instancia) === $etiqueta);
            $usados = [...$usados, ...$suyos->modelKeys()];

            $grupos[] = [
                'clave' => 'reg-'.$registro->getKey(),
                'titulo' => $etiqueta,
                'detalles' => static::detallesInstancia($registro),
                'acciones' => $this->accionesDe($registro),
                'actuados' => $suyos->values(),
            ];
        }

        $sueltos = $actuados->reject(fn (ActuadoCaso $a) => in_array($a->getKey(), $usados, true))->values();

        if ($sueltos->isNotEmpty()) {
            $grupos[] = [
                'clave' => 'sueltos',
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
