<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seguimiento del proceso, segunda versión:
 *
 * - Cada actuado a realizar ("solicitado") lleva su responsable y la
 *   instancia (Juzgado / Fiscalía / Otros) en la que se hace.
 * - "Registrar actuados realizados" ya no solo marca el solicitado como
 *   concluido: deja su propia fila de informe (origen_id = el solicitado)
 *   con fecha, hora, detalle de lo que pasó, responsable, Pendiente y
 *   Alarma. Con "Pendiente" el solicitado sigue abierto
 *   (Requerimientos pendientes).
 *
 * Datos existentes: se completa instancia/responsable desde el registro
 * que los planificó; los concluidos reciben su fila de informe, y los
 * seguimientos antiguos que eran solo texto pasan a ser un actuado
 * concluido, para que sigan viéndose en la tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('actuados_caso', function (Blueprint $table) {
            $table->foreignId('origen_id')->nullable()->after('informe_id')->constrained('actuados_caso')->cascadeOnDelete();
            $table->foreignId('personal_id')->nullable()->after('origen_id')->constrained('personal')->nullOnDelete();
            $table->string('instancia', 255)->nullable()->after('personal_id');
            // juzgado | fiscalia | otros
            $table->string('instancia_tipo', 20)->nullable()->after('instancia');
            // Solo filas de informe: el requerimiento sigue pendiente.
            $table->boolean('pendiente')->default(false)->after('concluido_at');
        });

        $tipo = fn (?string $instancia): string => match (true) {
            $instancia !== null && str_starts_with(mb_strtolower(trim($instancia)), 'juzgado') => 'juzgado',
            $instancia !== null && str_starts_with(mb_strtolower(trim($instancia)), 'fiscal') => 'fiscalia',
            default => 'otros',
        };

        // Instancia y responsable desde el registro que planificó el actuado.
        DB::table('actuados_caso')->orderBy('id')->each(function ($a) use ($tipo) {
            $s = $a->seguimiento_id ? DB::table('seguimientos_caso')->find($a->seguimiento_id) : null;

            DB::table('actuados_caso')->where('id', $a->id)->update([
                'personal_id' => $s?->personal_id,
                'instancia' => $s?->instancia,
                'instancia_tipo' => $tipo($s?->instancia),
            ]);
        });

        // Concluidos: su fila de informe.
        DB::table('actuados_caso')->whereNull('origen_id')->where('concluido', true)->orderBy('id')->each(function ($a) {
            $informe = $a->informe_id ? DB::table('seguimientos_caso')->find($a->informe_id) : null;
            $fecha = $a->concluido_at ?? $informe?->fecha_seguimiento ?? $a->updated_at;

            DB::table('actuados_caso')->insert([
                'caso_id' => $a->caso_id,
                'seguimiento_id' => $a->informe_id,
                'origen_id' => $a->id,
                'personal_id' => $informe?->personal_id ?? $a->personal_id,
                'instancia' => $a->instancia,
                'instancia_tipo' => $a->instancia_tipo,
                'tipo' => $a->tipo,
                'detalle' => 'Realizado',
                'fecha' => $fecha ? substr((string) $fecha, 0, 10) : null,
                'alarma' => false,
                'concluido' => true,
                'concluido_at' => $a->concluido_at,
                'pendiente' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        // Seguimientos antiguos sin actuados (solo texto): un actuado concluido.
        DB::table('seguimientos_caso')
            ->whereNotExists(fn ($q) => $q->from('actuados_caso')->whereColumn('actuados_caso.seguimiento_id', 'seguimientos_caso.id'))
            ->whereNotExists(fn ($q) => $q->from('actuados_caso')->whereColumn('actuados_caso.informe_id', 'seguimientos_caso.id'))
            ->whereNotNull('observaciones')
            ->where('observaciones', '!=', '')
            ->orderBy('id')
            ->each(function ($s) use ($tipo) {
                DB::table('actuados_caso')->insert([
                    'caso_id' => $s->caso_id,
                    'seguimiento_id' => $s->id,
                    'personal_id' => $s->personal_id,
                    'instancia' => $s->instancia,
                    'instancia_tipo' => $tipo($s->instancia),
                    'tipo' => mb_substr($s->tipo_actuacion ?: 'Seguimiento', 0, 60),
                    'detalle' => $s->observaciones,
                    'fecha' => $s->fecha_seguimiento ? substr((string) $s->fecha_seguimiento, 0, 10) : null,
                    'alarma' => false,
                    'concluido' => true,
                    'concluido_at' => $s->fecha_seguimiento,
                    'pendiente' => false,
                    'created_at' => $s->created_at ?? now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        DB::table('actuados_caso')->whereNotNull('origen_id')->delete();

        Schema::table('actuados_caso', function (Blueprint $table) {
            $table->dropConstrainedForeignId('origen_id');
            $table->dropConstrainedForeignId('personal_id');
            $table->dropColumn(['instancia', 'instancia_tipo', 'pendiente']);
        });
    }
};
