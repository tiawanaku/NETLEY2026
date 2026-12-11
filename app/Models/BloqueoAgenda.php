<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Horario bloqueado en la agenda de una persona del personal: en ese rango
 * no se le pueden agendar citas (ver App\Support\ChoqueCitas). Al quitarlo
 * no se borra: queda con deleted_at, el motivo y quién lo quitó.
 */
class BloqueoAgenda extends Model
{
    use SoftDeletes;

    protected $table = 'bloqueos_agenda';

    protected $fillable = [
        'personal_id',
        'cliente_id',
        'caso_id',
        'fecha',
        'hora_desde',
        'hora_hasta',
        'motivo',
        'motivo_quitado',
        'quitado_por',
        'registrado_por',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
        ];
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function caso(): BelongsTo
    {
        return $this->belongsTo(Caso::class);
    }

    /** "ID 49 · Pepe Pérez · Caso N° 84" (null si el bloqueo no es de un cliente). */
    public function getReferenciaAttribute(): ?string
    {
        if (! $this->cliente) {
            return null;
        }

        return 'ID '.$this->cliente->numero.' · '.$this->cliente->nombre_completo
            .($this->caso_id ? ' · Caso N° '.$this->caso_id : '');
    }

    public function getDesdeAttribute(): string
    {
        return substr((string) $this->hora_desde, 0, 5);
    }

    public function getHastaAttribute(): string
    {
        return substr((string) $this->hora_hasta, 0, 5);
    }

    /** Quien lo registró, el mismo de la agenda o un administrador puede quitarlo. */
    public function puedeQuitar(?User $usuario): bool
    {
        return $usuario !== null && ($usuario->isAdmin()
            || (int) $usuario->personal_id === (int) $this->personal_id
            || (int) $usuario->id === (int) $this->registrado_por);
    }
}
