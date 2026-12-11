<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quitar un horario bloqueado pide el motivo: el bloqueo ya no se borra,
 * queda marcado como quitado (deleted_at) con el motivo y quién lo quitó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bloqueos_agenda', function (Blueprint $table) {
            $table->text('motivo_quitado')->nullable()->after('motivo');
            $table->foreignId('quitado_por')->nullable()->after('motivo_quitado')->constrained('users')->nullOnDelete();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('bloqueos_agenda', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quitado_por');
            $table->dropColumn(['motivo_quitado', 'deleted_at']);
        });
    }
};
