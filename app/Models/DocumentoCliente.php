<?php

namespace App\Models;

use App\Enums\TipoDocumento;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentoCliente extends Model
{
    use HasFactory;

    /** Cuadernos con numeración de fojas (ver migración add_fojas_to_documentos_cliente). */
    public const LISTAS_FOJAS = ['ministerio_publico' => 'Ministerio Público', 'juzgado' => 'Juzgado'];

    protected $table = 'documentos_cliente';

    protected $fillable = [
        'cliente_id',
        'caso_id',
        'ruta',
        'descripcion',
        'tipo',
        'tipo_detalle',
        'fojas_lista',
        'fojas_desde',
        'fojas_hasta',
        'subido_por_cliente',
        'visible_cliente',
        'fecha_origen',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoDocumento::class,
            'subido_por_cliente' => 'boolean',
            'visible_cliente' => 'boolean',
            'fecha_origen' => 'datetime',
            'fojas_desde' => 'integer',
            'fojas_hasta' => 'integer',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function caso(): BelongsTo
    {
        return $this->belongsTo(Caso::class);
    }

    /** "Fs. 10" o "Fs. 10 a 15" (null si no pertenece a las fojas). */
    public function getFojasTextoAttribute(): ?string
    {
        if (! $this->fojas_lista || ! $this->fojas_desde) {
            return null;
        }

        return 'Fs. '.$this->fojas_desde.($this->fojas_hasta && $this->fojas_hasta !== $this->fojas_desde ? ' a '.$this->fojas_hasta : '');
    }

    /** Última foja registrada de un cuaderno del caso. */
    public static function ultimaFoja(int $casoId, string $lista): int
    {
        return (int) static::query()->where('caso_id', $casoId)->where('fojas_lista', $lista)->max('fojas_hasta');
    }

    /** El documento que contiene la última foja de un cuaderno. */
    public static function ultimoDeFojas(int $casoId, string $lista): ?self
    {
        return static::query()->where('caso_id', $casoId)->where('fojas_lista', $lista)
            ->orderByDesc('fojas_hasta')->orderByDesc('id')->first();
    }
}
