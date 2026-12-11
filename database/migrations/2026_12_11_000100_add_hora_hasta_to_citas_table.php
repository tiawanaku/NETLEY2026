<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Citas de clientes ejecutivos con horario "desde – hasta". Las citas que
 * ya existen quedan sin hora_hasta y siguen durando 30 minutos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('citas', function (Blueprint $table) {
            $table->time('hora_hasta')->nullable()->after('hora');
        });
    }

    public function down(): void
    {
        Schema::table('citas', function (Blueprint $table) {
            $table->dropColumn('hora_hasta');
        });
    }
};
