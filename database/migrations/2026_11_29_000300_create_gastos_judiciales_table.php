<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos judiciales por cliente / caso: lo que el cliente deja para gastos
 * (caja chica, suma) y lo que se gasta (fotocopias, taxi…, resta). El saldo
 * de cada caso es la suma de ambos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gastos_judiciales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('caso_id')->nullable()->constrained('casos')->nullOnDelete();
            // Responsable del gasto (personal).
            $table->foreignId('personal_id')->nullable()->constrained('personal')->nullOnDelete();
            $table->date('fecha');
            // caja_chica (+) | gasto (−)
            $table->string('tipo', 20);
            $table->decimal('monto', 10, 2);
            $table->string('detalle', 500)->nullable();
            $table->boolean('con_recibo')->default(false);
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['caso_id', 'fecha']);
            $table->index(['cliente_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gastos_judiciales');
    }
};
