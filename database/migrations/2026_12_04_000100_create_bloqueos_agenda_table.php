<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horarios bloqueados en la agenda del personal (Agenda › "Bloquear
 * horario"): en ese rango no se le pueden agendar citas (ver ChoqueCitas).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bloqueos_agenda')) {
            return;
        }

        Schema::create('bloqueos_agenda', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personal_id')->constrained('personal')->cascadeOnDelete();
            $table->date('fecha');
            $table->time('hora_desde');
            $table->time('hora_hasta');
            $table->string('motivo', 255);
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['personal_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bloqueos_agenda');
    }
};
