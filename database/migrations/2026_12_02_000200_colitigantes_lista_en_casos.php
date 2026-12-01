<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Colitigantes del cliente (codemandados, codemandantes…) como LISTA, para
 * poder cargar varios: [{nombre, ci, extension}]. Lo que hubiera en las
 * columnas sueltas de 2026_12_02_000100 pasa a la lista y esas columnas
 * se eliminan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casos', function (Blueprint $table) {
            $table->json('colitigantes')->nullable()->after('apersonamiento');
        });

        DB::table('casos')->whereNotNull('colitigante_nombre')->orderBy('id')
            ->each(function ($caso) {
                DB::table('casos')->where('id', $caso->id)->update([
                    'colitigantes' => json_encode([[
                        'nombre' => $caso->colitigante_nombre,
                        'ci' => $caso->colitigante_ci,
                        'extension' => $caso->colitigante_extension,
                    ]], JSON_UNESCAPED_UNICODE),
                ]);
            });

        Schema::table('casos', function (Blueprint $table) {
            $table->dropColumn(['colitigante_nombre', 'colitigante_ci', 'colitigante_extension']);
        });
    }

    public function down(): void
    {
        Schema::table('casos', function (Blueprint $table) {
            $table->string('colitigante_nombre')->nullable()->after('apersonamiento');
            $table->string('colitigante_ci', 30)->nullable()->after('colitigante_nombre');
            $table->string('colitigante_extension', 10)->nullable()->after('colitigante_ci');
        });

        DB::table('casos')->whereNotNull('colitigantes')->orderBy('id')
            ->each(function ($caso) {
                $primero = json_decode($caso->colitigantes, true)[0] ?? null;

                if ($primero) {
                    DB::table('casos')->where('id', $caso->id)->update([
                        'colitigante_nombre' => $primero['nombre'] ?? null,
                        'colitigante_ci' => $primero['ci'] ?? null,
                        'colitigante_extension' => $primero['extension'] ?? null,
                    ]);
                }
            });

        Schema::table('casos', function (Blueprint $table) {
            $table->dropColumn('colitigantes');
        });
    }
};
