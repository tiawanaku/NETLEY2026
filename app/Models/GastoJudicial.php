<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Movimiento de gastos judiciales de un cliente / caso: "caja_chica" es lo
 * que el cliente deja para gastos (suma) y "gasto" lo que se gastó (resta).
 * El monto se guarda siempre positivo; el signo lo da el tipo (ver $importe).
 */
class GastoJudicial extends Model
{
    public const TIPOS = ['caja_chica' => 'Ingreso', 'gasto' => 'Gasto'];

    /** Quién asume el ingreso o gasto. */
    public const ASUME = ['cliente' => 'Cliente', 'netley' => 'NETLEY'];

    protected $table = 'gastos_judiciales';

    protected $fillable = [
        'cliente_id',
        'caso_id',
        'personal_id',
        'fecha',
        'tipo',
        'monto',
        'detalle',
        'con_recibo',
        'asume',
        'registrado_por',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'monto' => 'decimal:2',
            'con_recibo' => 'boolean',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class)->withTrashed();
    }

    public function caso(): BelongsTo
    {
        return $this->belongsTo(Caso::class)->withTrashed();
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    /** Monto con signo: + caja chica, − gasto. */
    public function getImporteAttribute(): float
    {
        return $this->tipo === 'gasto' ? -(float) $this->monto : (float) $this->monto;
    }

    /** Suma con signo (saldo) de una consulta de gastos. */
    public static function saldo(Builder $query): float
    {
        return (float) (clone $query)->selectRaw("coalesce(sum(case when tipo = 'gasto' then -monto else monto end), 0) as saldo")->value('saldo');
    }
}
