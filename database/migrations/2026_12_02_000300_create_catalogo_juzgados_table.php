<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de juzgados, tribunales y salas del Tribunal Departamental de
 * Justicia de La Paz (La Paz, El Alto y provincias), para elegirlos en
 * "Datos del proceso" en vez de escribirlos (ver CatalogoJuzgados). Se
 * carga con las listas "Lista de juzgados La Paz, El Alto" y "Listado
 * forense de juzgados TDJ La Paz". El nombre completo incluye la sede
 * ("… 3° - La Paz"), que es lo que se guarda en juzgados.juzgado_num; por
 * eso esa columna pasa de 100 a 255 caracteres.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogo_juzgados', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->string('grupo', 120);
            $table->string('sede', 120)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::table('juzgados', function (Blueprint $table) {
            $table->string('juzgado_num', 255)->nullable()->change();
        });

        $ahora = now();
        $orden = 0;
        $filas = [];

        foreach (self::lista() as [$grupo, $sede, $nombre]) {
            $nombreCompleto = $nombre.' - '.$sede;

            if (isset($filas[$nombreCompleto])) {
                continue;
            }

            $filas[$nombreCompleto] = [
                'nombre' => $nombreCompleto,
                'grupo' => $grupo,
                'sede' => $sede,
                'orden' => ++$orden,
                'activo' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        foreach (array_chunk(array_values($filas), 100) as $lote) {
            DB::table('catalogo_juzgados')->insert($lote);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogo_juzgados');
    }

    /** @return array<int, array{0: string, 1: string, 2: string}> [grupo, sede, nombre] */
    private static function lista(): array
    {
        $l = [];
        $serie = function (string $grupo, string $sede, string $base, int $desde, int $hasta, string $sufijo = '') use (&$l) {
            for ($n = $desde; $n <= $hasta; $n++) {
                $l[] = [$grupo, $sede, $base.' '.$n.'°'.$sufijo];
            }
        };
        $uno = function (string $grupo, string $sede, string $nombre) use (&$l) {
            $l[] = [$grupo, $sede, $nombre];
        };

        $vcm = 'Anticorrupción y Contra la Violencia hacia la Mujer';

        // ---- Salas del Tribunal Departamental de Justicia de La Paz ----
        for ($n = 1; $n <= 4; $n++) {
            $uno('Salas Constitucionales', 'La Paz', 'Sala Constitucional N° '.$n);
        }
        for ($n = 1; $n <= 5; $n++) {
            $uno('Salas Civiles', 'La Paz', 'Sala Civil N° '.$n);
        }
        for ($n = 1; $n <= 5; $n++) {
            $uno('Salas Penales', 'La Paz', 'Sala Penal N° '.$n);
        }
        for ($n = 1; $n <= 3; $n++) {
            $uno('Salas Sociales', 'La Paz', 'Sala Social N° '.$n);
        }

        // ---- Civil y Comercial ----
        $serie('Juzgados Públicos Civiles y Comerciales', 'La Paz', 'Juzgado Público Civil y Comercial', 1, 28);
        $uno('Juzgados Públicos Civiles y Comerciales', 'La Paz', 'Juzgado Público Civil y Comercial 1° Zona Sur');
        $serie('Juzgados Públicos Civiles y Comerciales', 'El Alto', 'Juzgado Público Civil y Comercial', 1, 12);

        // ---- Familia ----
        $serie('Juzgados Públicos de Familia', 'La Paz', 'Juzgado Público de Familia', 1, 14);
        $uno('Juzgados Públicos de Familia', 'La Paz', 'Juzgado Público de Familia 1° Zona Sur');
        $serie('Juzgados Públicos de Familia', 'El Alto', 'Juzgado Público de Familia', 1, 9);

        // ---- Niñez y Adolescencia ----
        $serie('Juzgados Públicos de la Niñez y Adolescencia', 'La Paz', 'Juzgado Público de Niñez y Adolescencia', 1, 3);
        $serie('Juzgados Públicos de la Niñez y Adolescencia', 'El Alto', 'Juzgado Público de la Niñez y Adolescencia', 1, 2);

        // ---- Penal: Instrucción, Sentencia y Tribunales (Anticorrupción y VcM) ----
        $g = 'Juzgados de Instrucción Penal, '.$vcm;
        $serie($g, 'La Paz', 'Juzgado de Instrucción Penal, '.$vcm, 1, 16);
        $uno($g, 'La Paz (Zona Sur - Calacoto)', 'Juzgado de Instrucción Penal, '.$vcm.' 1°');
        $serie($g, 'El Alto', 'Juzgado de Instrucción Penal, '.$vcm, 1, 11);

        $g = 'Juzgados de Sentencia Penal, '.$vcm;
        $serie($g, 'La Paz', 'Juzgado de Sentencia Penal, '.$vcm, 1, 25);
        $uno($g, 'La Paz (Zona Sur - Calacoto)', 'Juzgado de Sentencia Penal, '.$vcm.' 1°');
        $serie($g, 'El Alto', 'Juzgado de Sentencia Penal, '.$vcm, 1, 7);

        $g = 'Tribunales de Sentencia Penal, '.$vcm;
        $serie($g, 'La Paz', 'Tribunal de Sentencia Penal, '.$vcm, 1, 6);
        $serie($g, 'El Alto', 'Tribunal de Sentencia Penal, '.$vcm, 1, 4);

        // ---- Penal (listado forense) ----
        $serie('Tribunales de Sentencia Penal', 'La Paz', 'Tribunal de Sentencia', 1, 10);
        $uno('Tribunales de Sentencia Penal', 'La Paz', 'Tribunal de Sentencia de Anticorrupción y Violencia 1°');
        $uno('Tribunales de Sentencia Penal', 'La Paz', 'Tribunal de Sentencia de Anticorrupción 1°');
        $serie('Tribunales de Sentencia Penal', 'El Alto', 'Tribunal de Sentencia', 1, 5);

        $serie('Juzgados de Sentencia Penal', 'La Paz', 'Juzgado de Sentencia Penal', 1, 12);
        $uno('Juzgados de Sentencia Penal', 'La Paz', 'Juzgado de Sentencia Penal 1° Zona Sur');
        $uno('Juzgados de Sentencia Penal', 'La Paz', 'Juzgado de Sentencia Anticorrupción y Violencia contra la Mujer 1°');
        $uno('Juzgados de Sentencia Penal', 'La Paz', 'Juzgado de Sentencia Penal Liquidador 7°');
        $serie('Juzgados de Sentencia Penal', 'El Alto', 'Juzgado de Sentencia Penal', 1, 7);

        $serie('Juzgados de Instrucción Anticorrupción y Violencia contra la Mujer', 'La Paz', 'Juzgado de Instrucción Anticorrupción y Violencia contra la Mujer', 1, 5);
        $serie('Juzgados de Instrucción Anticorrupción y Violencia contra la Mujer', 'El Alto', 'Juzgado de Instrucción Anticorrupción y Violencia contra la Mujer', 1, 4);

        $serie('Juzgados de Instrucción Penal', 'La Paz', 'Juzgado de Instrucción Penal', 1, 11);
        $serie('Juzgados de Instrucción Penal', 'La Paz', 'Juzgado de Instrucción Penal', 1, 2, ' Zona Sur');
        $serie('Juzgados de Instrucción Cautelar Penal', 'El Alto', 'Juzgado de Instrucción Cautelar Penal', 1, 7);

        // ---- Ejecución penal, mixtos y especializados ----
        $serie('Juzgados de Ejecución Penal', 'La Paz', 'Juzgado de Ejecución Penal', 1, 4);
        $uno('Juzgados de Ejecución Penal', 'El Alto (Zona 12 de Octubre)', 'Juzgado de Ejecución Penal 1°');
        $serie('Juzgados Mixtos y Especializados', 'La Paz', 'Juzgado de Sentencia Penal, Trabajo y Seguridad Social', 1, 2, ' (Mixto)');
        $uno('Juzgados Mixtos y Especializados', 'La Paz', 'Juzgado Público Mixto de Pérdida de Dominio 1°');

        // ---- Trabajo y Seguridad Social ----
        $serie('Juzgados de Partido de Trabajo y Seguridad Social', 'La Paz', 'Juzgado de Partido de Trabajo y Seguridad Social', 1, 9);
        $serie('Juzgados de Partido de Trabajo y Seguridad Social', 'El Alto', 'Juzgado de Partido de Trabajo y Seguridad Social', 1, 4);

        // ---- Coactivos fiscales y tributarios ----
        $serie('Juzgados Coactivos Fiscales y Tributarios', 'La Paz', 'Juzgado Administrativo Coactivo Fiscal', 1, 5);
        $uno('Juzgados Coactivos Fiscales y Tributarios', 'El Alto', 'Juzgado Coactivo Fiscal y Tributario 1°');

        // ---- Mixtos de los distritos de El Alto ----
        $mixto = 'Juzgado Público Mixto Civil y Comercial, de Familia, Niñez y Adolescencia e Instrucción Penal';
        foreach ([
            1 => 'Distrito 1 - Santa Rosa',
            2 => 'Distrito 2 - Villa Adela',
            3 => 'Distrito 4 - Estrella de Belén',
            4 => 'Distrito 6 - Alto Lima',
            5 => 'Distrito 7 - Señor de las Lagunas',
            6 => 'Distrito 8 - Senkata',
        ] as $n => $distrito) {
            $uno('Juzgados Públicos Mixtos - Distritos de El Alto', 'El Alto ('.$distrito.')', $mixto.' '.$n.'°');
        }

        // ---- Provincias del departamento de La Paz ----
        $tribunalProv = 'Tribunal de Sentencia Penal 1°, Juzgado de Partido del Trabajo y Seguridad Social y de Sentencia Penal';
        $civilFamilia = 'Juzgado Público Mixto Civil y Comercial y de Familia 1°';
        $ninezInstr = 'Juzgado Público de la Niñez y Adolescencia e Instrucción Penal 1°';
        $mixtoCompleto = 'Juzgado Público Mixto Civil y Comercial, de Familia, de la Niñez y Adolescencia, de Partido del Trabajo y Seguridad Social e Instrucción Penal 1°';
        $mixtoInstr = 'Juzgado Público Mixto Civil y Comercial, de Familia, de la Niñez y Adolescencia e Instrucción Penal 1°';
        $familiaNinezInstr = 'Juzgado Público Mixto de Familia, de la Niñez y Adolescencia e Instrucción Penal 1°';
        $civilTrabajoSent = 'Juzgado Público Civil y Comercial, de Partido del Trabajo y Seguridad Social y de Sentencia Penal 1°';
        $familiaTrabajoSent = 'Juzgado Público Mixto de Familia, de la Niñez y Adolescencia, de Partido del Trabajo y Seguridad Social y de Sentencia Penal 1°';

        $prov = fn (string $provincia) => 'Provincia '.$provincia;

        foreach (['Achacachi' => 'Omasuyos', 'Copacabana' => 'Manco Kapac', 'Sica Sica' => 'Aroma', 'Caranavi' => 'Caranavi'] as $pueblo => $provincia) {
            $uno($prov($provincia), $pueblo, $tribunalProv);
            $uno($prov($provincia), $pueblo, $civilFamilia);
            $uno($prov($provincia), $pueblo, $ninezInstr);
        }
        $uno($prov('Aroma'), 'Patacamaya', $familiaNinezInstr);
        $uno($prov('Aroma'), 'Patacamaya', $civilTrabajoSent);

        $uno($prov('Ingavi'), 'Viacha', 'Juzgado Público de la Niñez y Adolescencia, del Trabajo y Seguridad Social y de Sentencia Penal 1°');
        $uno($prov('Ingavi'), 'Viacha', 'Juzgado Público Civil y Comercial 1°');
        $uno($prov('Ingavi'), 'Viacha', 'Juzgado Público Civil y Comercial y de Familia 2°');
        $uno($prov('Ingavi'), 'Viacha', 'Juzgado de Instrucción Penal 1°');
        $uno($prov('Ingavi'), 'Guaqui', $mixtoInstr);
        $uno($prov('Ingavi'), 'Guaqui', 'Juzgado Público Mixto Civil y Comercial, de Familia, de la Niñez y Adolescencia, de Partido del Trabajo y Seguridad Social y de Sentencia Penal 2°');
        $uno($prov('Ingavi'), 'San Andrés de Machaca', $mixtoCompleto);

        $uno($prov('Larecaja'), 'Sorata', $familiaTrabajoSent);
        $uno($prov('Larecaja'), 'Sorata', 'Juzgado Público Civil y Comercial e Instrucción Penal 1°');
        $uno($prov('Larecaja'), 'Guanay', $mixtoCompleto);

        $uno($prov('Nor Yungas'), 'Coroico', $civilTrabajoSent);
        $uno($prov('Nor Yungas'), 'Coroico', $familiaNinezInstr);

        $uno($prov('Sud Yungas'), 'Chulumani', $familiaNinezInstr);
        $uno($prov('Sud Yungas'), 'Chulumani', $civilTrabajoSent);
        $uno($prov('Sud Yungas'), 'Palos Blancos', 'Juzgado Público Civil y Comercial, de Familia, de la Niñez y Adolescencia e Instrucción Penal 1°');
        $uno($prov('Sud Yungas'), 'La Asunta', $mixtoInstr);

        $uno($prov('Inquisivi'), 'Inquisivi', 'Juzgado Público Mixto Civil y Comercial, de Familia, de la Niñez y Adolescencia, de Partido del Trabajo y Seguridad Social y de Sentencia Penal 1°');
        $uno($prov('Inquisivi'), 'Quime', $mixtoInstr);
        $uno($prov('Inquisivi'), 'Colquiri', $mixtoCompleto);

        $uno($prov('Franz Tamayo'), 'Apolo', 'Juzgado Público Civil y Comercial e Instrucción Penal 1°');
        $uno($prov('Franz Tamayo'), 'Apolo', $familiaTrabajoSent);

        $uno($prov('Muñecas'), 'Chuma', $mixtoCompleto);

        $uno($prov('Los Andes'), 'Pucarani', $civilTrabajoSent);
        $uno($prov('Los Andes'), 'Pucarani', 'Juzgado Público Mixto de Familia, Niñez y Adolescencia e Instrucción Penal 1°');

        $uno($prov('Loayza'), 'Luribay', $mixtoCompleto);
        $uno($prov('Loayza'), 'Sapahaqui', $mixtoCompleto);

        $uno($prov('Camacho'), 'Puerto Acosta', $mixtoCompleto);
        $uno($prov('Camacho'), 'Puerto Carabuco', $mixtoCompleto);
        $uno($prov('Camacho'), 'Moco Moco', $mixtoCompleto);

        $uno($prov('Pacajes'), 'Coro Coro', $familiaTrabajoSent);
        $uno($prov('Pacajes'), 'Coro Coro', 'Juzgado Público Mixto Civil y Comercial e Instrucción Penal 1°');

        $uno($prov('Bautista Saavedra'), 'Charazani', 'Juzgado Público Mixto en lo Civil y Comercial, de Familia, de la Niñez y Adolescencia e Instrucción Penal 1°');
        $uno($prov('Murillo'), 'Achocalla', $mixtoInstr);
        $uno($prov('Abel Iturralde'), 'Ixiamas', $mixtoInstr);

        return $l;
    }
};
