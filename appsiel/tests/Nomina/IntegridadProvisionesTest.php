<?php

use App\Contabilidad\ContabMovimiento;
use App\CxP\CxpMovimiento;
use App\Http\Controllers\Nomina\ConsolidadoPrestacionesController;
use App\Nomina\ConsolidadoPrestacionesSociales;
use App\Nomina\NomContrato;
use App\Nomina\Services\ContabilizacionProvisionNomina;
use App\Nomina\Services\PeriodoPrestaciones;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Real Eloquent and SQLite, with no production connection or application .env. */
class IntegridadProvisionesTest extends TestCase
{
    public function setUp()
    {
        parent::setUp();
        $this->crearEsquema();
        $this->app->register('Illuminate\Hashing\HashServiceProvider');
        Auth::setUser(new GenericUser(['id' => 1, 'empresa_id' => 1, 'email' => 'prueba@example.test']));
        config(['contabilidad.tercero_default_cierre_ejercicio' => 1]);
        DB::table('core_empresas')->insert([['id' => 1], ['id' => 2]]);
        DB::table('core_terceros')->insert([
            ['id' => 1, 'core_empresa_id' => 1, 'numero_identificacion' => '1', 'descripcion' => 'Prueba 1'],
            ['id' => 2, 'core_empresa_id' => 2, 'numero_identificacion' => '2', 'descripcion' => 'Prueba 2']
        ]);
        DB::table('nom_contratos')->insert([
            ['id' => 1, 'core_tercero_id' => 1, 'grupo_empleado_id' => 1, 'fecha_ingreso' => '2026-06-01',
                'contrato_hasta' => '2027-06-01', 'estado' => 'Activo', 'tipo_cotizante' => '1', 'sueldo' => 3000000],
            ['id' => 2, 'core_tercero_id' => 2, 'grupo_empleado_id' => 1, 'fecha_ingreso' => '2026-06-01',
                'contrato_hasta' => '2027-06-01', 'estado' => 'Activo', 'tipo_cotizante' => '1', 'sueldo' => 3000000]
        ]);
        DB::table('core_tipos_docs_apps')->insert(['id' => 15, 'estado' => 'Activo', 'prefijo' => 'NI']);
        DB::table('contab_cuentas')->insert([
            ['id' => 10, 'core_empresa_id' => 1, 'codigo' => '510530', 'descripcion' => 'Gasto', 'estado' => 'Activo'],
            ['id' => 20, 'core_empresa_id' => 1, 'codigo' => '261005', 'descripcion' => 'Pasivo', 'estado' => 'Activo']
        ]);
        DB::table('nom_agrupaciones_conceptos')->insert(['id' => 1, 'core_empresa_id' => 1]);
        foreach (['vacaciones', 'prima_legal', 'cesantias', 'intereses_cesantias'] as $i => $tipo) {
            DB::table('nom_parametros_liquidacion_prestaciones_sociales')->insert([
                'concepto_prestacion' => $tipo, 'grupo_empleado_id' => 1, 'contab_cuenta_db_id' => 10,
                'contab_cuenta_cr_id' => 20, 'nom_concepto_id' => $i + 1, 'nom_agrupacion_id' => 1,
                'base_liquidacion' => 'sueldo', 'dias_a_liquidar' => 15
            ]);
        }
        $this->consolidados(1);
    }

    public function tearDown()
    {
        ContabMovimiento::flushEventListeners();
        CxpMovimiento::flushEventListeners();
        parent::tearDown();
    }

