<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quién cerró la consulta (personal del usuario con sesión iniciada al
 * cerrarla), para el informe de cierre. Las ya cerradas quedan sin dato.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultas', function (Blueprint $table) {
            $table->foreignId('cerrado_por_id')->nullable()->after('fecha_cierre')->constrained('personal')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('consultas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cerrado_por_id');
        });
    }
};
