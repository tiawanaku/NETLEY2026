<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datos financieros de la contraparte del caso:
 * - financieros_contraparte: Sí / No de cuentas bancarias y trabajo con contrato.
 * - bienes_contraparte: documentos de procesos judiciales, propiedades y
 *   vehículos (la cantidad de cada uno es la cantidad de documentos).
 * Los casos existentes quedan sin dato.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casos', function (Blueprint $table) {
            $table->json('financieros_contraparte')->nullable()->after('contraparte');
            $table->json('bienes_contraparte')->nullable()->after('financieros_contraparte');
        });
    }

    public function down(): void
    {
        Schema::table('casos', function (Blueprint $table) {
            $table->dropColumn(['financieros_contraparte', 'bienes_contraparte']);
        });
    }
};
