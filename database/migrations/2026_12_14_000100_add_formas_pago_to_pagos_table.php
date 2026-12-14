<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Desglose del pago por forma (efectivo, QR, cheque, transferencia), cada
 * una con su monto: [{"forma":"efectivo","monto":100}, ...]. forma_pago
 * sigue guardando la forma única, o "mixto" si se combinaron varias.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            if (! Schema::hasColumn('pagos', 'formas_pago')) {
                $table->json('formas_pago')->nullable()->after('forma_pago');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            if (Schema::hasColumn('pagos', 'formas_pago')) {
                $table->dropColumn('formas_pago');
            }
        });
    }
};
