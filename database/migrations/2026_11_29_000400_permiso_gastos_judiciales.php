<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Privilegio nuevo "Gastos judiciales": de entrada lo tienen los roles que
 * ya hacen el seguimiento o cobran pagos (luego se ajusta en Privilegios).
 */
return new class extends Migration
{
    public function up(): void
    {
        $roles = DB::table('permisos_rol')->whereIn('clave', ['seguimiento_diario', 'pagos'])->distinct()->pluck('rol');

        foreach ($roles as $rol) {
            DB::table('permisos_rol')->updateOrInsert(
                ['rol' => $rol, 'clave' => 'gastos_judiciales'],
                ['created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    public function down(): void
    {
        DB::table('permisos_rol')->where('clave', 'gastos_judiciales')->delete();
    }
};
