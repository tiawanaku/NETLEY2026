<?php

namespace App\Console\Commands;

use App\Enums\EstadoCuota;
use App\Filament\Admin\Support\ClienteCasoWizard;
use App\Filament\Admin\Support\DatosInstancia;
use App\Filament\Admin\Support\EtapasProceso;
use App\Filament\Admin\Support\PlanPagoRecalculo;
use App\Filament\Admin\Support\SeguimientoProceso;
use App\Models\Caso;
use App\Models\CatalogoFiscalia;
use App\Models\CatalogoJuzgado;
use App\Models\Cliente;
use App\Models\Delito;
use App\Models\GastoJudicial;
use App\Models\Personal;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * SOLO PARA SERVIDORES DE PRUEBA. Crea clientes ejecutivos ficticios con
 * casos completos para revisar pantallas e impresiones: datos personales,
 * apersonamiento, colitigantes, contraparte, juzgado / fiscalía del
 * catálogo, plan de pagos con anticipo y cuotas pagadas, etapa del
 * proceso, actuados solicitados e informes, y gastos judiciales.
 *
 * Usa los mismos procesos del sistema (asistente de Cliente ejecutivo,
 * pago de cuotas, Registrar actuados / actuados realizados), así los datos
 * quedan como si se cargaran a mano.
 *
 * Todo lo creado lleva correo @prueba.netley.test y la nota
 * "[DATOS DE PRUEBA]"; `--borrar` elimina exactamente eso.
 *
 *   php artisan netley:datos-prueba            (pregunta antes de crear)
 *   php artisan netley:datos-prueba --borrar   (elimina los datos de prueba)
 */
class DatosPrueba extends Command
{
    protected $signature = 'netley:datos-prueba
        {--borrar : Elimina los clientes y casos de prueba creados por este comando}
        {--usuario= : Usuario (username) con el que se registran los datos; por defecto, el primer administrador}
        {--sin-preguntar : No pide confirmación (para scripts)}';

    protected $description = 'SOLO SERVIDOR DE PRUEBAS: crea (o con --borrar elimina) clientes y casos ficticios completos';

    private const DOMINIO = '@prueba.netley.test';

    private const NOTA = '[DATOS DE PRUEBA] ';

    public function handle(): int
    {
        $this->warn('Base de datos: '.config('database.connections.'.config('database.default').'.database').'  |  APP_URL: '.config('app.url'));

        if (! $this->option('sin-preguntar')) {
            $accion = $this->option('borrar') ? 'ELIMINAR los datos de prueba' : 'CREAR datos ficticios';
            $respuesta = $this->ask("Esto va a {$accion} en esta base. Úselo SOLO en el servidor de pruebas. Escriba PRUEBAS para continuar");

            if ($respuesta !== 'PRUEBAS') {
                $this->info('Cancelado.');

                return self::SUCCESS;
            }
        }

        return $this->option('borrar') ? $this->borrar() : $this->crear();
    }

    private function crear(): int
    {
        $usuario = $this->option('usuario')
            ? User::where('username', $this->option('usuario'))->first()
            : User::all()->first(fn (User $u) => $u->isAdmin());

        if (! $usuario) {
            $this->error('No se encontró el usuario para registrar los datos.');

            return self::FAILURE;
        }

        auth()->login($usuario);

        if (Cliente::withTrashed()->where('correo', 'like', '%'.self::DOMINIO)->exists()) {
            $this->error('Ya hay datos de prueba cargados. Bórrelos primero con --borrar.');

            return self::FAILURE;
        }

        $abogados = Personal::query()->where('profesion', 'Abogado')->pluck('id')->all()
            ?: Personal::query()->pluck('id')->all();

        if ($abogados === []) {
            $this->error('No hay personal registrado para asignar a los casos.');

            return self::FAILURE;
        }

        $responsables = Personal::query()->pluck('id')->all();

        foreach ($this->clientes() as $i => $c) {
            DB::transaction(function () use ($c, $i, $abogados, $responsables) {
                $cliente = null;

                foreach ($c['casos'] as $j => $caso) {
                    $data = $this->datosAsistente($c, $caso, $i, $abogados);

                    $caso = $cliente
                        ? ClienteCasoWizard::crearParaCliente($cliente, $data)['caso']
                        : ClienteCasoWizard::crear($data)['caso'];

                    $cliente ??= $caso->cliente;

                    $this->completarCaso($caso, $c['casos'][$j], $i + $j, $responsables);
                    $this->line("  Cliente ID {$cliente->numero} · {$cliente->nombre_completo} · Proceso N° {$caso->id} ({$caso->especialidad?->value})");
                }
            });
        }

        $this->info('Listo: datos de prueba creados.');

        return self::SUCCESS;
    }

