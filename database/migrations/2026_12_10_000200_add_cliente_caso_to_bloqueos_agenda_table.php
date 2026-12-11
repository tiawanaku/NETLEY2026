<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda › "Bloquear horario": el bloqueo puede indicar para qué cliente y
 * caso es (ID cliente → nombre → caso). Ambos opcionales: un bloqueo por
 * viaje o reunión interna no tiene cliente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bloqueos_agenda', function (Blueprint $table) {
            if (! Schema::hasColumn('bloqueos_agenda', 'cliente_id')) {
                $table->foreignId('cliente_id')->nullable()->after('personal_id')->constrained('clientes')->nullOnDelete();
            }
            if (! Schema::hasColumn('bloqueos_agenda', 'caso_id')) {
                $table->foreignId('caso_id')->nullable()->after('cliente_id')->constrained('casos')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('bloqueos_agenda', function (Blueprint $table) {
            if (Schema::hasColumn('bloqueos_agenda', 'caso_id')) {
                $table->dropConstrainedForeignId('caso_id');
            }
            if (Schema::hasColumn('bloqueos_agenda', 'cliente_id')) {
                $table->dropConstrainedForeignId('cliente_id');
            }
        });
    }
};
