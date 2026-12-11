<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos judiciales: quién asume cada ingreso o gasto ("cliente" o "netley").
 * Los movimientos que ya existen quedan sin dato (se muestran con "—").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gastos_judiciales', function (Blueprint $table) {
            $table->string('asume', 10)->nullable()->after('con_recibo');
        });
    }

    public function down(): void
    {
        Schema::table('gastos_judiciales', function (Blueprint $table) {
            $table->dropColumn('asume');
        });
    }
};