    /** Datos del asistente de Cliente ejecutivo (pasos 1 a 3). */
    private function datosAsistente(array $c, array $caso, int $i, array $abogados): array
    {
        $inicio = Carbon::today()->subMonths($caso['hace_meses']);
        $delito = Delito::query()->where('area', $caso['materia'])->inRandomOrder()->value('id');

        return [
            // Paso 1: datos personales
            'nombres' => $c['nombres'],
            'ap_paterno' => $c['ap_paterno'],
            'ap_materno' => $c['ap_materno'],
            'ci' => $c['ci'],
            'extension' => $c['extension'],
            'telefono' => '+591 7'.str_pad((string) (1000000 + $i * 13579), 7, '0', STR_PAD_LEFT),
            'whatsapp' => '+591 6'.str_pad((string) (2000000 + $i * 24680), 7, '0', STR_PAD_LEFT),
            'correo' => 'cliente'.($i + 1).self::DOMINIO,
            'fecha_nacimiento' => Carbon::today()->subYears(30 + $i * 3)->subDays($i * 17)->toDateString(),
            'genero' => $c['genero'],
            'pais' => 'Bolivia',
            'provincia' => 'La Paz',
            'ciudad' => $c['ciudad'],
            'zona' => $c['zona'],
            'calles' => $c['calles'],
            'numero_domicilio' => (string) (100 + $i * 37),
            'direccion' => $c['zona'].', '.$c['calles'].' N° '.(100 + $i * 37),
            'indicaciones_domicilio' => 'Portón de color verde, al lado de una tienda.',
            // Paso 2: proceso
            'especialidad' => $caso['materia'],
            'delito_id' => $delito,
            'apersonamiento' => $caso['apersonamiento'],
            'colitigantes' => $caso['colitigantes'] ?? null,
            'descripcion' => self::NOTA.$caso['nota'],
            'personal' => [$abogados[$i % count($abogados)]],
            'fecha_inicio' => $inicio->toDateString(),
            'duracion_meses' => $caso['duracion'],
            'servicio_psicologia' => $caso['psicologia'] ?? false,
            'monto_servicio_psicologia' => ($caso['psicologia'] ?? false) ? 300 : null,
            // Paso 3: pago y plan de cuotas
            'iguala' => $caso['iguala'],
            'anticipo' => $caso['anticipo'],
            'numero_cuotas' => $caso['cuotas'],
            'fecha_primera_cuota' => $inicio->copy()->addMonth()->toDateString(),
            'patrocinio_hih' => false,
            'forma_pago' => 'efectivo',
        ];
    }

