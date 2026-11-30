<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documentos del caso con numeración de fojas: a qué cuaderno pertenecen
 * (Ministerio Público o Juzgado) y qué fojas abarcan (Fs. desde – hasta).
 * La última foja de cada cuaderno es la de las fichas "Fs. Juzgado" /
 * "Fs. Fiscalía" de Datos judiciales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documentos_cliente', function (Blueprint $table) {
            // ministerio_publico | juzgado (null: no pertenece a las fojas)
            $table->string('fojas_lista', 20)->nullable()->after('tipo_detalle');
            $table->unsignedInteger('fojas_desde')->nullable()->after('fojas_lista');
            $table->unsignedInteger('fojas_hasta')->nullable()->after('fojas_desde');

            $table->index(['caso_id', 'fojas_lista']);
        });
    }

    public function down(): void
    {
        Schema::table('documentos_cliente', function (Blueprint $table) {
            $table->dropIndex(['caso_id', 'fojas_lista']);
            $table->dropColumn(['fojas_lista', 'fojas_desde', 'fojas_hasta']);
        });
    }
};
