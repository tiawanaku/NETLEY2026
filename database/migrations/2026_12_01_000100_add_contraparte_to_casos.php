<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contraparte del caso (demandante/s si el cliente es demandado, etc.):
 * lista de personas [{nombre, ci, abogado, telefono}] — ver CasoForm.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casos', function (Blueprint $table) {
            $table->json('contraparte')->nullable()->after('apersonamiento');
        });
    }

    public function down(): void
    {
        Schema::table('casos', function (Blueprint $table) {
            $table->dropColumn('contraparte');
        });
    }
};
