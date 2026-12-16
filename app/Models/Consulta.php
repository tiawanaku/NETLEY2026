<?php

namespace App\Models;

use App\Enums\Especialidad;
use App\Enums\EstadoConsulta;
use App\Enums\FormaIngreso;
use App\Support\Origenes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Consulta extends Model
{
    use HasFactory;

    protected $fillable = [
        'caso_id',
        'forma_ingreso',
        'fecha_registro',
        'atendido_por_id',
        'nombres',
        'ap_paterno',
        'ap_materno',
        'telefono',
        'whatsapp',
        'correo',
        'consulta',
        'designacion',
        'materia_texto',
        'delito_id',
        'delito_texto',
        'nota_interna',
        'denunciado',
        'fecha_consulta',
        'pais',
        'ciudad',
        'provincia',
        'direccion',
        'zona',
        'calles',
        'numero_domicilio',
        'tipo_inmueble',
        'indicaciones_domicilio',
        'ubicacion',
        'estado',
        'fecha_contacto',
        'origen',
        'origen_detalle',
    ];

    /**
     * El detalle del origen solo se guarda con origen "Talleres" o "Referido" (ver
     * App\Support\Origenes); con otro origen se descarta.
     */
    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            $model->origen_detalle = Origenes::limpiarDetalle($model->origen, $model->origen_detalle);

            // Sea cual sea la pantalla que la cierre, queda la fecha en que
            // pasó a un estado cerrado y quién la cerró (el personal del
            // usuario con sesión); al volver a abrirse (reactivar), se borran.
            if ($model->isDirty('estado') && $model->estado) {
                $abierta = in_array($model->estado, EstadoConsulta::abiertos(), true);

                if ($abierta) {
                    $model->fecha_cierre = null;
                    $model->cerrado_por_id = null;
                } else {
                    if (! $model->isDirty('fecha_cierre')) {
                        $model->fecha_cierre = now();
                    }

                    if (! $model->isDirty('cerrado_por_id')) {
                        $model->cerrado_por_id = auth()->user()?->personal_id;
                    }
                }
            }
        });

        // Al cerrarse (sea cual sea la pantalla), su cita vigente queda
        // anulada: así, si se reactiva, vuelve como Pendiente sin cita y
        // no queda una cita "fantasma" en la agenda. Las citas ya ligadas a
        // un caso (cliente ejecutivo) no se tocan, ni tampoco al pasar a
        // cliente ejecutivo (Caso iniciado): esa cita, con sus servicios
        // requeridos, es la que sigue sirviendo para el caso.
        static::updated(function (self $model): void {
            if (! $model->wasChanged('estado') || ! $model->estado
                || $model->estado === EstadoConsulta::CasoIniciado
                || in_array($model->estado, EstadoConsulta::abiertos(), true)) {
                return;
            }

            $model->citas()
                ->where('anulada', false)
                ->whereNull('caso_id')
                ->update(['anulada' => true]);
        });
    }

    protected function casts(): array
    {
        return [
            'forma_ingreso' => FormaIngreso::class,
            'estado' => EstadoConsulta::class,
            'designacion' => Especialidad::class,
            'fecha_consulta' => 'datetime',
            'fecha_contacto' => 'date',
            'fecha_cierre' => 'date',
            'fecha_registro' => 'date',
            'ubicacion' => 'array',
            'tipo_inmueble' => 'array',
        ];
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombres} {$this->ap_paterno} {$this->ap_materno}");
    }

    /**
     * Materia legal para mostrar: la del catálogo o, si se eligió "Otro", la
     * escrita a mano.
     */
    public function getMateriaLegalAttribute(): string
    {
        return $this->designacion?->getLabel() ?? $this->materia_texto ?? '—';
    }

    public function caso(): BelongsTo
    {
        return $this->belongsTo(Caso::class);
    }

    public function atendidoPor(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'atendido_por_id');
    }

    /** Quién cerró la consulta (ver booted()). */
    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'cerrado_por_id');
    }

    public function delito(): BelongsTo
    {
        return $this->belongsTo(Delito::class);
    }

    public function respuestas(): HasMany
    {
        return $this->hasMany(Respuesta::class);
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class);
    }

    /** La cita no anulada más reciente: la que se muestra en "Agendados". */
    public function citaVigente(): HasOne
    {
        return $this->hasOne(Cita::class)->where('anulada', false)->latestOfMany();
    }

    /**
     * "Denuncias": delitos del catálogo denunciados (varios). Al ascender la
     * consulta a cliente ejecutivo pasan al caso.
     */
    public function delitosDenunciados(): BelongsToMany
    {
        return $this->belongsToMany(Delito::class, 'consulta_delito_denunciado')->withTimestamps();
    }

    public function llamadas(): HasMany
    {
        return $this->hasMany(Llamada::class);
    }
}
