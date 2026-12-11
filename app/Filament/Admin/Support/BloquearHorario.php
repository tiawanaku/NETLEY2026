<?php

namespace App\Filament\Admin\Support;

use App\Enums\EstadoCaso;
use App\Models\BloqueoAgenda;
use App\Models\Caso;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Personal;
use App\Support\AlcancePersonal;
use App\Support\ChoqueCitas;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;

/**
 * Agenda › "Bloquear horario": el personal bloquea un rango de su agenda
 * (fecha, hora desde / hasta y motivo) para que no se le agenden citas ahí
 * (ver ChoqueCitas). Primero se elige el ID cliente: se carga su nombre y
 * sus casos para elegir uno (opcional: un viaje o una reunión interna no
 * tienen cliente). El administrador elige además de quién es la agenda;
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
                // 1) ID cliente → 2) nombre → 3) caso; después el resto.
                Grid::make(3)->schema([
                    Select::make('cliente_id')
                        ->label('ID cliente')
                        ->placeholder('ID, nombre o CI')
                        ->helperText('Opcional si el bloqueo no es por un cliente.')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => self::buscarClientes($search))
                        ->getOptionLabelUsing(fn ($value): ?string => ($c = Cliente::find($value)) ? 'ID '.$c->numero : null)
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set): void {
                            $set('cliente_nombre', filled($state) ? Cliente::find($state)?->nombre_completo : null);
                            // Si el cliente tiene un solo caso, queda elegido.
                            $casos = self::opcionesCasos(filled($state) ? (int) $state : null);
                            $casoId = count($casos) === 1 ? array_key_first($casos) : null;
                            $set('caso_id', $casoId);
                            self::cargarEncargado($casoId, $set);
                        }),
                    TextInput::make('cliente_nombre')
                        ->label('Nombre del cliente')
                        ->placeholder('Se carga al elegir el ID cliente')
                        ->disabled()
                        ->dehydrated(false)
                        ->columnSpan(2),
                ]),
                Select::make('caso_id')
                    ->label('Caso')
                    ->placeholder(fn (Get $get) => blank($get('cliente_id')) ? 'Primero elige el ID cliente' : 'Elige el caso')
                    ->options(fn (Get $get): array => self::opcionesCasos(filled($get('cliente_id')) ? (int) $get('cliente_id') : null))
                    ->disabled(fn (Get $get): bool => blank($get('cliente_id')))
                    ->required(fn (Get $get): bool => filled($get('cliente_id')))
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(fn ($state, Set $set) => self::cargarEncargado(filled($state) ? (int) $state : null, $set)),
                // Solo el administrador elige el personal; se carga solo con el
                // encargado del caso elegido (y lo puede cambiar).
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

                $clienteId = filled($data['cliente_id'] ?? null) ? (int) $data['cliente_id'] : null;
                $casoId = $clienteId && filled($data['caso_id'] ?? null) ? (int) $data['caso_id'] : null;

                if ($clienteId && ! array_key_exists($casoId, self::opcionesCasos($clienteId))) {
                    Notification::make()->title('No se pudo bloquear')->body('Elige uno de los casos del cliente.')->danger()->send();
                    $action->halt();
                }

                if ($error = self::validar($personalId, $data['fecha'], $data['hora_desde'], $data['hora_hasta'])) {
                    Notification::make()->title('No se pudo bloquear')->body($error)->danger()->persistent()->send();
                    $action->halt();
                }

                BloqueoAgenda::create([
                    'personal_id' => $personalId,
                    'cliente_id' => $clienteId,
                    'caso_id' => $casoId,
                    'fecha' => $data['fecha'],
                    'hora_desde' => $data['hora_desde'],
                    'hora_hasta' => $data['hora_hasta'],
                    'motivo' => trim((string) $data['motivo']),
                    'registrado_por' => auth()->id(),
                ]);

                Notification::make()
                    ->title('Horario bloqueado')
                    ->body(Personal::find($personalId)?->nombre_completo.' · '.Carbon::parse($data['fecha'])->format('d/m/Y').' de '.$data['hora_desde'].' a '.$data['hora_hasta']
                        .($clienteId ? ' · ID cliente '.Cliente::find($clienteId)?->numero.' · Caso N° '.$casoId : ''))
                    ->success()
                    ->send();
            });
    }

    /**
     * Casos que se pueden elegir: activos o pendientes (no cerrados ni
     * eliminados). Un abogado solo ve los suyos (ver AlcancePersonal).
     */
    protected static function casosElegibles(): Builder
    {
        return AlcancePersonal::casosDelAbogado(
            Caso::query()->whereIn('estado', [EstadoCaso::Activo, EstadoCaso::Pendiente])
        );
    }

    /** Clientes con algún caso elegible, por ID exacto, nombre, apellidos o CI. @return array<int, string> */
    public static function buscarClientes(string $search): array
    {
        $search = trim($search);

        return Cliente::query()
            ->whereIn('id', self::casosElegibles()->select('cliente_id'))
            ->where(fn ($q) => $q
                ->when(ctype_digit($search), fn ($q2) => $q2->orWhere('nro_cliente', (int) $search))
                ->orWhere('nombres', 'like', "%{$search}%")
                ->orWhere('ap_paterno', 'like', "%{$search}%")
                ->orWhere('ap_materno', 'like', "%{$search}%")
                ->orWhere('ci', 'like', "%{$search}%"))
            ->orderByRaw('nro_cliente = ? desc', [ctype_digit($search) ? (int) $search : 0])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Cliente $c) => [$c->id => 'ID '.$c->numero.' · '.$c->nombre_completo.($c->ci ? ' · CI '.$c->ci : '')])
            ->all();
    }

    /**
     * Administrador: al elegir el caso, "Personal" toma al encargado del caso
     * (el abogado asignado). Sin caso o sin encargado, no cambia lo elegido.
     */
    protected static function cargarEncargado(?int $casoId, Set $set): void
    {
        if (! self::esAdmin() || ! $casoId) {
            return;
        }

        $encargado = Caso::find($casoId)?->personal()->orderBy('caso_personal.id')->value('personal.id');

        if ($encargado) {
            $set('personal_id', (int) $encargado);
        }
    }

    /** Casos elegibles del cliente. @return array<int, string> */
    public static function opcionesCasos(?int $clienteId): array
    {
        if (! $clienteId) {
            return [];
        }

        return self::casosElegibles()->where('cliente_id', $clienteId)->with('delito')->orderByDesc('id')->get()
            ->mapWithKeys(fn (Caso $c) => [$c->id => 'N° '.$c->id.' · '.$c->materia_legal.($c->delito?->delito ? ' · '.$c->delito->delito : '')])
            ->all();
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
                [$inicio, $fin] = $c->rangoMinutos() ?? [null, null];

                return $inicio !== null && $inicio < $b && $fin > $a;
            });

        if ($cita) {
            return 'Ya tiene una cita a las '.$cita->horario.' ese día. Reprográmala o anúlala antes de bloquear ese horario.';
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

    /**
     * Clic en un horario bloqueado del Calendario: ventana con sus datos y
     * tres opciones — Imprimir (declaración jurada del abogado, en PDF),
     * Quitar (pide el motivo) y Cancelar.
     */
    public static function opcionesAction(): Action
    {
        return Action::make('opcionesBloqueo')
            ->modalHeading('Horario bloqueado')
            ->modalIcon('heroicon-o-no-symbol')
            ->modalWidth('lg')
            ->modalContent(fn (array $arguments) => ($b = BloqueoAgenda::with(['personal', 'cliente'])->find($arguments['id'] ?? 0))
                ? new \Illuminate\Support\HtmlString(
                    '<div style="font-size:14px;line-height:1.6">'
                    .'<div><strong>'.e($b->personal?->nombre_completo ?? '—').'</strong></div>'
                    .'<div>'.e($b->fecha?->format('d/m/Y')).' · de '.e($b->desde).' a '.e($b->hasta).'</div>'
                    .'<div>Motivo: '.e($b->motivo).'</div>'
                    .($b->referencia ? '<div style="color:#6b7280">'.e($b->referencia).'</div>' : '')
                    .'</div>')
                : 'Este horario ya no está bloqueado.')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cancelar')
            ->extraModalFooterActions(fn (array $arguments): array => [
                Action::make('imprimirDeclaracionBloqueo')
                    ->label('Imprimir')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->action(fn () => static::descargarDeclaracion(BloqueoAgenda::find($arguments['id'] ?? 0))),
                Action::make('quitarBloqueoConMotivo')
                    ->label('Desbloquear')
                    ->icon('heroicon-o-lock-open')
                    ->color('danger')
                    ->visible(fn () => (bool) BloqueoAgenda::find($arguments['id'] ?? 0)?->puedeQuitar(auth()->user()))
                    ->modalHeading('Desbloquear horario')
                    ->modalDescription('Escribe el motivo por el que se desbloquea. Se podrán volver a agendar citas en ese horario.')
                    ->modalSubmitActionLabel('Desbloquear')
                    ->modalCancelActionLabel('Cancelar')
                    ->schema([
                        \Filament\Forms\Components\Textarea::make('motivo_quitado')
                            ->label('Detalle')
                            ->required()
                            ->rows(3)
                            ->maxLength(1000),
                    ])
                    ->action(fn (array $data) => static::quitarConMotivo(BloqueoAgenda::find($arguments['id'] ?? 0), $data['motivo_quitado']))
                    ->cancelParentActions(),
            ]);
    }

    /** PDF de la declaración jurada del abogado por ese horario bloqueado. */
    public static function descargarDeclaracion(?BloqueoAgenda $b)
    {
        if (! $b) {
            Notification::make()->title('Este horario ya no está bloqueado')->danger()->send();

            return null;
        }

        $b->loadMissing(['personal', 'cliente', 'caso']);

        return response()->streamDownload(
            fn () => print (\Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.declaracion-bloqueo', ['bloqueo' => $b])->output()),
            'declaracion-jurada-'.$b->fecha?->format('Y-m-d').'-'.str_replace(':', '', $b->desde).'.pdf',
        );
    }

    /** Quita el bloqueo (queda guardado con el motivo y quién lo quitó). */
    public static function quitarConMotivo(?BloqueoAgenda $b, string $motivo): void
    {
        if (! $b || ! $b->puedeQuitar(auth()->user())) {
            Notification::make()->title('No puedes quitar este bloqueo')->danger()->send();

            return;
        }

        $b->update(['motivo_quitado' => trim($motivo), 'quitado_por' => auth()->id()]);
        $b->delete();
        Notification::make()->title('Horario desbloqueado')->success()->send();
    }

    /** "Quitar" un bloqueo desde el Calendario (con confirmación). */
    public static function quitarAction(): Action
    {
        return Action::make('quitarBloqueo')
            ->requiresConfirmation()
            ->modalHeading('¿Quitar este horario bloqueado?')
            ->modalDescription(fn (array $arguments) => ($b = BloqueoAgenda::with('personal')->find($arguments['id'] ?? 0))
                ? $b->personal?->nombre_completo.' · '.$b->fecha?->format('d/m/Y').' de '.$b->desde.' a '.$b->hasta.' ('.$b->motivo.')'.($b->referencia ? ' · '.$b->referencia : '').'. Se podrán volver a agendar citas en ese horario.'
                : null)
            ->modalSubmitActionLabel('Desbloquear')
            ->modalCancelActionLabel('Cancelar')
            ->color('danger')
            ->action(function (array $arguments): void {
                $b = BloqueoAgenda::find($arguments['id'] ?? 0);

                if (! $b || ! $b->puedeQuitar(auth()->user())) {
                    Notification::make()->title('No puedes quitar este bloqueo')->danger()->send();

                    return;
                }

                $b->delete();
                Notification::make()->title('Horario desbloqueado')->success()->send();
            });
    }
}
