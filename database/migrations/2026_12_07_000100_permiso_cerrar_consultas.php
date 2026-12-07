<?php

use App\Enums\Rol;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Privilegio nuevo "Cerrar consultas, anular citas y pasar a cliente
 * ejecutivo" (ficha del agendado › Cerrar consulta), separado de "Editar
 * registros existentes": quien lo tiene cierra / anula / asciende, pero no
 * edita datos. De entrada lo tienen los abogados (luego se ajusta en
 * Privilegios).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('permisos_rol')->updateOrInsert(
            ['rol' => Rol::Abogado->value, 'clave' => 'cerrar_consultas'],
            ['created_at' => now(), 'updated_at' => now()],
        );
    }

    public function down(): void
    {
        DB::table('permisos_rol')->where('clave', 'cerrar_consultas')->delete();
    }
};