    /** Contraparte, juzgado/fiscalía, pagos, etapa, actuados, informes y gastos. */
    private function completarCaso(Caso $caso, array $c, int $n, array $responsables): void
    {
        $caso->update(['contraparte' => $c['contraparte']]);

        // Juzgado / fiscalía del catálogo, como en "Datos del proceso".
        $juzgado = CatalogoJuzgado::query()->where('grupo', $c['grupo_juzgado'])->orderBy('orden')->skip($n)->value('nombre')
            ?? CatalogoJuzgado::query()->orderBy('orden')->skip($n)->value('nombre');
        $fiscalia = $caso->especialidad?->value === 'PENAL'
            ? CatalogoFiscalia::query()->where('grupo', 'like', 'Fiscalías%')->orderBy('orden')->skip($n % 9)->value('nombre')
            : null;

        DatosInstancia::guardar($caso, array_filter([
            'juzgado' => ['juzgado_num' => $juzgado, 'nombre_juez' => $c['juez'], 'secretaria' => 'Lic. '.$c['secretaria']],
            'fiscalia' => $fiscalia ? ['fiscalia_num' => $fiscalia, 'nombre_fiscal' => $c['fiscal'] ?? null, 'secretaria' => null, 'investigador' => 'Sgto. '.$c['secretaria'], 'otro_funcionario' => null] : null,
        ]));
        $caso->juzgados()->update(['num_caso' => $c['nurej']]);
        $caso->fiscalias()->update(['num_caso' => 'FIS-LP-'.$c['nurej']]);
        $caso->update(['caso_tipo' => 'nurej', 'caso_detalle' => $c['nurej']]);

        // Cuotas pagadas (además del anticipo): las primeras N, con recibo.
        foreach ($caso->planesPago()->where('estado', '!=', EstadoCuota::Pagado)->orderBy('numero')->take($c['cuotas_pagadas'])->get() as $k => $cuota) {
            PlanPagoRecalculo::pagarCuota($cuota, (float) $cuota->monto, [
                'tipo_pago' => 'a_cuenta',
                'forma_pago' => $k % 2 ? 'banco' : 'efectivo',
                'banco' => $k % 2 ? 'Banco Unión' : null,
                'nro_cheque' => null,
                'fecha_pago' => Carbon::parse($cuota->fecha)->toDateString(),
                'sucursal' => 'LA PAZ',
            ]);
        }

        // Etapa del proceso.
        $etapas = array_keys(EtapasProceso::opciones($caso));
        if ($etapas !== []) {
            SeguimientoProceso::actualizarEtapa($caso->fresh(), $etapas[min($c['etapa'], count($etapas) - 1)]);
        }

        // Actuados solicitados (Registrar actuados), en la instancia del juzgado.
        $caso = $caso->fresh();
        $instancia = array_key_first(SeguimientoProceso::opcionesInstancia($caso));
        $hoy = Carbon::today();
        $responsable = fn (int $k) => $responsables[($n + $k) % count($responsables)];

        SeguimientoProceso::guardarSeguimiento($caso, [
            'fecha_seguimiento' => $hoy->copy()->subDays(6)->toDateString(),
            'etapa_proceso' => SeguimientoProceso::ultimo($caso)?->etapa_proceso,
            'instancia' => $instancia,
            'actuados' => [
                ['tipo' => 'Memorial', 'detalle' => 'Presentar memorial solicitando '.$c['solicitud'], 'fecha' => $hoy->copy()->subDays(3)->toDateString(), 'hora' => '09:30', 'alarma' => false, 'personal_id' => $responsable(0)],
                ['tipo' => 'Audiencia', 'detalle' => 'Asistir a audiencia de '.$c['audiencia'], 'fecha' => $hoy->copy()->addDays(4 + $n)->toDateString(), 'hora' => '15:00', 'alarma' => true, 'personal_id' => $responsable(1)],
                ['tipo' => 'Revisión de expediente', 'detalle' => 'Revisar el cuaderno y sacar fotocopias de las últimas fojas', 'fecha' => $hoy->copy()->addDays(1)->toDateString(), 'hora' => '10:00', 'alarma' => false, 'personal_id' => $responsable(2)],
            ],
        ]);

        // Informe (Registrar actuados realizados): el memorial concluido y la
        // revisión que queda pendiente; la audiencia sigue sin informe.
        $pendientes = $caso->actuados()->pendientes()->orderBy('id')->get();
        $memorial = $pendientes->firstWhere('tipo', 'Memorial');
        $revision = $pendientes->firstWhere('tipo', 'Revisión de expediente');

        SeguimientoProceso::guardarInforme($caso, [
            'fecha_seguimiento' => $hoy->toDateString(),
            'etapa_proceso' => SeguimientoProceso::ultimo($caso)?->etapa_proceso,
            'actuados' => array_values(array_filter([
                $memorial ? ['origen_id' => $memorial->id, 'tipo' => 'Memorial', 'detalle' => 'Memorial presentado en ventanilla, con cargo de recepción', 'fecha' => $hoy->copy()->subDays(2)->toDateString(), 'hora' => '11:15', 'pendiente' => false, 'alarma' => false, 'personal_id' => $responsable(0)] : null,
                $revision ? ['origen_id' => $revision->id, 'tipo' => 'Revisión de expediente', 'detalle' => 'El expediente estaba en despacho; volver el lunes', 'fecha' => $hoy->toDateString(), 'hora' => '10:40', 'pendiente' => true, 'alarma' => true, 'personal_id' => $responsable(2)] : null,
            ])),
        ]);

        // Gastos judiciales: ingreso del cliente y gastos, varios responsables y fechas.
        foreach ($c['gastos'] as $k => [$tipo, $monto, $detalle, $haceDias]) {
            GastoJudicial::create([
                'cliente_id' => $caso->cliente_id,
                'caso_id' => $caso->id,
                'personal_id' => $responsable($k),
                'fecha' => $hoy->copy()->subDays($haceDias)->toDateString(),
                'tipo' => $tipo,
                'monto' => $monto,
                'detalle' => $detalle,
                'con_recibo' => $k % 2 === 0,
                'registrado_por' => auth()->id(),
            ]);
        }
    }