    public function test_contabilizar_repetir_retirar_y_recontabilizar_conserva_integridad()
    {
        $header = $this->servicio()->contabilizar();
        $this->assertEquals(400, $header->valor_total);
        $this->assertEquals(8, DB::table('contab_movimientos')->count());
        $this->assertEquals(8, DB::table('contab_doc_registros')->count());
        $this->assertEquals(4, DB::table('cxp_movimientos')->count());
        $this->assertEquals(0, DB::table('contab_movimientos')->sum('valor_saldo'));
        $this->assertEquals(4, ConsolidadoPrestacionesSociales::where('estado', 'Contabilizado')->count());
        $this->assertEquals($header->id, $this->servicio('2026-06-30')->contabilizar()->id);
        $this->assertEquals(1, DB::table('nom_contabilizaciones_procesos')->count());
        $this->assertEquals('ok', $this->servicio()->retirar_contabilizacion('2026-06-30'));
        $this->assertEquals('Anulado', DB::table('contab_doc_encabezados')->where('id', $header->id)->value('estado'));
        $this->assertEquals(8, DB::table('contab_doc_registros')->where('estado', 'Anulado')->count());
        $this->assertEquals(0, DB::table('contab_movimientos')->count());
        $this->assertEquals(0, DB::table('cxp_movimientos')->count());
        $this->assertEquals(4, ConsolidadoPrestacionesSociales::where('estado', 'Activo')->count());
        $nuevo = $this->servicio()->contabilizar();
        $this->assertNotEquals($header->consecutivo, $nuevo->consecutivo);
        $this->assertEquals(8, DB::table('contab_movimientos')->count());
    }

    public function test_un_credito_sin_cuenta_rechaza_todo_el_comprobante()
    {
        DB::table('nom_parametros_liquidacion_prestaciones_sociales')->where('concepto_prestacion', 'cesantias')
            ->update(['contab_cuenta_cr_id' => 999]);
        $this->rechazaSinEscrituras(function () { $this->servicio()->contabilizar(); });
    }

    public function test_fallo_en_segunda_partida_revierte_encabezado_proceso_contador_y_movimientos()
    {
        $n = 0;
        ContabMovimiento::creating(function () use (&$n) {
            if (++$n === 2) { throw new RuntimeException('Fallo simulado'); }
        });
        $this->rechazaSinEscrituras(function () { $this->servicio()->contabilizar(); });
        $this->assertEquals(0, DB::table('core_consecutivos_documentos')->count());
        ContabMovimiento::flushEventListeners();
        $this->assertEquals(1, $this->servicio()->contabilizar()->consecutivo);
    }

    public function test_fallo_en_cxp_revierte_tambien_el_asiento()
    {
        CxpMovimiento::creating(function () { throw new RuntimeException('Fallo CxP simulado'); });
        $this->rechazaSinEscrituras(function () { $this->servicio()->contabilizar(); });
    }

    public function test_verificacion_final_detecta_una_cxp_cancelada_por_un_observador()
    {
        CxpMovimiento::creating(function () { return false; });
        $this->rechazaSinEscrituras(function () { $this->servicio()->contabilizar(); });
    }

    public function test_no_contabiliza_otra_empresa_ni_acepta_cuentas_ajenas()
    {
        $this->consolidados(2);
        $this->servicio()->contabilizar();
        $this->assertEquals(8, DB::table('contab_movimientos')->count());
        $this->assertEquals(0, DB::table('contab_movimientos')->where('core_empresa_id', '<>', 1)->count());
        $this->assertEquals(4, ConsolidadoPrestacionesSociales::where('nom_contrato_id', 2)->where('estado', 'Activo')->count());
        $this->servicio()->retirar_contabilizacion('2026-06-30');
        DB::table('contab_cuentas')->where('id', 20)->update(['core_empresa_id' => 2]);
        try { $this->servicio()->contabilizar(); $this->fail('Debió rechazar la cuenta ajena'); }
        catch (RuntimeException $error) { $this->assertEquals(0, DB::table('contab_movimientos')->count()); }
    }

    public function test_retiro_no_toca_regularizacion_migrada()
    {
        $header = $this->servicio()->contabilizar();
        DB::table('contab_doc_encabezados')->where('id', $header->id)->update(['documento_soporte' => 'PROV-NOM-2026-06']);
        $this->assertContains('migrado', $this->servicio()->retirar_contabilizacion('2026-06-30'));
        $this->assertEquals(8, DB::table('contab_movimientos')->count());
    }

