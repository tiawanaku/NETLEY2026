<?php

namespace App\Filament\Admin\Support;

use App\Models\BloqueoAgenda;
use App\Models\Cita;
use App\Models\Personal;
use App\Support\ChoqueCitas;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;

/**
 * Agenda › "Bloquear horario": el personal bloquea un rango de su agenda
 * (fecha, hora desde / hasta y motivo) para que no se le agenden citas ahí
 * (ver ChoqueCitas). El administrador elige primero de quién es la agenda;
 * el resto solo puede bloquear la suya. "Quitar" se hace desde el Calendario.
 */
class BloquearHorario
{
    public static function esAdmin(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function action(): Action
    {
        return Action::make('bloquearHorario')
            ->label('Bloquear horario')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            // Sin ficha de personal (y sin ser admin) no hay agenda que bloquear.
            ->visible(fn () => self::esAdmin() || filled(auth()->user()?->personal_id))
            ->modalHeading('Bloquear horario en la agenda')
            ->modalDescription('En ese horario no se podrán agendar citas.')
            ->modalWidth(\Filament\Support\Enums\Width::TwoExtraLarge)
            ->modalSubmitActionLabel('Bloquear')
            ->modalCancelActionLabel('Cancelar')
            ->schema([
                // Solo el administrador elige el personal (al inicio).
                Select::make('personal_id')
                    ->label('Personal')
                    ->options(fn () => Personal::query()->orderBy('nombres')->get()->mapWithKeys(fn (Personal $p) => [$p->id => $p->nombre_completo]))
                    ->searchable()
                    ->required()
                    ->visible(fn () => self::esAdmin()),
                DatePicker::make('fecha')
                    ->label('Fecha')
                    ->required()
                    ->default(now()->toDateString())
                    ->minDate(today()),
                Grid::make(2)->schema([
                    CampoHora::make('hora_desde')->label('Hora desde')->required(),
                    CampoHora::make('hora_hasta')->label('Hora hasta')->required(),
                ]),
                TextInput::make('motivo')
                    ->label('Motivo')
                    ->placeholder('Ej. Audiencia, viaje, reunión')
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (array $data, Action $action): void {
                $personalId = self::esAdmin() ? (int) $data['personal_id'] : (int) auth()->user()->personal_id;

                if ($error = self::validar($personalId, $data['fecha'], $data['hora_desde'], $data['hora_hasta'])) {
                    Notification::make()->title('No se pudo bloquear')->body($error)->danger()->persistent()->send();
                    $action->halt();
                }

                BloqueoAgenda::create([
                    'personal_id' => $personalId,
                    'fecha' => $data['fecha'],
                    'hora_desde' => $data['hora_desde'],
                    'hora_hasta' => $data['hora_hasta'],
                    'motivo' => trim((string) $data['motivo']),
                    'registrado_por' => auth()->id(),
                ]);

                Notification::make()
                    ->title('Horario bloqueado')
                    ->body(Personal::find($personalId)?->nombre_completo.' · '.Carbon::parse($data['fecha'])->format('d/m/Y').' de '.$data['hora_desde'].' a '.$data['hora_hasta'])
                    ->success()
                    ->send();
            });
    }

    /**
     * Motivo por el que no se puede bloquear: rango al revés, una cita ya
     * agendada en ese horario u otro bloqueo que se cruza. null si se puede.
     */
    public static function validar(int $personalId, mixed $fecha, string $desde, string $hasta): ?string
    {
        $a = self::minutos($desde);
        $b = self::minutos($hasta);

        if ($a === null || $b === null || $b <= $a) {
            return '"Hora hasta" debe ser posterior a "Hora desde".';
        }

        $dia = Carbon::parse($fecha)->toDateString();

        $cita = Cita::query()
            ->whereDate('fecha', $dia)
            ->where('anulada', false)
            ->whereNotNull('hora')
            ->whereHas('personal', fn ($q) => $q->where('personal.id', $personalId))
            ->with(['consulta', 'caso.cliente'])
            ->orderBy('hora')
            ->get()
            ->first(function (Cita $c) use ($a, $b): bool {
                $inicio = self::minutos($c->hora);

                return $inicio < $b && $inicio + ChoqueCitas::DURACION_MINUTOS > $a;
            });

        if ($cita) {
            return 'Ya tiene una cita a las '.substr((string) $cita->hora, 0, 5).' ese día. Reprográmala o anúlala antes de bloquear ese horario.';
        }

        $otro = BloqueoAgenda::query()
            ->where('personal_id', $personalId)
            ->whereDate('fecha', $dia)
            ->get()
            ->first(fn (BloqueoAgenda $x) => self::minutos($x->hora_desde) < $b && self::minutos($x->hora_hasta) > $a);

        if ($otro) {
            return 'Ya hay un horario bloqueado ese día de '.$otro->desde.' a '.$otro->hasta.' ('.$otro->motivo.').';
        }

        return null;
    }

    protected static function minutos(?string $hora): ?int
    {
        return preg_match('/^(\d{1,2}):(\d{2})/', (string) $hora, $m) ? (int) $m[1] * 60 + (int) $m[2] : null;
    }

    /** "Quitar" un bloqueo desde el Calendario (con confirmación). */
    public static function quitarAction(): Action
    {
        return Action::make('quitarBloqueo')
            ->requiresConfirmation()
            ->modalHeading('¿Quitar este horario bloqueado?')
            ->modalDescription(fn (array $arguments) => ($b = BloqueoAgenda::with('personal')->find($arguments['id'] ?? 0))
                ? $b->personal?->nombre_completo.' · '.$b->fecha?->format('d/m/Y').' de '.$b->desde.' a '.$b->hasta.' ('.$b->motivo.'). Se podrán volver a agendar citas en ese horario.'
                : null)
            ->modalSubmitActionLabel('Quitar')
            ->modalCancelActionLabel('Cancelar')
            ->color('danger')
            ->action(function (array $arguments): void {
                $b = BloqueoAgenda::find($arguments['id'] ?? 0);

                if (! $b || ! $b->puedeQuitar(auth()->user())) {
                    Notification::make()->title('No puedes quitar este bloqueo')->danger()->send();

                    return;
                }

                $b->delete();
                Notification::make()->title('Bloqueo quitado')->success()->send();
            });
    }
}
