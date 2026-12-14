<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo de inmueble del domicilio (departamento, casa, terreno; se pueden
 * marcar varios), al lado de "N° casa / depto." en clientes y consultas.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['clientes', 'consultas'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) use ($tabla) {
                if (! Schema::hasColumn($tabla, 'tipo_inmueble')) {
                    $table->json('tipo_inmueble')->nullable()->after('numero_domicilio');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['clientes', 'consultas'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) use ($tabla) {
                if (Schema::hasColumn($tabla, 'tipo_inmueble')) {
                    $table->dropColumn('tipo_inmueble');
                }
            });
        }
    }
};