    private function borrar(): int
    {
        $clientes = Cliente::withTrashed()->where('correo', 'like', '%'.self::DOMINIO)->get();

        if ($clientes->isEmpty()) {
            $this->info('No hay datos de prueba para borrar.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($clientes) {
            $casos = Caso::withTrashed()->whereIn('cliente_id', $clientes->modelKeys())->pluck('id');

            GastoJudicial::query()->whereIn('cliente_id', $clientes->modelKeys())->delete();
            DB::table('actuados_caso')->whereIn('caso_id', $casos)->whereNotNull('origen_id')->delete();
            DB::table('actuados_caso')->whereIn('caso_id', $casos)->delete();

            if (\Illuminate\Support\Facades\Schema::hasTable('pago_correcciones')) {
                DB::table('pago_correcciones')->whereIn('pago_id', DB::table('pagos')->whereIn('caso_id', $casos)->pluck('id'))->delete();
            }

            DB::table('consultas')->whereIn('caso_id', $casos)->update(['caso_id' => null]);

            foreach (['seguimientos_agendados', 'seguimientos_caso', 'informes_cierre_caso', 'fiscalias', 'juzgados', 'otros_seguimientos', 'planes_pago', 'pagos', 'documentos_cliente', 'citas', 'caso_personal', 'caso_delito_denunciado'] as $tabla) {
                if (\Illuminate\Support\Facades\Schema::hasTable($tabla) && \Illuminate\Support\Facades\Schema::hasColumn($tabla, 'caso_id')) {
                    DB::table($tabla)->whereIn('caso_id', $casos)->delete();
                }
            }

            DB::table('casos')->whereIn('id', $casos)->delete();
            DB::table('clientes')->whereIn('id', $clientes->modelKeys())->delete();
        });

        $this->info("Eliminados {$clientes->count()} clientes de prueba con sus casos.");

        return self::SUCCESS;
    }

