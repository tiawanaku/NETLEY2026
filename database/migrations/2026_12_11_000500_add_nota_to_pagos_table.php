<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nota opcional del pago (último campo de "Pagar cuota"); se imprime en el
 * recibo debajo de "Por concepto de".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            if (! Schema::hasColumn('pagos', 'nota')) {
                $table->string('nota', 255)->nullable()->after('sucursal');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            if (Schema::hasColumn('pagos', 'nota')) {
                $table->dropColumn('nota');
            }
        });
    }
};
