<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Colitigante del cliente en el caso (codemandado, codemandante,
 * codenunciante…, según el apersonamiento): interruptor del paso 2 del
 * asistente de Cliente ejecutivo (ver ClienteCasoWizard::camposProceso()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casos', function (Blueprint $table) {
            $table->string('colitigante_nombre')->nullable()->after('apersonamiento');
            $table->string('colitigante_ci', 30)->nullable()->after('colitigante_nombre');
            $table->string('colitigante_extension', 10)->nullable()->after('colitigante_ci');
        });
    }

    public function down(): void
    {
        Schema::table('casos', function (Blueprint $table) {
            $table->dropColumn(['colitigante_nombre', 'colitigante_ci', 'colitigante_extension']);
        });
    }
};
