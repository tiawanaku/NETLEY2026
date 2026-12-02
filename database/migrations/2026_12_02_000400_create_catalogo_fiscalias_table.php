<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de fiscalías (Ministerio Público) para elegirlas en "Datos del
 * proceso", igual que el de juzgados (ver CatalogoJuzgados). Arranca con
 * una lista inicial de unidades especializadas de La Paz y El Alto, para
 * revisar y completar ("+" en la lista agrega al catálogo). Lo ya
 * escrito a mano en fiscalias.fiscalia_num también se carga. La columna
 * pasa de 100 a 255 caracteres, como juzgado_num.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogo_fiscalias', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->string('grupo', 120);
            $table->string('sede', 120)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::table('fiscalias', function (Blueprint $table) {
            $table->string('fiscalia_num', 255)->nullable()->change();
        });

        // Lista oficial por materia especializada (documento "Listado por
        // materia especializada" entregado por el despacho), para La Paz y
        // El Alto.
        $unidades = [
            'Fiscalía Especializada en Delitos Contra la Vida e Integridad Personal',
            'Fiscalía Especializada en Delitos en Razón de Género y Juvenil',
            'Fiscalía Especializada en Delitos de Corrupción, Tributarios, Aduaneros y Legitimación de Ganancias Ilícitas',
            'Fiscalía Especializada en Delitos Patrimoniales',
            'Fiscalía Especializada en Delitos de Narcotráfico, Pérdida de Dominio, Financiamiento al Terrorismo y Legitimación de Ganancias Ilícitas',
            'Fiscalía Especializada en Delitos Ambientales (Medioambiente)',
            'Fiscalía Especializada en Delitos Contra las Personas (Otros delitos)',
            'Unidad de Análisis y Solución Temprana (Conciliación)',
            'Unidad de Litigación',
        ];

        $ahora = now();
        $orden = 0;
        $filas = [];
        $fila = function (string $nombre, string $grupo, ?string $sede) use (&$filas, &$orden, $ahora) {
            $filas[$nombre] ??= ['nombre' => $nombre, 'grupo' => $grupo, 'sede' => $sede, 'orden' => ++$orden, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora];
        };

        foreach (['La Paz', 'El Alto'] as $sede) {
            foreach ($unidades as $unidad) {
                $fila($unidad.' - '.$sede, 'Fiscalías - '.$sede, $sede);
            }
        }

        // Asientos fiscales de provincia (fiscalia.gob.bo y prensa): no
        // están en la lista oficial por materia; se conservan para elegirlos.

        foreach ([
            'Achacachi' => 'Omasuyos',
            'Copacabana' => 'Manco Kapac',
            'Sica Sica' => 'Aroma',
            'Caranavi' => 'Caranavi',
            'Sorata' => 'Larecaja',
            'Teoponte' => 'Larecaja',
            'Quime' => 'Inquisivi',
            'Luribay' => 'Loayza',
            'Palos Blancos' => 'Sud Yungas',
            'Achocalla' => 'Murillo',
            'Puerto Mayor de Carabuco' => 'Camacho',
        ] as $pueblo => $provincia) {
            $fila('Asiento Fiscal de '.$pueblo.' - Provincia '.$provincia, 'Asientos fiscales - Provincias', $pueblo);
        }

        // Lo que ya se escribió a mano en los casos.
        foreach (DB::table('fiscalias')->whereNotNull('fiscalia_num')->where('fiscalia_num', '!=', '')->distinct()->pluck('fiscalia_num') as $nombre) {
            $nombre = trim($nombre);
            $filas[$nombre] ??= ['nombre' => $nombre, 'grupo' => 'Agregados por el despacho', 'sede' => null, 'orden' => ++$orden, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora];
        }

        DB::table('catalogo_fiscalias')->insert(array_values($filas));
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogo_fiscalias');
    }
};
