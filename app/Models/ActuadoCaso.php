<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un actuado del seguimiento del proceso (ver migraciones actuados_caso):
 *
 * - "Solicitado" (origen_id null): se planifica en "Registrar actuados",
 *   con instancia (Juzgado / Fiscalía / Otros), responsable, fecha, hora
 *   y alarma. Queda pendiente hasta que un informe lo concluye.
 * - "Informe" (origen_id = el solicitado): lo que se hizo, en "Registrar
 *   actuados realizados". Con "Pendiente" marcado el solicitado sigue
 *   abierto (Requerimientos pendientes).
 */
class ActuadoCaso extends Model
{
    public const INSTANCIAS = ['juzgado' => 'Juzgado', 'fiscalia' => 'Fiscalía', 'otros' => 'Otros'];

    protected $table = 'actuados_caso';

    protected $fillable = [
        'caso_id',
        'seguimiento_id',
        'informe_id',
        'origen_id',
        'personal_id',
        'instancia',
        'instancia_tipo',
        'tipo',
        'detalle',
        'fecha',
        'hora',
        'alarma',
        'concluido',
        'concluido_at',
        'pendiente',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'alarma' => 'boolean',
            'concluido' => 'boolean',
            'concluido_at' => 'datetime',
            'pendiente' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $actuado): void {
            if ($actuado->isDirty('instancia') || blank($actuado->instancia_tipo)) {
                $actuado->instancia_tipo = self::tipoInstancia($actuado->instancia);
            }
        });
    }

    /** "Juzgado 10…" → juzgado, "Fiscalía…" → fiscalia, lo demás → otros. */
    public static function tipoInstancia(?string $instancia): string
    {
        $texto = mb_strtolower(trim((string) $instancia));

        return match (true) {
            // Tribunales y salas del catálogo de juzgados también son "juzgado".
            str_starts_with($texto, 'juzgado'), str_starts_with($texto, 'tribunal'), str_starts_with($texto, 'sala ') => 'juzgado',
            str_starts_with($texto, 'fiscal'), str_starts_with($texto, 'asiento fiscal') => 'fiscalia',
            default => 'otros',
        };
    }

    public function caso(): BelongsTo
    {
        return $this->belongsTo(Caso::class);
    }

    public function seguimiento(): BelongsTo
    {
        return $this->belongsTo(SeguimientoCaso::class, 'seguimiento_id');
    }

    public function informe(): BelongsTo
    {
        return $this->belongsTo(SeguimientoCaso::class, 'informe_id');
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class);
    }

    /** El actuado solicitado de una fila de informe. */
    public function origen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origen_id');
    }

    /** Filas de informe de un solicitado (la más reciente al final). */
    public function informes(): HasMany
    {
        return $this->hasMany(self::class, 'origen_id')->orderBy('fecha')->orderBy('hora')->orderBy('id');
    }

    public function esInforme(): bool
    {
        return $this->origen_id !== null;
    }

    public function scopeSolicitados(Builder $query): Builder
    {
        return $query->whereNull('origen_id');
    }

    /** Solicitados no concluidos: siguen pendientes (pasan de un día al otro). */
    public function scopePendientes(Builder $query): Builder
    {
        return $query->whereNull('origen_id')->where('concluido', false);
    }

    /**
     * Alarmas activas: con alarma y, o bien el requerimiento sigue
     * pendiente, o la fecha todavía no pasó.
     */
    public function scopeAlarmasActivas(Builder $query): Builder
    {
        return $query->where('alarma', true)->where(fn ($q) => $q
            ->where(fn ($q2) => $q2->whereNull('origen_id')->where('concluido', false))
            ->orWhere(fn ($q2) => $q2->whereNotNull('origen_id')->where('pendiente', true)
                ->whereHas('origen', fn ($q3) => $q3->where('concluido', false)))
            ->orWhereDate('fecha', '>=', now()->toDateString()));
    }

    /** Vencido: solicitado con fecha anterior a hoy y sin concluir. */
    public function getVencidoAttribute(): bool
    {
        return ! $this->esInforme() && ! $this->concluido && $this->fecha !== null && $this->fecha->lt(now()->startOfDay());
    }

    public function getHoraCortaAttribute(): ?string
    {
        return $this->hora ? substr($this->hora, 0, 5) : null;
    }

    /** "28/11/2026 14:00" (o solo la fecha / nada). */
    public function getCuandoAttribute(): ?string
    {
        if (! $this->fecha) {
            return $this->hora_corta;
        }

        return $this->fecha->format('d/m/Y').($this->hora ? ' '.$this->hora_corta : '');
    }
}