    public function test_retiro_rechaza_abonos_y_meses_contabilizados_posteriores()
    {
        $header = $this->servicio()->contabilizar();
        DB::table('cxp_abonos')->insert(['core_empresa_id' => 1, 'doc_cxp_transacc_id' => 9,
            'doc_cxp_tipo_doc_id' => 15, 'doc_cxp_consecutivo' => $header->consecutivo]);
        $this->assertContains('abonos', $this->servicio()->retirar_contabilizacion('2026-06-30'));
        DB::table('cxp_abonos')->delete();
        DB::table('nom_contabilizaciones_procesos')->insert(['core_empresa_id' => 1,
            'proceso_contabilizado' => 'provision_prestaciones_sociales', 'fecha' => '2026-07-30']);
        $this->assertContains('posteriores', $this->servicio()->retirar_contabilizacion('2026-06-30'));
        $this->assertEquals(8, DB::table('contab_movimientos')->count());
    }

    public function test_retiro_consolidado_protege_saldo_inicial_y_filtra_empresa()
    {
        $this->consolidados(2);
        ConsolidadoPrestacionesSociales::where('nom_contrato_id', 1)->update(['estado' => 'Saldo inicial']);
        $controller = new ConsolidadoPrestacionesController;
        $this->assertContains('saldos iniciales', $controller->retirar_consolidado_prestaciones('2026-06-30'));
        $this->assertEquals(8, ConsolidadoPrestacionesSociales::count());
        ConsolidadoPrestacionesSociales::where('nom_contrato_id', 1)->update(['estado' => 'Activo']);
        $controller->retirar_consolidado_prestaciones('2026-06-30');
        $this->assertEquals(4, ConsolidadoPrestacionesSociales::where('nom_contrato_id', 2)->count());
        $this->assertEquals(0, ConsolidadoPrestacionesSociales::where('nom_contrato_id', 1)->count());
    }

    public function test_busca_acumulado_anterior_del_31_y_reconoce_febrero_bisiesto()
    {
        ConsolidadoPrestacionesSociales::where('tipo_prestacion', 'cesantias')->update(['fecha_fin_mes' => '2026-05-31']);
        $controller = new ConsolidadoPrestacionesController;
        $this->assertNotNull($controller->get_registro_consolidado_mes_anterior('2026-06-30', 'cesantias', 1));
        $this->assertEquals('2028-02-29', PeriodoPrestaciones::cierre('2028-02-29'));
        $this->assertEquals('2026-07-30', PeriodoPrestaciones::cierre('2026-07-31'));
    }

    public function test_rechaza_dias_negativos_y_mes_incompleto_sin_escribir()
    {
        ConsolidadoPrestacionesSociales::where('tipo_prestacion', 'cesantias')->update(['valor_consolidado_mes' => -1]);
        $this->rechazaSinEscrituras(function () { $this->servicio()->contabilizar(); });
        ConsolidadoPrestacionesSociales::where('tipo_prestacion', 'cesantias')->delete();
        $this->rechazaSinEscrituras(function () { $this->servicio()->contabilizar(); }, 3);
        try {
            App\Nomina\ModosLiquidacion\Estrategias\PrestacionSocial::calcular_dias_laborados_calendario_30_dias('2026-08-01', '2026-06-30');
            $this->fail('No debe producir días negativos');
        } catch (InvalidArgumentException $error) { $this->assertContains('invertido', $error->getMessage()); }
    }

