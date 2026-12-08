<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Cita realizada" (Acción de Citas pendientes en la ficha del caso): la
 * cita pasa a "Citas cerradas" aunque su fecha sea hoy o futura.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('citas', function (Blueprint $table) {
            $table->boolean('realizada')->default(false)->after('anulada');
        });
    }

    public function down(): void
    {
        Schema::table('citas', function (Blueprint $table) {
            $table->dropColumn('realizada');
        });
    }
};
