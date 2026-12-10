<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * N° de plan de pagos de cada cuota: 1 = el plan con que se creó el caso;
 * al reactivar un caso pendiente se agrega un plan nuevo (2, 3…) sin borrar
 * las cuotas del anterior (ver EditCliente::reactivarCasoAction()).
 * casos.reactivaciones: cada reactivación con su fecha, plan y montos
 * (para el desglose del total, ver Caso::desgloseMontos()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planes_pago', function (Blueprint $table) {
            $table->unsignedTinyInteger('plan')->default(1)->after('caso_id');
        });

        Schema::table('casos', function (Blueprint $table) {
            $table->json('reactivaciones')->nullable()->after('monto_patrocinio');
        });
    }

    public function down(): void
    {
        Schema::table('planes_pago', function (Blueprint $table) {
            $table->dropColumn('plan');
        });

        Schema::table('casos', function (Blueprint $table) {
            $table->dropColumn('reactivaciones');
        });
    }
};