    public function test_generacion_valida_todos_los_contratos_y_revierte_el_lote()
    {
        ConsolidadoPrestacionesSociales::query()->delete();
        // First employee is valid and will be saved before the second fails.
        DB::table('nom_contratos')->where('id', 2)->update(['core_tercero_id' => 1, 'fecha_ingreso' => '2026-08-01']);
        foreach ([1, 2] as $id) {
            DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
                'nom_contrato_id' => $id, 'fecha' => '2026-06-30', 'nom_concepto_id' => 1]);
        }
        try {
            (new ConsolidadoPrestacionesController)->generar(new Request([
                'fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1
            ]));
            $this->fail('La cronología contradictoria debe rechazar todo el lote');
        } catch (RuntimeException $error) {
            $this->assertContains('Contrato #2', $error->getMessage());
            $this->assertEquals(0, ConsolidadoPrestacionesSociales::count());
        }
    }

    public function test_no_infiere_el_cierre_de_una_liquidacion_migrada_sin_soporte()
    {
        ConsolidadoPrestacionesSociales::query()->delete();
        DB::table('nom_doc_encabezados')->insert(['id' => 99, 'tipo_liquidacion' => 'liquidacion_contrato']);
        DB::table('nom_doc_registros')->insert(['nom_doc_encabezado_id' => 99, 'core_empresa_id' => 1,
            'core_tercero_id' => 1, 'nom_contrato_id' => 1, 'fecha' => '2026-06-30', 'nom_concepto_id' => 1]);
        try {
            (new ConsolidadoPrestacionesController)->generar(new Request([
                'fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1
            ]));
            $this->fail('No debe asumir un cierre sin soporte');
        } catch (RuntimeException $error) {
            $this->assertContains('documento #99', $error->getMessage());
            $this->assertContains('sin soporte estructurado', $error->getMessage());
            $this->assertEquals(0, ConsolidadoPrestacionesSociales::count());
        }
    }

    public function test_saldo_sin_nomina_se_arrastra_sin_causar_otra_provision()
    {
        ConsolidadoPrestacionesSociales::where('nom_contrato_id', 1)->update([
            'fecha_fin_mes' => '2026-05-31', 'estado' => 'Saldo inicial', 'valor_acumulado' => 150
        ]);
        DB::table('nom_contratos')->where('id', 1)->update(['fecha_ingreso' => '2026-01-01']);
        $rows = (new ConsolidadoPrestacionesController)->generar(new Request([
            'fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1
        ]));
        $this->assertCount(4, $rows);
        $this->assertEquals(0, ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-06-30')->sum('valor_consolidado_mes'));
        $this->assertEquals(600, ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-06-30')->sum('valor_acumulado'));
    }

    public function test_base_diaria_usa_el_salario_historico()
    {
        DB::table('nom_cambios_salarios')->insert(['nom_contrato_id' => 1,
            'fecha_modificacion' => '2026-08-01', 'salario_anterior' => 1500000, 'nuevo_salario' => 3000000]);
        $valor = (new ConsolidadoPrestacionesController)->get_valor_base_diaria(
            NomContrato::find(1), '2026-06-01', '2026-06-30', 1, 'sueldo');
        $this->assertEquals(50000, $valor);
    }

    public function test_pago_identifica_otros_conceptos_del_mismo_modo_y_manuales_configurados_sin_duplicar()
    {
        DB::table('nom_conceptos')->insert([
            ['id' => 41, 'modo_liquidacion_id' => 14], ['id' => 42, 'modo_liquidacion_id' => 2]
        ]);
        config(['nomina.conceptos_pago_adicionales_prestaciones' => '{"prima_legal":[41,42]}']);
        foreach ([[41, 100], [42, 50]] as $row) {
            DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'nom_contrato_id' => 1,
                'nom_concepto_id' => $row[0], 'valor_devengo' => $row[1], 'fecha' => '2026-06-30']);
        }
        DB::table('nom_doc_registros')->insert(['core_empresa_id' => 2, 'nom_contrato_id' => 2,
            'nom_concepto_id' => 41, 'valor_devengo' => 9999, 'fecha' => '2026-06-30']);
        $valor = (new ConsolidadoPrestacionesController)->get_valor_pagado_mes('2026-06-01', '2026-06-30', 1, 2, 'prima_legal');
        $this->assertEquals(150, $valor);
    }

    public function test_incluye_nomina_del_dia_31_aunque_el_cierre_comercial_sea_30()
    {
        ConsolidadoPrestacionesSociales::query()->delete();
        DB::table('nom_contratos')->where('id', 1)->update(['fecha_ingreso' => '2026-08-01']);
        DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
            'nom_contrato_id' => 1, 'fecha' => '2026-08-31', 'nom_concepto_id' => 1]);
        $rows = (new ConsolidadoPrestacionesController)->generar(new Request([
            'fecha_final_promedios' => '2026-08-31', 'almacenar_registros' => 1
        ]));
        $this->assertCount(4, $rows);
        $this->assertEquals(4, ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-08-30')->count());
        $this->assertGreaterThan(0, ConsolidadoPrestacionesSociales::sum('valor_consolidado_mes'));
    }

    public function test_mes_sin_causacion_cierra_el_control_sin_crear_movimientos_ni_cxp()
    {
        ConsolidadoPrestacionesSociales::query()->update(['valor_consolidado_mes' => 0]);
        $header = $this->servicio()->contabilizar();
        $this->assertEquals(0, $header->valor_total);
        $this->assertEquals(0, DB::table('contab_movimientos')->count());
        $this->assertEquals(0, DB::table('cxp_movimientos')->count());
        $this->assertEquals(4, ConsolidadoPrestacionesSociales::where('estado', 'Contabilizado')->count());
        $this->assertEquals($header->id, $this->servicio()->contabilizar()->id);
    }

    public function test_un_reintento_detecta_un_comprobante_preexistente_incompleto()
    {
        $this->servicio()->contabilizar();
        DB::table('contab_movimientos')->where('valor_credito', '<', 0)->delete();
        try { $this->servicio()->contabilizar(); $this->fail('Debe detectar el crédito faltante'); }
        catch (RuntimeException $error) {
            $this->assertContains('incompleto', $error->getMessage());
            $this->assertEquals(1, DB::table('nom_contabilizaciones_procesos')->count());
            $this->assertEquals(4, DB::table('contab_movimientos')->count());
        }
    }

    public function test_generacion_no_reabre_consolidados_contabilizados()
    {
        $this->servicio()->contabilizar();
        try {
            (new ConsolidadoPrestacionesController)->generar(new Request([
                'fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1
            ]));
            $this->fail('No debe recalcular un mes contabilizado');
        } catch (RuntimeException $error) {
            $this->assertContains('ya está contabilizado', $error->getMessage());
            $this->assertEquals(4, ConsolidadoPrestacionesSociales::where('estado', 'Contabilizado')->count());
        }
    }

    public function test_no_contabiliza_antes_de_cerrar_el_mes_anterior()
    {
        $fila = ConsolidadoPrestacionesSociales::first()->toArray();
        unset($fila['id']);
        $fila['fecha_fin_mes'] = '2026-05-31';
        DB::table('nom_consolidados_prestaciones_sociales')->insert($fila);
        $this->rechazaSinEscrituras(function () { $this->servicio()->contabilizar(); }, 5);
    }

    public function test_cuentas_docentes_se_toman_del_grupo_y_conservan_clase_seis()
    {
        DB::table('nom_contratos')->where('id', 1)->update(['grupo_empleado_id' => 2]);
        DB::table('nom_parametros_liquidacion_prestaciones_sociales')->update(['grupo_empleado_id' => 2]);
        DB::table('contab_cuentas')->where('id', 10)->update(['codigo' => '61600504']);
        $this->servicio()->contabilizar();
        $this->assertEquals(400, DB::table('contab_movimientos')->where('contab_cuenta_id', 10)->sum('valor_debito'));
        $this->assertEquals(-400, DB::table('contab_movimientos')->where('contab_cuenta_id', 20)->sum('valor_credito'));
    }

    public function test_listado_y_exportacion_no_muestran_procesos_de_otra_empresa()
    {
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', function () { return implode('', func_get_args()); });
        $this->servicio()->contabilizar();
        DB::table('nom_contabilizaciones_procesos')->insert(['core_empresa_id' => 2, 'fecha' => '2026-06-30',
            'core_tipo_doc_app_id' => 15, 'consecutivo' => 999, 'descripcion' => 'AJENO', 'estado' => 'Activo']);
        $listado = App\Nomina\ContabilizacionProceso::consultar_registros(20, 'Activo');
        $this->assertEquals(1, $listado->total());
        $sql = App\Nomina\ContabilizacionProceso::sqlString('Activo');
        $this->assertCount(1, DB::select($sql));
        $this->assertCount(0, DB::select(App\Nomina\ContabilizacionProceso::sqlString("' OR 1=1 --")));
    }

    public function test_retiros_rechazan_get_y_post_sin_token_csrf()
    {
        require __DIR__ . '/../../app/Http/nomina_routes.php';
        $router = $this->app['router'];
        $this->app->instance('env', 'local');
        $verifier = new App\Http\Middleware\VerifyCsrfToken($this->app,
            new Illuminate\Encryption\Encrypter(str_repeat('x', 32), 'AES-256-CBC'));
        foreach (['nom_retirar_consolidado_prestaciones', 'nom_retirar_contabilizacion_provision_nomina'] as $url) {
            $path = '/' . $url . '/2026-06-30';
            try { $router->getRoutes()->match(Request::create($path, 'GET')); $this->fail('GET debe estar bloqueado'); }
            catch (Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException $error) { $this->assertTrue(true); }
            $request = Request::create($path, 'POST');
            $router->getRoutes()->match($request);
            $session = $this->app['session']->driver();
            $session->put('_token', 'token-valido');
            $request->setSession($session);
            try { $verifier->handle($request, function () { return response('ok'); }); $this->fail('Falta token'); }
            catch (Illuminate\Session\TokenMismatchException $error) { $this->assertTrue(true); }
            $request->request->set('_token', 'token-valido');
            $response = $verifier->handle($request, function () { return response('ok'); });
            $this->assertEquals('ok', $response->getContent());
        }
        $this->app->instance('env', 'testing');
    }

    protected function servicio($fecha = '2026-06-30')
    {
        return new ContabilizacionProvisionNomina($fecha, 15);
    }

    protected function consolidados($contrato)
    {
        foreach (['vacaciones', 'prima_legal', 'cesantias', 'intereses_cesantias'] as $tipo) {
            ConsolidadoPrestacionesSociales::create(['nom_contrato_id' => $contrato,
                'tipo_prestacion' => $tipo, 'fecha_fin_mes' => '2026-06-30', 'valor_consolidado_mes' => 100,
                'valor_acumulado' => 100, 'valor_pagado_mes' => 0, 'valor_acumulado_mes_anterior' => 0, 'estado' => 'Activo']);
        }
    }

    protected function rechazaSinEscrituras(Closure $callback, $activos = 4)
    {
        try { $callback(); $this->fail('Debió rechazar la operación'); }
        catch (RuntimeException $error) {
            foreach (['contab_doc_encabezados', 'contab_doc_registros', 'contab_movimientos',
                'nom_contabilizaciones_procesos', 'cxp_movimientos'] as $tabla) {
                $this->assertEquals(0, DB::table($tabla)->count(), $tabla);
            }
            $this->assertEquals($activos, ConsolidadoPrestacionesSociales::where('estado', 'Activo')->count());
        }
    }

    protected function crearEsquema()
    {
        $tables = [
            'core_empresas' => '',
            'core_terceros' => 'core_empresa_id INTEGER, numero_identificacion TEXT, descripcion TEXT',
            'nom_contratos' => 'core_tercero_id INTEGER, grupo_empleado_id INTEGER, fecha_ingreso TEXT, contrato_hasta TEXT, estado TEXT, tipo_cotizante TEXT, sueldo REAL',
            'core_tipos_docs_apps' => 'estado TEXT, prefijo TEXT',
            'core_consecutivos_documentos' => 'core_empresa_id INTEGER, core_documento_app_id INTEGER, consecutivo_actual INTEGER',
            'contab_cuentas' => 'core_empresa_id INTEGER, codigo TEXT, descripcion TEXT, estado TEXT',
            'nom_parametros_liquidacion_prestaciones_sociales' => 'concepto_prestacion TEXT, grupo_empleado_id INTEGER, contab_cuenta_db_id INTEGER, contab_cuenta_cr_id INTEGER, nom_concepto_id INTEGER, nom_agrupacion_id INTEGER, base_liquidacion TEXT, dias_a_liquidar REAL',
            'nom_consolidados_prestaciones_sociales' => 'nom_contrato_id INTEGER, tipo_prestacion TEXT, fecha_fin_mes TEXT, valor_consolidado_mes REAL, valor_acumulado REAL, valor_acumulado_mes_anterior REAL, valor_pagado_mes REAL, dias_consolidado_mes REAL, dias_acumulados REAL, dias_totales_laborados REAL, observacion TEXT, estado TEXT',
            'nom_contabilizaciones_procesos' => 'core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, fecha TEXT, descripcion TEXT, proceso_contabilizado TEXT, estado TEXT, creado_por TEXT, modificado_por TEXT',
            'contab_doc_encabezados' => 'core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, fecha TEXT, core_tercero_id INTEGER, descripcion TEXT, documento_soporte TEXT, codigo_referencia_tercero TEXT, valor_total REAL NOT NULL, estado TEXT, creado_por TEXT, modificado_por TEXT',
            'contab_doc_registros' => 'contab_doc_encabezado_id INTEGER, contab_cuenta_id INTEGER, core_tercero_id INTEGER, tipo_transaccion TEXT, detalle_operacion TEXT, valor_debito REAL, valor_credito REAL, estado TEXT',
            'contab_movimientos' => 'core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, core_empresa_id INTEGER, core_tercero_id INTEGER, fecha TEXT, fecha_vencimiento TEXT, contab_cuenta_id INTEGER, detalle_operacion TEXT, tipo_transaccion TEXT, valor_debito REAL, valor_credito REAL, valor_saldo REAL, creado_por TEXT, modificado_por TEXT, estado TEXT, id_registro_doc_tipo_transaccion INTEGER, valor_operacion REAL, codigo_referencia_tercero TEXT, documento_soporte TEXT, inv_producto_id INTEGER, inv_bodega_id INTEGER, impuesto_id INTEGER, cantidad REAL, tasa_impuesto REAL, base_impuesto REAL, valor_impuesto REAL, teso_caja_id INTEGER, teso_cuenta_bancaria_id INTEGER',
            'cxp_movimientos' => 'core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, core_empresa_id INTEGER, core_tercero_id INTEGER, fecha TEXT, fecha_vencimiento TEXT, creado_por TEXT, modificado_por TEXT, estado TEXT, valor_documento REAL, valor_pagado REAL, saldo_pendiente REAL, detalle TEXT',
            'cxp_abonos' => 'core_empresa_id INTEGER, doc_cxp_transacc_id INTEGER, doc_cxp_tipo_doc_id INTEGER, doc_cxp_consecutivo INTEGER',
            'nom_doc_registros' => 'nom_doc_encabezado_id INTEGER, core_empresa_id INTEGER, core_tercero_id INTEGER, nom_contrato_id INTEGER, nom_concepto_id INTEGER, fecha TEXT, novedad_tnl_id INTEGER, valor_devengo REAL DEFAULT 0, valor_deduccion REAL DEFAULT 0, cantidad_horas REAL DEFAULT 0',
            'nom_doc_encabezados' => 'tipo_liquidacion TEXT',
            'nom_prestaciones_liquidadas' => 'nom_doc_encabezado_id INTEGER, nom_contrato_id INTEGER, fecha_final_promedios TEXT, prestaciones_liquidadas TEXT',
            'nom_agrupaciones_conceptos' => 'core_empresa_id INTEGER',
            'nom_conceptos' => 'modo_liquidacion_id INTEGER, forma_parte_basico INTEGER',
            'nom_cambios_salarios' => 'nom_contrato_id INTEGER, fecha_modificacion TEXT, salario_anterior REAL, nuevo_salario REAL',
            'nom_parametros_legales' => 'estado TEXT, fecha_vigencia TEXT, fecha_inicio TEXT, fecha_fin TEXT, horas_dia_laboral REAL'
        ];
        foreach ($tables as $name => $columns) {
            DB::statement('CREATE TABLE ' . $name . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, '
                . ($columns ? $columns . ', ' : '') . 'created_at TEXT, updated_at TEXT)');
        }
    }
}