    /** Clientes ficticios y sus casos (nombres inventados). */
    private function clientes(): array
    {
        $gastosTipicos = fn (int $base) => [
            ['caja_chica', 300 + $base, 'Depósito del cliente para gastos judiciales', 20],
            ['gasto', 25, 'Fotocopias del expediente', 15],
            ['gasto', 40, 'Timbres y valores judiciales', 15],
            ['gasto', 30, 'Pasajes al juzgado', 8],
            ['gasto', 60, 'Notificación por cédula', 3],
        ];

        return [
            [
                'nombres' => 'Lucía Fernanda', 'ap_paterno' => 'Quispe', 'ap_materno' => 'Mamani', 'ci' => '9100101', 'extension' => 'LP', 'genero' => 'Femenino',
                'ciudad' => 'La Paz', 'zona' => 'Sopocachi', 'calles' => 'Av. 6 de Agosto',
                'casos' => [[
                    'materia' => 'PENAL', 'apersonamiento' => 'Denunciante', 'hace_meses' => 5, 'duracion' => 12, 'iguala' => 6000, 'anticipo' => 1500, 'cuotas' => 6, 'cuotas_pagadas' => 2, 'etapa' => 2, 'psicologia' => true,
                    'colitigantes' => [['nombre' => 'Rosa Quispe Mamani', 'ci' => '9100102-1A', 'extension' => 'LP']],
                    'contraparte' => [['nombre' => 'Marco Antonio Vargas Rojas', 'ci' => '6200301', 'abogado' => 'Dr. Julio César Paredes', 'telefono' => '71234567']],
                    'grupo_juzgado' => 'Juzgados de Instrucción Penal, Anticorrupción y Contra la Violencia hacia la Mujer', 'juez' => 'Dra. Carmen Rosa Aliaga', 'secretaria' => 'Patricia Choque', 'fiscal' => 'Dr. Ramiro Torrez Gutiérrez',
                    'nurej' => '201911223', 'nota' => 'Denuncia por violencia familiar; se solicitan medidas de protección.', 'solicitud' => 'medidas de protección', 'audiencia' => 'medidas cautelares',
                    'gastos' => $gastosTipicos(0),
                ]],
            ],
            [
                'nombres' => 'Jorge Luis', 'ap_paterno' => 'Mendoza', 'ap_materno' => 'Calle', 'ci' => '9100201', 'extension' => 'LP', 'genero' => 'Masculino',
                'ciudad' => 'El Alto', 'zona' => 'Villa Adela', 'calles' => 'Calle 5',
                'casos' => [[
                    'materia' => 'PENAL', 'apersonamiento' => 'Denunciado', 'hace_meses' => 8, 'duracion' => 18, 'iguala' => 9000, 'anticipo' => 2000, 'cuotas' => 8, 'cuotas_pagadas' => 4, 'etapa' => 3,
                    'contraparte' => [
                        ['nombre' => 'Ana María Ticona Laura', 'ci' => '5300402', 'abogado' => 'Dra. Silvia Mamani', 'telefono' => '72345678'],
                        ['nombre' => 'Carlos Ticona Laura', 'ci' => '5300403', 'abogado' => 'Dra. Silvia Mamani', 'telefono' => '72345679'],
                    ],
                    'grupo_juzgado' => 'Juzgados de Instrucción Penal, Anticorrupción y Contra la Violencia hacia la Mujer', 'juez' => 'Dr. Hugo Condori', 'secretaria' => 'Gabriela Apaza', 'fiscal' => 'Dra. Marisol Flores',
                    'nurej' => '201922334', 'nota' => 'Defensa en proceso por estafa; se presentó declaración informativa.', 'solicitud' => 'fotocopias legalizadas', 'audiencia' => 'cesación de detención',
                    'gastos' => $gastosTipicos(200),
                ]],
            ],
            [
                'nombres' => 'María Elena', 'ap_paterno' => 'Rojas', 'ap_materno' => 'Villca', 'ci' => '9100301', 'extension' => 'CB', 'genero' => 'Femenino',
                'ciudad' => 'La Paz', 'zona' => 'Miraflores', 'calles' => 'Av. Busch',
                'casos' => [[
                    'materia' => 'FAMILIA', 'apersonamiento' => 'Demandante', 'hace_meses' => 3, 'duracion' => 6, 'iguala' => 3500, 'anticipo' => 1000, 'cuotas' => 4, 'cuotas_pagadas' => 1, 'etapa' => 1,
                    'contraparte' => [['nombre' => 'Fernando Huanca Poma', 'ci' => '4400503', 'abogado' => 'Dr. Raúl Gutiérrez', 'telefono' => '73456789']],
                    'grupo_juzgado' => 'Juzgados Públicos de Familia', 'juez' => 'Dra. Elizabeth Ríos', 'secretaria' => 'Mónica Laura',
                    'nurej' => '202033445', 'nota' => 'Demanda de asistencia familiar para dos hijos menores.', 'solicitud' => 'citación al demandado', 'audiencia' => 'conciliación',
                    'gastos' => $gastosTipicos(100),
                ]],
            ],
            [
                'nombres' => 'Roberto Carlos', 'ap_paterno' => 'Aguilar', 'ap_materno' => 'Chura', 'ci' => '9100401', 'extension' => 'LP', 'genero' => 'Masculino',
                'ciudad' => 'La Paz', 'zona' => 'Achumani', 'calles' => 'Calle 16',
                'casos' => [
                    [
                        'materia' => 'CIVIL', 'apersonamiento' => 'Demandado', 'hace_meses' => 6, 'duracion' => 12, 'iguala' => 5000, 'anticipo' => 1200, 'cuotas' => 5, 'cuotas_pagadas' => 3, 'etapa' => 2,
                        'colitigantes' => [
                            ['nombre' => 'Sandra Aguilar Chura', 'ci' => '9100402', 'extension' => 'LP'],
                            ['nombre' => 'Pablo Aguilar Chura', 'ci' => null, 'extension' => 'LP'],
                        ],
                        'contraparte' => [['nombre' => 'Inmobiliaria Los Andes S.R.L.', 'ci' => 'NIT 1023456', 'abogado' => 'Dr. Mario Salinas', 'telefono' => '2241234']],
                        'grupo_juzgado' => 'Juzgados Públicos Civiles y Comerciales', 'juez' => 'Dr. Gonzalo Quiroga', 'secretaria' => 'Verónica Mamani',
                        'nurej' => '202144556', 'nota' => 'Demanda de desalojo de inmueble; se contestó la demanda.', 'solicitud' => 'apertura de término de prueba', 'audiencia' => 'inspección ocular',
                        'gastos' => $gastosTipicos(150),
                    ],
                    [
                        'materia' => 'CIVIL', 'apersonamiento' => 'Demandante', 'hace_meses' => 2, 'duracion' => 8, 'iguala' => 2800, 'anticipo' => 800, 'cuotas' => 3, 'cuotas_pagadas' => 0, 'etapa' => 0,
                        'contraparte' => [['nombre' => 'Teodoro Limachi Cruz', 'ci' => '3300704', 'abogado' => null, 'telefono' => '74567890']],
                        'grupo_juzgado' => 'Juzgados Públicos Civiles y Comerciales', 'juez' => 'Dra. Liliana Medina', 'secretaria' => 'Rocío Paz',
                        'nurej' => '202255667', 'nota' => 'Cobro de deuda por préstamo documentado.', 'solicitud' => 'embargo preventivo', 'audiencia' => 'audiencia preliminar',
                        'gastos' => [['caja_chica', 200, 'Depósito del cliente para gastos judiciales', 10], ['gasto', 45, 'Certificado de propiedad', 5]],
                    ],
                ],
            ],
            [
                'nombres' => 'Carmen', 'ap_paterno' => 'Huanca', 'ap_materno' => 'Tola', 'ci' => '9100501', 'extension' => 'OR', 'genero' => 'Femenino',
                'ciudad' => 'El Alto', 'zona' => 'Ciudad Satélite', 'calles' => 'Av. Satélite',
                'casos' => [[
                    'materia' => 'LABORAL', 'apersonamiento' => 'Demandante', 'hace_meses' => 4, 'duracion' => 10, 'iguala' => 4000, 'anticipo' => 1000, 'cuotas' => 4, 'cuotas_pagadas' => 2, 'etapa' => 1,
                    'colitigantes' => [['nombre' => 'Julia Mamani Tola', 'ci' => '9100502', 'extension' => 'LP']],
                    'contraparte' => [['nombre' => 'Textiles Illimani S.A.', 'ci' => 'NIT 2034567', 'abogado' => 'Dr. Enrique Soliz', 'telefono' => '2287654']],
                    'grupo_juzgado' => 'Juzgados de Partido de Trabajo y Seguridad Social', 'juez' => 'Dr. Wilfredo Ticona', 'secretaria' => 'Nancy Quispe',
                    'nurej' => '202366778', 'nota' => 'Pago de beneficios sociales por despido injustificado.', 'solicitud' => 'liquidación de beneficios', 'audiencia' => 'conciliación laboral',
                    'gastos' => $gastosTipicos(50),
                ]],
            ],
            [
                'nombres' => 'Diego Alejandro', 'ap_paterno' => 'Flores', 'ap_materno' => 'Ramos', 'ci' => '9100601', 'extension' => 'SC', 'genero' => 'Masculino',
                'ciudad' => 'La Paz', 'zona' => 'San Pedro', 'calles' => 'Calle Colombia',
                'casos' => [[
                    'materia' => 'PENAL', 'apersonamiento' => 'Denunciante', 'hace_meses' => 10, 'duracion' => 24, 'iguala' => 12000, 'anticipo' => 3000, 'cuotas' => 10, 'cuotas_pagadas' => 6, 'etapa' => 5,
                    'contraparte' => [['nombre' => 'Desconocidos', 'ci' => null, 'abogado' => null, 'telefono' => null]],
                    'grupo_juzgado' => 'Juzgados de Sentencia Penal, Anticorrupción y Contra la Violencia hacia la Mujer', 'juez' => 'Dra. Pamela Arce', 'secretaria' => 'Sonia Cruz', 'fiscal' => 'Dr. Edwin Mollo',
                    'nurej' => '201877889', 'nota' => 'Robo agravado a domicilio; el caso está en juicio oral.', 'solicitud' => 'ampliación de declaración', 'audiencia' => 'juicio oral',
                    'gastos' => $gastosTipicos(400),
                ]],
            ],
            [
                'nombres' => 'Patricia', 'ap_paterno' => 'Choque', 'ap_materno' => 'Alanoca', 'ci' => '9100701', 'extension' => 'LP', 'genero' => 'Femenino',
                'ciudad' => 'La Paz', 'zona' => 'Obrajes', 'calles' => 'Calle 3',
                'casos' => [[
                    'materia' => 'FAMILIA', 'apersonamiento' => 'Demandado', 'hace_meses' => 1, 'duracion' => 6, 'iguala' => 3000, 'anticipo' => 1000, 'cuotas' => 3, 'cuotas_pagadas' => 0, 'etapa' => 0,
                    'contraparte' => [['nombre' => 'Gustavo Pérez Nina', 'ci' => '6600805', 'abogado' => 'Dra. Lorena Vega', 'telefono' => '75678901']],
                    'grupo_juzgado' => 'Juzgados Públicos de Familia', 'juez' => 'Dr. Néstor Calle', 'secretaria' => 'Ruth Mamani',
                    'nurej' => '202488990', 'nota' => 'Divorcio; se pide guarda de los hijos.', 'solicitud' => 'informe psicosocial', 'audiencia' => 'audiencia de divorcio',
                    'gastos' => [['caja_chica', 150, 'Depósito del cliente para gastos judiciales', 2], ['gasto', 35, 'Fotocopias legalizadas', 1]],
                ]],
            ],
            [
                'nombres' => 'Fernando', 'ap_paterno' => 'Laura', 'ap_materno' => 'Cusi', 'ci' => '9100801', 'extension' => 'PT', 'genero' => 'Masculino',
                'ciudad' => 'El Alto', 'zona' => 'Senkata', 'calles' => 'Av. 6 de Marzo',
                'casos' => [[
                    'materia' => 'CIVIL', 'apersonamiento' => 'Demandante', 'hace_meses' => 7, 'duracion' => 12, 'iguala' => 4500, 'anticipo' => 1500, 'cuotas' => 5, 'cuotas_pagadas' => 5, 'etapa' => 3,
                    'contraparte' => [['nombre' => 'Luis Alberto Nina Poma', 'ci' => '4500906', 'abogado' => 'Dr. Iván Copa', 'telefono' => '76789012']],
                    'grupo_juzgado' => 'Juzgados Públicos Civiles y Comerciales', 'juez' => 'Dr. Álvaro Siles', 'secretaria' => 'Elena Ticona',
                    'nurej' => '202199001', 'nota' => 'Usucapión de terreno en El Alto; plan de pagos cancelado.', 'solicitud' => 'inspección del terreno', 'audiencia' => 'lectura de sentencia',
                    'gastos' => $gastosTipicos(250),
                ]],
            ],
        ];
    }
}
