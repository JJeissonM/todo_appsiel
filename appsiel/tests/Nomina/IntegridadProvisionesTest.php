<?php

use App\Contabilidad\ContabMovimiento;
use App\CxP\CxpMovimiento;
use App\Http\Controllers\Nomina\ConsolidadoPrestacionesController;
use App\Nomina\ConsolidadoPrestacionesSociales;
use App\Nomina\NomContrato;
use App\Nomina\Services\ContabilizacionProvisionNomina;
use App\Nomina\Services\PeriodoPrestaciones;
use App\Nomina\Services\CierreSemestralPrima;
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
        DB::table('sys_tipos_transacciones')->insert(['id' => 9]);
        DB::table('core_transaccion_tiene_documento')->insert(['core_tipo_transaccion_id' => 9, 'core_tipo_doc_id' => 15]);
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
        DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
            'nom_contrato_id' => 1, 'fecha' => '2026-06-30', 'nom_concepto_id' => 2, 'valor_devengo' => 250000]);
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
            $this->assertContains('Contrato #2 (Prueba 1)', $error->getMessage());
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
            $this->assertContains('sin soporte verificable', $error->getMessage());
            $this->assertEquals(0, ConsolidadoPrestacionesSociales::count());
        }
    }

    public function test_liquidacion_migrada_reconoce_pagos_reales_sin_crear_json_ni_modificar_nomina()
    {
        $this->crearLiquidacionMigradaConPagos();
        $controller = new ConsolidadoPrestacionesController;
        $nominaAntes = DB::table('nom_doc_registros')->orderBy('id')->get();
        $preview = $controller->generar(new Request(['fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 0]));
        $this->assertCount(4, $preview);
        $pagados = ['vacaciones' => 1250000, 'prima_legal' => 1646595, 'cesantias' => 1646595, 'intereses_cesantias' => 116908];
        foreach ($preview as $fila) {
            $this->assertEquals(0, $fila->valor_acumulado);
            $this->assertContains('Valor liquidado en nomina: ' . $pagados[$fila->tipo_prestacion], $fila->observacion);
            $this->assertContains('documentos #2192', $fila->observacion);
        }
        $this->assertEquals(4, ConsolidadoPrestacionesSociales::count());
        $controller->generar(new Request(['fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1]));
        $this->assertEquals(4, ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-06-30')->count());
        $this->assertEquals(4, ConsolidadoPrestacionesSociales::where('estado', 'Saldo inicial')->count());
        $this->assertEquals(0, DB::table('nom_prestaciones_liquidadas')->count());
        $this->assertEquals($nominaAntes, DB::table('nom_doc_registros')->orderBy('id')->get());
        $this->assertEquals(0, DB::table('contab_movimientos')->count());
    }

    public function test_documento_migrado_colectivo_reconoce_cada_contrato_sin_cerrar_prestaciones_ajenas()
    {
        // LC 152 tiene 80 contratos, siete sin pago de vacaciones y ningún JSON nativo.
        // Reproducir el lote con identidades e importes sintéticos.
        $this->crearLiquidacionMigradaConPagos();
        DB::table('nom_doc_registros')->delete();
        $sinVacaciones = [2, 3, 4, 5, 6, 7, 8];
        for ($id = 1; $id <= 80; $id++) {
            if ($id > 1) {
                DB::table('core_terceros')->insert(['id' => 100 + $id, 'core_empresa_id' => 1,
                    'descripcion' => 'Empleado de prueba ' . $id, 'numero_identificacion' => 100 + $id]);
                $datos = ['core_tercero_id' => 100 + $id, 'grupo_empleado_id' => 1,
                    'fecha_ingreso' => '2025-08-04', 'contrato_hasta' => $id % 2 ? '2026-06-03' : '2026-06-21',
                    'estado' => 'Retirado', 'tipo_cotizante' => '1', 'sueldo' => 3000000,
                    'clase_contrato' => $id % 3 ? 'normal' : 'MIGRADO'];
                if ($id == 2) { DB::table('nom_contratos')->where('id', $id)->update($datos); }
                else { DB::table('nom_contratos')->insert(['id' => $id] + $datos); }
                $this->consolidados($id);
                ConsolidadoPrestacionesSociales::where('nom_contrato_id', $id)
                    ->update(['fecha_fin_mes' => '2026-05-30', 'estado' => 'Saldo inicial']);
            }
            foreach ([28 => 'vacaciones', 25 => 'prima_legal', 23 => 'cesantias', 24 => 'intereses_cesantias'] as $concepto => $tipo) {
                if ($tipo === 'vacaciones' && in_array($id, $sinVacaciones)) { continue; }
                DB::table('nom_doc_registros')->insert(['nom_doc_encabezado_id' => 2192, 'core_empresa_id' => 1,
                    'core_tercero_id' => $id == 1 ? 1 : 100 + $id, 'nom_contrato_id' => $id,
                    'fecha' => '2026-06-15', 'nom_concepto_id' => $concepto, 'valor_devengo' => 1000 + $id]);
            }
        }
        $nominaAntes = DB::table('nom_doc_registros')->orderBy('id')->get();
        $saldosAntes = DB::table('nom_consolidados_prestaciones_sociales')->orderBy('id')->get();
        $request = new Request(['fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1]);
        foreach ([1, 2] as $reintento) {
            $filas = (new ConsolidadoPrestacionesController)->generar($request);
            $this->assertCount(320, $filas);
            foreach ($filas as $fila) {
                $noPagada = $fila->tipo_prestacion === 'vacaciones' && in_array($fila->nom_contrato_id, $sinVacaciones);
                if ($noPagada) {
                    $this->assertGreaterThan(0, $fila->valor_acumulado);
                    $this->assertSame('', $fila->observacion);
                } else {
                    $this->assertEquals(0, $fila->valor_acumulado);
                    $this->assertContains('documentos #2192', $fila->observacion);
                    $this->assertContains('Valor liquidado en nomina: ' . (1000 + $fila->nom_contrato_id), $fila->observacion);
                }
            }
            $this->assertEquals(320, ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-06-30')->count());
        }
        $this->assertEquals($nominaAntes, DB::table('nom_doc_registros')->orderBy('id')->get());
        $this->assertEquals($saldosAntes, DB::table('nom_consolidados_prestaciones_sociales')
            ->where('fecha_fin_mes', '2026-05-30')->orderBy('id')->get());
        $this->assertEquals(0, DB::table('nom_prestaciones_liquidadas')->count());
        $this->assertEquals(0, DB::table('contab_movimientos')->count());

        // Un empleado ajeno al documento mantiene el control de pago verificable.
        DB::table('nom_contratos')->insert(['id' => 81, 'core_tercero_id' => 1, 'grupo_empleado_id' => 1,
            'fecha_ingreso' => '2026-06-01', 'contrato_hasta' => '2027-06-01',
            'estado' => 'Activo', 'tipo_cotizante' => '1', 'sueldo' => 3000000]);
        DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
            'nom_contrato_id' => 81, 'fecha' => '2026-06-30', 'nom_concepto_id' => 1]);
        $junioAntes = DB::table('nom_consolidados_prestaciones_sociales')->orderBy('id')->get();
        try {
            (new ConsolidadoPrestacionesController)->generar($request);
            $this->fail('LC 152 no respalda el cierre de contratos sin pagos en ese documento');
        } catch (RuntimeException $error) {
            $this->assertContains('Contrato #81', $error->getMessage());
            $this->assertContains('no registra pago verificable', $error->getMessage());
            $this->assertEquals($junioAntes, DB::table('nom_consolidados_prestaciones_sociales')->orderBy('id')->get());
        }
    }

    public function test_liquidacion_migrada_no_cierra_prestaciones_sin_pago()
    {
        $this->crearLiquidacionMigradaConPagos();
        DB::table('nom_doc_registros')->where('nom_concepto_id', '<>', 25)->delete();
        $preview = (new ConsolidadoPrestacionesController)->generar(new Request([
            'fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 0
        ]));
        foreach ($preview as $fila) {
            if ($fila->tipo_prestacion === 'prima_legal') {
                $this->assertEquals(0, $fila->valor_acumulado);
            } else {
                $this->assertGreaterThan(0, $fila->valor_acumulado);
                $this->assertSame('', $fila->observacion);
            }
        }
    }

    public function test_liquidacion_migrada_exige_terminacion_en_el_mes_y_rechaza_documentos_anulados()
    {
        $this->crearLiquidacionMigradaConPagos();
        DB::table('nom_contratos')->where('id', 1)->update(['contrato_hasta' => '2027-06-01']);
        try {
            (new ConsolidadoPrestacionesController)->generar(new Request(['fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1]));
            $this->fail('No debe deducir un retiro por un pago aislado');
        } catch (RuntimeException $error) {
            $this->assertContains('fecha de terminación', $error->getMessage());
            $this->assertEquals(4, ConsolidadoPrestacionesSociales::count());
        }
        DB::table('nom_doc_encabezados')->where('id', 2192)->update(['estado' => 'Anulado']);
        try {
            (new ConsolidadoPrestacionesController)->generar(new Request(['fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 0]));
            $this->fail('Un documento anulado no respalda el pago del cierre');
        } catch (RuntimeException $error) {
            $this->assertContains('no registra pago verificable', $error->getMessage());
            $this->assertEquals(4, ConsolidadoPrestacionesSociales::count());
        }
    }

    protected function crearLiquidacionMigradaConPagos()
    {
        DB::table('nom_contratos')->where('id', 1)->update([
            'fecha_ingreso' => '2025-08-04', 'contrato_hasta' => '2026-06-03', 'estado' => 'Retirado'
        ]);
        ConsolidadoPrestacionesSociales::query()->update(['fecha_fin_mes' => '2026-05-30', 'estado' => 'Saldo inicial']);
        DB::table('nom_doc_encabezados')->insert(['id' => 2192, 'tipo_liquidacion' => 'liquidacion_contrato', 'estado' => 'Contabilizada']);
        foreach ([28 => [7, 'vacaciones'], 25 => [14, 'prima_legal'], 23 => [17, 'cesantias'], 24 => [16, 'intereses_cesantias']] as $id => $datos) {
            DB::table('nom_conceptos')->insert(['id' => $id, 'modo_liquidacion_id' => $datos[0]]);
            DB::table('nom_parametros_liquidacion_prestaciones_sociales')->where('concepto_prestacion', $datos[1])->update(['nom_concepto_id' => $id]);
        }
        foreach ([[28,1250000], [25,244557], [25,1402038], [23,244557], [23,1402038], [24,45404], [24,71504]] as $pago) {
            DB::table('nom_doc_registros')->insert(['nom_doc_encabezado_id' => 2192, 'core_empresa_id' => 1,
                'core_tercero_id' => 1, 'nom_contrato_id' => 1, 'fecha' => '2026-06-15',
                'nom_concepto_id' => $pago[0], 'valor_devengo' => $pago[1]]);
        }
    }

    public function test_saldo_sin_nomina_se_arrastra_sin_causar_otra_provision()
    {
        ConsolidadoPrestacionesSociales::where('nom_contrato_id', 1)->update([
            'fecha_fin_mes' => '2026-05-31', 'estado' => 'Saldo inicial', 'valor_acumulado' => 150
        ]);
        ConsolidadoPrestacionesSociales::where('tipo_prestacion', 'prima_legal')->update(['valor_acumulado' => 0]);
        DB::table('nom_contratos')->where('id', 1)->update(['fecha_ingreso' => '2026-01-01']);
        $rows = (new ConsolidadoPrestacionesController)->generar(new Request([
            'fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1
        ]));
        $this->assertCount(4, $rows);
        $this->assertEquals(0, ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-06-30')->sum('valor_consolidado_mes'));
        $this->assertEquals(450, ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-06-30')->sum('valor_acumulado'));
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
        foreach (['nom_retirar_consolidado_prestaciones', 'nom_retirar_contabilizacion_provision_nomina', 'nom_retirar_contabilizacion_pila'] as $url) {
            $path = '/' . $url . '/2026-06-30';
            try { $router->getRoutes()->match(Request::create($path, 'GET')); $this->fail('GET debe estar bloqueado'); }
            catch (Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException $error) { $this->assertTrue(true); }
            $request = Request::create($path, 'POST');
            $router->getRoutes()->match($request);
            if ($url !== 'nom_retirar_consolidado_prestaciones') {
                $this->assertContains('POST', $router->getRoutes()->match(Request::create('/' . $url, 'POST'))->methods());
            }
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

    public function test_validacion_de_contabilizar_exige_sus_campos_y_rechaza_la_seleccion_de_retiro()
    {
        $valido = ['fecha_final_promedios' => '2026-06-30', 'core_tipo_doc_app_id' => 15, 'almacenar_registros' => 0];
        App\Nomina\Services\ValidacionContabilizacionMensual::contabilizar(new Request($valido));
        $this->assertTrue(true);
        foreach (['fecha_final_promedios', 'core_tipo_doc_app_id', 'almacenar_registros'] as $campo) {
            $datos = $valido; unset($datos[$campo]);
            $this->rechazaValidacionMensual(function () use ($datos) {
                App\Nomina\Services\ValidacionContabilizacionMensual::contabilizar(new Request($datos));
            });
        }
        $valido['contabilizacion_proceso_id'] = 5;
        $this->rechazaValidacionMensual(function () use ($valido) {
            App\Nomina\Services\ValidacionContabilizacionMensual::contabilizar(new Request($valido));
        });
    }

    public function test_contabilizacion_rechaza_tipo_ajeno_inactivo_fecha_invalida_y_opcion_invalida()
    {
        $datos = ['fecha_final_promedios' => '2026-06-30', 'core_tipo_doc_app_id' => 15, 'almacenar_registros' => 0];
        foreach ([['fecha_final_promedios', '2026-06-10'], ['fecha_final_promedios', '2026-02-30'],
            ['almacenar_registros', 'retirar'], ['core_tipo_doc_app_id', 999]] as $cambio) {
            $invalido = array_merge($datos, [$cambio[0] => $cambio[1]]);
            $this->rechazaValidacionMensual(function () use ($invalido) {
                App\Nomina\Services\ValidacionContabilizacionMensual::contabilizar(new Request($invalido));
            });
        }
        DB::table('core_transaccion_tiene_documento')->delete();
        $this->rechazaValidacionMensual(function () use ($datos) {
            App\Nomina\Services\ValidacionContabilizacionMensual::contabilizar(new Request($datos));
        });
        DB::table('core_transaccion_tiene_documento')->insert(['core_tipo_transaccion_id' => 9, 'core_tipo_doc_id' => 15]);
        DB::table('core_tipos_docs_apps')->update(['estado' => 'Inactivo']);
        $this->rechazaValidacionMensual(function () use ($datos) {
            App\Nomina\Services\ValidacionContabilizacionMensual::contabilizar(new Request($datos));
        });
    }

    public function test_retiro_solo_requiere_su_documento_y_rechaza_proceso_empresa_y_campos_ajenos()
    {
        $this->servicio()->contabilizar();
        $id = DB::table('nom_contabilizaciones_procesos')->value('id');
        $request = new Request(['contabilizacion_proceso_id' => $id]);
        $proceso = App\Nomina\Services\ValidacionContabilizacionMensual::retirar($request, 'provision_prestaciones_sociales');
        $this->assertEquals($id, $proceso->id);
        foreach ([[], ['contabilizacion_proceso_id' => 999], ['contabilizacion_proceso_id' => $id, 'almacenar_registros' => 0]] as $datos) {
            $this->rechazaValidacionMensual(function () use ($datos) {
                App\Nomina\Services\ValidacionContabilizacionMensual::retirar(new Request($datos), 'provision_prestaciones_sociales');
            });
        }
        $this->rechazaValidacionMensual(function () use ($request) {
            App\Nomina\Services\ValidacionContabilizacionMensual::retirar($request, 'planilla_integrada');
        });
        $this->rechazaValidacionMensual(function () use ($request) {
            App\Nomina\Services\ValidacionContabilizacionMensual::retirar($request, 'provision_prestaciones_sociales', '2026-07-30');
        });
        Auth::setUser(new GenericUser(['id' => 2, 'empresa_id' => 2, 'email' => 'otra@example.test']));
        $this->rechazaValidacionMensual(function () use ($request) {
            App\Nomina\Services\ValidacionContabilizacionMensual::retirar($request, 'provision_prestaciones_sociales');
        });
    }

    public function test_selector_retiro_filtra_empresa_proceso_y_encabezados_activos()
    {
        $this->servicio()->contabilizar();
        $opciones = App\Nomina\ContabilizacionProceso::opciones_contabilizados('provision_prestaciones_sociales');
        $this->assertCount(2, $opciones);
        $this->assertCount(1, App\Nomina\ContabilizacionProceso::opciones_contabilizados('planilla_integrada'));
        DB::table('contab_doc_encabezados')->update(['estado' => 'Anulado']);
        $this->assertCount(1, App\Nomina\ContabilizacionProceso::opciones_contabilizados('provision_prestaciones_sociales'));
        $id = DB::table('nom_contabilizaciones_procesos')->value('id');
        $this->rechazaValidacionMensual(function () use ($id) {
            App\Nomina\Services\ValidacionContabilizacionMensual::retirar(new Request([
                'contabilizacion_proceso_id' => $id
            ]), 'provision_prestaciones_sociales');
        });
    }

    public function test_retiro_pila_identifica_documento_y_anula_su_encabezado_real()
    {
        $header = $this->servicio()->contabilizar();
        DB::table('nom_contabilizaciones_procesos')->update(['proceso_contabilizado' => 'planilla_integrada']);
        $id = DB::table('nom_contabilizaciones_procesos')->value('id');
        $request = new Request(['contabilizacion_proceso_id' => $id]);
        $resultado = PeriodoPrestaciones::ejecutar(function () use ($request) {
            $registro = App\Nomina\Services\ValidacionContabilizacionMensual::retirar($request, 'planilla_integrada');
            return (new App\Nomina\Services\ContabilizacionPilaNomina(0, 0))->retirar_contabilizacion($registro->fecha, $registro->id);
        });
        $this->assertEquals('ok', $resultado);
        $this->assertEquals('Anulado', DB::table('contab_doc_encabezados')->where('id', $header->id)->value('estado'));
        $this->assertEquals(0, DB::table('contab_movimientos')->count());
        $this->assertEquals(0, DB::table('nom_contabilizaciones_procesos')->count());
    }

    public function test_contabilizar_pila_sin_aportes_no_guarda_un_proceso_vacio()
    {
        DB::statement('CREATE TABLE nom_pila_planillas_generadas (id INTEGER PRIMARY KEY, fecha_final_mes TEXT)');
        DB::statement('CREATE TABLE nom_pila_datos_empresa (id INTEGER PRIMARY KEY)');
        $respuesta = (new App\Http\Controllers\Nomina\ContabilizacionPilaController)->contabilizar(new Request([
            'fecha_final_promedios' => '2026-06-30', 'core_tipo_doc_app_id' => 15, 'almacenar_registros' => 1
        ]));
        $this->assertContains('No hay aportes pendientes', $respuesta);
        $this->assertEquals(0, DB::table('nom_contabilizaciones_procesos')->count());
        $this->assertEquals(0, DB::table('contab_doc_encabezados')->count());
    }

    public function test_encabezado_pila_guarda_total_sin_modificar_la_primera_partida()
    {
        $servicio = new App\Nomina\Services\ContabilizacionPilaNomina('2026-06-30', 15);
        $partida = (object)['core_tipo_transaccion_id' => 9, 'core_tipo_doc_app_id' => 15,
            'core_empresa_id' => 1, 'fecha' => '2026-06-30', 'estado' => 'Activo',
            'creado_por' => 'prueba@example.test', 'consecutivo' => 0];
        $servicio->movimiento_contabilizar = collect([$partida]);
        $servicio->valor_debito_total = 100;
        $header = $servicio->crear_encabezado_documento_contable(123);
        $this->assertEquals(100, $header->valor_total);
        $this->assertEquals(123, $header->consecutivo);
        $this->assertEquals(0, $partida->consecutivo);
    }

    public function test_formularios_renderizados_no_comparten_campos_requeridos()
    {
        $this->app->register('Collective\Html\HtmlServiceProvider');
        if (!class_exists('Form', false)) { class_alias('Collective\Html\FormFacade', 'Form'); }
        $dir = sys_get_temp_dir() . '/appsiel-vistas-mensuales-' . uniqid();
        mkdir($dir, 0700);
        config(['view.compiled' => $dir]);
        try {
            $html = Illuminate\Support\Facades\View::make('nomina.procesos.incluir.formulario_contabilizacion_mensual', [
                'url_contabilizar' => 'nom_contabilizar_pila', 'url_retirar' => 'nom_retirar_contabilizacion_pila',
                'proceso' => 'planilla_integrada'
            ])->render();
            $doc = new DOMDocument;
            @$doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
            $xpath = new DOMXPath($doc);
            $this->assertEquals(2, $xpath->query('//form')->length);
            $this->assertEquals(1, $xpath->query('//form[@id="formulario_retirar"]//input[@name="_token"]')->length);
            $this->assertEquals(1, $xpath->query('//form[@id="formulario_contabilizar"]//input[@name="_token"]')->length);
            $this->assertEquals(3, $xpath->query('//form[@id="formulario_contabilizar"]//*[@required]')->length);
            $this->assertEquals(0, $xpath->query('//form[@id="formulario_retirar"]//*[@name="fecha_final_promedios" or @name="core_tipo_doc_app_id" or @name="almacenar_registros"]')->length);
            $this->assertEquals(0, $xpath->query('//form[@id="formulario_contabilizar"]//*[@name="contabilizacion_proceso_id"]')->length);
            $this->assertEquals(1, $xpath->query('//form[@id="formulario_retirar"]//select[@name="contabilizacion_proceso_id"]')->length);
        } finally {
            foreach (glob($dir . '/*') as $file) { unlink($file); }
            rmdir($dir);
        }
    }

    protected function rechazaValidacionMensual(Closure $callback)
    {
        try { $callback(); $this->fail('La solicitud debía rechazarse'); }
        catch (InvalidArgumentException $error) { $this->assertNotEmpty($error->getMessage()); }
    }

    public function test_labor_contratada_no_genera_prestaciones_con_nomina_ni_por_arrastre()
    {
        DB::table('nom_contratos')->where('id', 1)->update(['clase_contrato' => 'labor_contratada']);
        ConsolidadoPrestacionesSociales::query()->update(['fecha_fin_mes' => '2026-05-30', 'estado' => 'Saldo inicial']);
        $anteriores = DB::table('nom_consolidados_prestaciones_sociales')->get();
        foreach ([0, 1] as $conNomina) {
            if ($conNomina) {
                // Sin fecha histórica compatible ni parámetros: se excluye antes de estas validaciones.
                DB::table('nom_parametros_liquidacion_prestaciones_sociales')->delete();
                DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
                    'nom_contrato_id' => 1, 'fecha' => '2026-06-30', 'nom_concepto_id' => 1]);
            }
            foreach ([0, 1] as $guardar) {
                $filas = (new ConsolidadoPrestacionesController)->generar(new Request([
                    'fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => $guardar]));
                $this->assertCount(0, $filas);
                $this->assertEquals($anteriores, DB::table('nom_consolidados_prestaciones_sociales')->get());
            }
        }
        $this->assertEquals(1, DB::table('nom_doc_registros')->count());
    }

    public function test_labor_contratada_no_bloquea_cierre_de_empleados_normales()
    {
        DB::table('nom_contratos')->where('id', 2)->update([
            'clase_contrato' => 'labor_contratada', 'core_tercero_id' => 1, 'grupo_empleado_id' => 999]);
        DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
            'nom_contrato_id' => 2, 'fecha' => '2026-06-30', 'nom_concepto_id' => 1]);
        // El contrato normal conserva las cuatro prestaciones y el cierre de prima exige pago real.
        DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
            'nom_contrato_id' => 1, 'fecha' => '2026-06-30', 'nom_concepto_id' => 2, 'valor_devengo' => 250000]);
        $filas = (new ConsolidadoPrestacionesController)->generar(new Request([
            'fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 0]));
        $this->assertCount(4, $filas);
        $this->assertEquals(0, $filas[1]->valor_acumulado);
        $this->assertEquals(250000, $filas[1]->valor_pagado_mes);
    }

    public function test_no_contabiliza_consolidados_preexistentes_de_labor_contratada()
    {
        DB::table('nom_contratos')->where('id', 1)->update(['clase_contrato' => 'labor_contratada']);
        try {
            $this->servicio()->get_lineas_html_movimiento_contable();
            $this->fail('No debe previsualizar un asiento de prestaciones de Labor contratada');
        } catch (RuntimeException $error) {
            $this->assertContains('Labor contratada no causa prestaciones sociales', $error->getMessage());
        }
        $this->rechazaSinEscrituras(function () { $this->servicio()->contabilizar(); });
        $this->assertEquals(400, ConsolidadoPrestacionesSociales::sum('valor_acumulado'));
    }

    public function test_generacion_cierra_junio_recalcula_activo_y_julio_arranca_desde_cero()
    {
        ConsolidadoPrestacionesSociales::query()->update(['fecha_fin_mes' => '2026-05-30', 'estado' => 'Saldo inicial']);
        ConsolidadoPrestacionesSociales::where('tipo_prestacion', 'prima_legal')->update(['valor_acumulado' => 1666667]);
        DB::table('nom_contratos')->where('id', 1)->update(['fecha_ingreso' => '2026-01-01']);
        DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
            'nom_contrato_id' => 1, 'fecha' => '2026-06-30', 'nom_concepto_id' => 2, 'valor_devengo' => 2456184]);
        $controller = new ConsolidadoPrestacionesController;
        $request = new Request(['fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1]);
        $controller->generar($request);
        $prima = ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-06-30')->where('tipo_prestacion', 'prima_legal')->first();
        $this->assertEquals(2456184, $prima->valor_pagado_mes);
        $this->assertEquals(789517, $prima->valor_consolidado_mes);
        $this->assertEquals(0, $prima->valor_acumulado);
        $prima->valor_acumulado = -185426;
        $prima->save();
        $controller->generar($request);
        $this->assertEquals(0, $prima->fresh()->valor_acumulado);
        $this->assertEquals(8, ConsolidadoPrestacionesSociales::count());
        DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
            'nom_contrato_id' => 1, 'fecha' => '2026-07-31', 'nom_concepto_id' => 1]);
        (new ConsolidadoPrestacionesController)->generar(new Request([
            'fecha_final_promedios' => '2026-07-30', 'almacenar_registros' => 1]));
        $julio = ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-07-30')->where('tipo_prestacion', 'prima_legal')->first();
        $this->assertEquals(0, $julio->valor_acumulado_mes_anterior);
        $this->assertGreaterThan(0, $julio->valor_consolidado_mes);
        $this->assertEquals($julio->valor_consolidado_mes, $julio->valor_acumulado);
    }

    public function test_cierre_semestral_contabiliza_reversion_sin_cxp_negativa_y_permite_reintento()
    {
        $cierre = CierreSemestralPrima::calcular(1000, 900, 100);
        ConsolidadoPrestacionesSociales::where('tipo_prestacion', 'prima_legal')->update(array_merge($cierre,
            ['valor_acumulado_mes_anterior' => 1000]));
        $header = $this->servicio()->contabilizar();
        $this->assertEquals(400, $header->valor_total);
        $this->assertEquals(0, DB::table('contab_movimientos')->sum('valor_saldo'));
        $this->assertEquals(3, DB::table('cxp_movimientos')->count());
        $prima = DB::table('contab_movimientos')->where('detalle_operacion', 'Provisión prima_legal; contrato 1');
        $this->assertEquals(-100, (clone $prima)->where('contab_cuenta_id', 10)->sum('valor_credito'));
        $this->assertEquals(100, (clone $prima)->where('contab_cuenta_id', 20)->sum('valor_debito'));
        $this->assertEquals($header->id, $this->servicio()->contabilizar()->id);
        $this->assertEquals('ok', $this->servicio()->retirar_contabilizacion('2026-06-30'));
        $this->assertEquals(0, DB::table('contab_movimientos')->count());
    }

    public function test_reversion_exige_conciliar_cxp_previa()
    {
        $cierre = CierreSemestralPrima::calcular(1000, 900, 100);
        ConsolidadoPrestacionesSociales::where('tipo_prestacion', 'prima_legal')->update(array_merge($cierre,
            ['valor_acumulado_mes_anterior' => 1000]));
        $key = ['core_empresa_id' => 1, 'core_tipo_transaccion_id' => 9,
            'core_tipo_doc_app_id' => 15, 'consecutivo' => 90];
        DB::table('nom_contabilizaciones_procesos')->insert(array_merge($key,
            ['fecha' => '2026-05-30', 'proceso_contabilizado' => 'provision_prestaciones_sociales', 'estado' => 'Activo']));
        DB::table('cxp_movimientos')->insert(array_merge($key,
            ['core_tercero_id' => 1, 'detalle' => 'prima_legal', 'saldo_pendiente' => 1000]));
        try {
            $this->servicio()->contabilizar();
            $this->fail('Debe conciliar el auxiliar anterior');
        } catch (RuntimeException $error) {
            $this->assertContains('Concilie ese auxiliar', $error->getMessage());
            $this->assertEquals(1, DB::table('cxp_movimientos')->count());
            $this->assertEquals(1, DB::table('nom_contabilizaciones_procesos')->count());
            $this->assertEquals(0, DB::table('contab_movimientos')->count());
            $this->assertEquals(0, DB::table('contab_doc_encabezados')->count());
        }
    }

    public function test_prima_sin_pago_no_borra_el_pasivo_y_revierte_el_lote()
    {
        ConsolidadoPrestacionesSociales::query()->update(['fecha_fin_mes' => '2026-05-30', 'estado' => 'Saldo inicial']);
        DB::table('nom_contratos')->where('id', 1)->update(['fecha_ingreso' => '2026-01-01']);
        try {
            (new ConsolidadoPrestacionesController)->generar(new Request([
                'fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1]));
            $this->fail('No debe eliminar un saldo sin pago');
        } catch (RuntimeException $error) {
            $this->assertContains('no registra pago verificable', $error->getMessage());
            $this->assertEquals(4, ConsolidadoPrestacionesSociales::count());
            $this->assertEquals(400, ConsolidadoPrestacionesSociales::sum('valor_acumulado'));
        }
    }

    public function test_vacaciones_negativas_historicas_se_arrastran_y_la_causacion_se_contabiliza()
    {
        ConsolidadoPrestacionesSociales::query()->update(['fecha_fin_mes' => '2026-05-30', 'estado' => 'Saldo inicial']);
        ConsolidadoPrestacionesSociales::where('tipo_prestacion', 'vacaciones')->update(['valor_acumulado' => -840278]);
        DB::table('nom_contratos')->where('id', 1)->update(['fecha_ingreso' => '2026-01-01', 'sueldo' => 2625000]);
        DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
            'nom_contrato_id' => 1, 'fecha' => '2026-06-30', 'nom_concepto_id' => 2, 'valor_devengo' => 250000]);
        $mayo = DB::table('nom_consolidados_prestaciones_sociales')->orderBy('id')->get();
        $nomina = DB::table('nom_doc_registros')->orderBy('id')->get();
        $request = new Request(['fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 0]);
        $preview = (new ConsolidadoPrestacionesController)->generar($request);
        $this->assertEquals(-730903, $preview[0]->valor_acumulado);
        $this->assertContains('Saldo negativo de vacaciones', $preview[0]->observacion);
        $request->merge(['almacenar_registros' => 1]);
        (new ConsolidadoPrestacionesController)->generar($request);
        $junio = ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-06-30')->where('tipo_prestacion', 'vacaciones')->first();
        $this->assertEquals(-840278, $junio->valor_acumulado_mes_anterior);
        $this->assertEquals(0, $junio->valor_pagado_mes);
        $this->assertEquals(109375, $junio->valor_consolidado_mes);
        $this->assertEquals(-730903, $junio->valor_acumulado);
        $header = $this->servicio()->contabilizar();
        $this->assertEquals($header->id, $this->servicio()->contabilizar()->id);
        $vacaciones = DB::table('contab_movimientos')->where('detalle_operacion', 'Provisión vacaciones; contrato 1');
        $this->assertEquals(109375, (clone $vacaciones)->sum('valor_debito'));
        $this->assertEquals(-109375, (clone $vacaciones)->sum('valor_credito'));
        $this->assertEquals(0, DB::table('contab_movimientos')->sum('valor_saldo'));
        $this->assertEquals($mayo, DB::table('nom_consolidados_prestaciones_sociales')
            ->where('fecha_fin_mes', '2026-05-30')->orderBy('id')->get());
        $this->assertEquals($nomina, DB::table('nom_doc_registros')->orderBy('id')->get());
        DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
            'nom_contrato_id' => 1, 'fecha' => '2026-07-30', 'nom_concepto_id' => 1]);
        (new ConsolidadoPrestacionesController)->generar(new Request([
            'fecha_final_promedios' => '2026-07-30', 'almacenar_registros' => 1]));
        $julio = ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-07-30')->where('tipo_prestacion', 'vacaciones')->first();
        $this->assertEquals(-730903, $julio->valor_acumulado_mes_anterior);
        $this->assertEquals(109375, $julio->valor_consolidado_mes);
        $this->assertEquals(-621528, $julio->valor_acumulado);
    }

    public function test_pago_anticipado_vacaciones_permite_saldo_negativo_sin_repetir_el_pago_en_contabilidad()
    {
        ConsolidadoPrestacionesSociales::query()->update(['fecha_fin_mes' => '2026-05-30', 'estado' => 'Saldo inicial']);
        DB::table('nom_contratos')->where('id', 1)->update(['fecha_ingreso' => '2026-01-01']);
        foreach ([[1, 1000000], [2, 250000]] as $pago) {
            DB::table('nom_doc_registros')->insert(['core_empresa_id' => 1, 'core_tercero_id' => 1,
                'nom_contrato_id' => 1, 'fecha' => '2026-06-30', 'nom_concepto_id' => $pago[0], 'valor_devengo' => $pago[1]]);
        }
        (new ConsolidadoPrestacionesController)->generar(new Request([
            'fecha_final_promedios' => '2026-06-30', 'almacenar_registros' => 1]));
        $vac = ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '2026-06-30')->where('tipo_prestacion', 'vacaciones')->first();
        $this->assertEquals(100, $vac->valor_acumulado_mes_anterior);
        $this->assertEquals(1000000, $vac->valor_pagado_mes);
        $this->assertEquals(125000, $vac->valor_consolidado_mes);
        $this->assertEquals(-874900, $vac->valor_acumulado);
        $this->servicio()->contabilizar();
        $lineas = DB::table('contab_movimientos')->where('detalle_operacion', 'Provisión vacaciones; contrato 1');
        $this->assertEquals(2, (clone $lineas)->count());
        $this->assertEquals(125000, (clone $lineas)->sum('valor_debito'));
        $this->assertEquals(-125000, (clone $lineas)->sum('valor_credito'));
        $this->assertEquals(0, DB::table('contab_movimientos')->sum('valor_saldo'));
    }

    public function test_no_contabiliza_saldos_acumulados_negativos_de_otras_prestaciones()
    {
        foreach (['prima_legal', 'cesantias', 'intereses_cesantias'] as $tipo) {
            ConsolidadoPrestacionesSociales::where('tipo_prestacion', $tipo)->update(['valor_acumulado' => -185426]);
            $this->rechazaSinEscrituras(function () { $this->servicio()->contabilizar(); });
            ConsolidadoPrestacionesSociales::where('tipo_prestacion', $tipo)->update(['valor_acumulado' => 100]);
        }
    }

    public function test_vacaciones_con_acumulado_negativo_no_autorizan_provision_mensual_negativa()
    {
        ConsolidadoPrestacionesSociales::where('tipo_prestacion', 'vacaciones')->update([
            'valor_acumulado' => -840278, 'valor_consolidado_mes' => -109375]);
        $this->rechazaSinEscrituras(function () { $this->servicio()->contabilizar(); });
    }

    protected function prepararComplementos($valorOriginal = 100)
    {
        require_once __DIR__.'/../../database/migrations/2026_12_16_000008_create_nom_provisiones_complementos.php';
        (new CreateNomProvisionesComplementos)->up();
        // Equivalente SQLite de la unicidad mensual generada en MySQL: los complementos quedan fuera.
        DB::statement("CREATE UNIQUE INDEX provision_general_unica ON nom_contabilizaciones_procesos (core_empresa_id, substr(fecha,1,7)) WHERE proceso_contabilizado = 'provision_prestaciones_sociales'");
        DB::table('nom_contratos')->where('id',1)->update(['fecha_ingreso'=>'2026-08-01']);
        ConsolidadoPrestacionesSociales::query()->update(['fecha_fin_mes'=>'2026-08-30',
            'valor_consolidado_mes'=>$valorOriginal,'valor_acumulado'=>$valorOriginal]);
        DB::table('nom_conceptos')->insert(['id'=>100,'modo_liquidacion_id'=>1,'forma_parte_basico'=>1]);
        $header = $this->servicio('2026-08-30')->contabilizar();
        DB::table('nom_doc_registros')->insert(['nom_contrato_id'=>1,'core_tercero_id'=>1,'core_empresa_id'=>1,
            'fecha'=>'2026-08-30','nom_concepto_id'=>100,'valor_devengo'=>3000000]);
        return $header;
    }

    protected function generarComplemento($ids = [1], $guardar = true)
    {
        return (new ConsolidadoPrestacionesController)->generar(new Request([
            'fecha_final_promedios'=>'2026-08-30','complemento'=>1,'nom_contrato_ids'=>$ids,
            'almacenar_registros'=>$guardar ? 1 : 0,'motivo_complemento'=>'Nómina liquidada posteriormente'
        ]));
    }

    protected function contabilidadComplemento($id = 1, $fecha = '2026-08-30')
    {
        return new App\Nomina\Services\ContabilizacionComplementoProvision($fecha,15,$id);
    }

    public function test_complemento_faltante_respeta_original_y_repeticion_no_duplica()
    {
        $original=$this->prepararComplementos(0);
        DB::table('core_terceros')->insert(['id'=>3,'core_empresa_id'=>1,'numero_identificacion'=>'3','descripcion'=>'Pendiente']);
        DB::table('nom_contratos')->insert(['id'=>3,'core_tercero_id'=>3,'grupo_empleado_id'=>1,
            'fecha_ingreso'=>'2026-08-01','contrato_hasta'=>'2027-06-30','estado'=>'Activo','tipo_cotizante'=>1,'sueldo'=>3000000]);
        DB::table('nom_doc_registros')->insert(['nom_contrato_id'=>3,'core_tercero_id'=>3,'core_empresa_id'=>1,
            'fecha'=>'2026-08-30','nom_concepto_id'=>100,'valor_devengo'=>3000000]);
        $movOriginal=DB::table('contab_movimientos')->orderBy('id')->get();
        $saldosOriginal=DB::table('nom_consolidados_prestaciones_sociales')->orderBy('id')->get();
        $this->generarComplemento([3],false);
        $this->assertEquals(0,DB::table('nom_provisiones_complementos')->count());
        $this->generarComplemento([3]); $this->generarComplemento([3]);
        $this->assertEquals(1,DB::table('nom_provisiones_complementos')->count());
        $this->assertEquals($saldosOriginal,DB::table('nom_consolidados_prestaciones_sociales')->orderBy('id')->get());
        $header=$this->contabilidadComplemento(3)->contabilizar();
        $this->assertNotEquals($original->id,$header->id);
        $this->assertEquals(4,ConsolidadoPrestacionesSociales::where('nom_contrato_id',3)->where('estado','Contabilizado')->count());
        $this->assertEquals($movOriginal,DB::table('contab_movimientos')->where('consecutivo',$original->consecutivo)->orderBy('id')->get());
        $this->assertEquals($header->id,$this->contabilidadComplemento(3)->contabilizar()->id);
        $this->generarComplemento([3]);
        $this->assertEquals(1,DB::table('nom_provisiones_complementos')->count());
        $this->assertEquals($original->id,$this->servicio('2026-08-30')->contabilizar()->id);
    }

    public function test_complemento_contabiliza_solo_diferencia_y_retiro_restaura_saldos()
    {
        $original=$this->prepararComplementos();
        $antes=DB::table('nom_consolidados_prestaciones_sociales')->orderBy('id')->get();
        $this->generarComplemento();
        $ajuste=App\Nomina\ComplementoProvision::first();
        $nuevos=json_decode($ajuste->datos_nuevos,true);
        $esperado=array_sum(array_map(function ($fila) { return abs($fila['valor_consolidado_mes'] - 100); },$nuevos));
        $header=$this->contabilidadComplemento()->contabilizar();
        $this->assertEquals($esperado,$header->valor_total);
        $this->assertEquals(400,DB::table('contab_doc_encabezados')->where('id',$original->id)->value('valor_total'));
        $this->assertEquals(0,DB::table('contab_movimientos')->where('consecutivo',$header->consecutivo)->sum('valor_saldo'));
        $proceso=App\Nomina\ContabilizacionProceso::where('proceso_contabilizado',App\Nomina\Services\ContabilizacionComplementoProvision::PROCESO)->first();
        $this->assertEquals('ok',App\Nomina\Services\ContabilizacionComplementoProvision::retirar_complemento($proceso));
        $restaurados=DB::table('nom_consolidados_prestaciones_sociales')->orderBy('id')->get();
        foreach ($antes as $i=>$fila) {
            foreach (['valor_acumulado','valor_consolidado_mes','estado','id'] as $campo) {
                $this->assertEquals($fila->$campo,$restaurados[$i]->$campo);
            }
        }
        $this->assertEquals('Anulado',$ajuste->fresh()->estado);
    }

    public function test_complemento_propaga_saldos_solo_del_contrato_y_exige_orden_mensual()
    {
        $this->prepararComplementos();
        foreach (ConsolidadoPrestacionesSociales::all() as $fila) {
            $datos=$fila->getAttributes(); unset($datos['id'],$datos['created_at'],$datos['updated_at']);
            $datos['fecha_fin_mes']='2026-09-30'; $datos['valor_acumulado_mes_anterior']=100;
            $datos['valor_acumulado']=200; $datos['estado']='Activo';
            ConsolidadoPrestacionesSociales::create($datos);
        }
        $this->servicio('2026-09-30')->contabilizar();
        DB::table('nom_doc_registros')->insert(['nom_contrato_id'=>1,'core_tercero_id'=>1,'core_empresa_id'=>1,
            'fecha'=>'2026-09-30','nom_concepto_id'=>100,'valor_devengo'=>3000000]);
        $this->generarComplemento();
        $this->assertEquals(2,DB::table('nom_provisiones_complementos')->where('estado','Pendiente')->count());
        try { $this->contabilidadComplemento(1,'2026-09-30')->contabilizar(); $this->fail('No puede saltar agosto'); }
        catch (RuntimeException $e) { $this->assertContains('primero',$e->getMessage()); }
        $this->contabilidadComplemento()->contabilizar();
        $this->contabilidadComplemento(1,'2026-09-30')->contabilizar();
        foreach (ConsolidadoPrestacionesSociales::where('fecha_fin_mes','2026-09-30')->get() as $septiembre) {
            $agosto=ConsolidadoPrestacionesSociales::where('fecha_fin_mes','2026-08-30')->where('tipo_prestacion',$septiembre->tipo_prestacion)->first();
            $this->assertEquals($agosto->valor_acumulado,$septiembre->valor_acumulado_mes_anterior);
        }
        $this->assertEquals(0,DB::table('nom_provisiones_complementos')->where('estado','Pendiente')->count());
    }

    public function test_complemento_rechaza_empresa_ajena_y_snapshot_alterado()
    {
        $this->prepararComplementos();
        try { $this->generarComplemento([2]); $this->fail('No debe aceptar otra empresa'); }
        catch (InvalidArgumentException $e) { $this->assertContains('otra empresa',$e->getMessage()); }
        $this->generarComplemento();
        ConsolidadoPrestacionesSociales::where('tipo_prestacion','vacaciones')->update(['valor_acumulado'=>200]);
        try { $this->contabilidadComplemento()->contabilizar(); $this->fail('No debe contabilizar datos diferentes'); }
        catch (RuntimeException $e) { $this->assertContains('cambió',$e->getMessage()); }
        $this->assertEquals(1,DB::table('contab_doc_encabezados')->count());
        $this->assertEquals('Pendiente',App\Nomina\ComplementoProvision::first()->estado);
    }

    public function test_complemento_fallo_de_movimiento_revierte_documento_saldos_y_estado()
    {
        $this->prepararComplementos(); $this->generarComplemento();
        $tablas=['contab_doc_encabezados','contab_movimientos','contab_doc_registros','cxp_movimientos',
            'nom_contabilizaciones_procesos','nom_consolidados_prestaciones_sociales','nom_provisiones_complementos'];
        $antes=[]; foreach ($tablas as $tabla) { $antes[$tabla]=DB::table($tabla)->orderBy('id')->get(); }
        ContabMovimiento::creating(function () { throw new RuntimeException('Fallo de complemento simulado'); });
        try { $this->contabilidadComplemento()->contabilizar(); $this->fail('Debe fallar'); }
        catch (RuntimeException $e) { $this->assertContains('simulado',$e->getMessage()); }
        foreach ($tablas as $tabla) { $this->assertEquals($antes[$tabla],DB::table($tabla)->orderBy('id')->get(),$tabla); }
    }

    public function test_complemento_negativo_invierte_partidas_y_exige_conciliar_cxp()
    {
        $this->prepararComplementos(1000000); $this->generarComplemento();
        try { $this->contabilidadComplemento()->contabilizar(); $this->fail('Debe proteger CxP pendientes'); }
        catch (RuntimeException $e) { $this->assertContains('CxP pendientes',$e->getMessage()); }
        DB::table('cxp_movimientos')->update(['saldo_pendiente'=>0,'valor_pagado'=>DB::raw('valor_documento')]);
        $header=$this->contabilidadComplemento()->contabilizar();
        $lineas=DB::table('contab_movimientos')->where('consecutivo',$header->consecutivo)->get();
        foreach ($lineas as $linea) {
            if ($linea->contab_cuenta_id == 10) { $this->assertLessThan(0,$linea->valor_credito); $this->assertEquals(0,$linea->valor_debito); }
            if ($linea->contab_cuenta_id == 20) { $this->assertGreaterThan(0,$linea->valor_debito); $this->assertEquals(0,$linea->valor_credito); }
        }
        $this->assertEquals(0,DB::table('contab_movimientos')->where('consecutivo',$header->consecutivo)->sum('valor_saldo'));
    }

    public function test_complemento_sin_diferencia_de_gasto_actualiza_saldo_con_trazabilidad()
    {
        $this->prepararComplementos(); $this->generarComplemento();
        $this->contabilidadComplemento()->contabilizar();
        DB::table('nom_doc_registros')->insert(['nom_contrato_id'=>1,'core_tercero_id'=>1,'core_empresa_id'=>1,
            'fecha'=>'2026-08-30','nom_concepto_id'=>1,'valor_devengo'=>500]);
        $antes=ConsolidadoPrestacionesSociales::where('tipo_prestacion','vacaciones')->first()->valor_acumulado;
        $this->generarComplemento();
        $header=$this->contabilidadComplemento()->contabilizar();
        $this->assertEquals(0,$header->valor_total);
        $this->assertEquals(0,DB::table('contab_movimientos')->where('consecutivo',$header->consecutivo)->count());
        $this->assertEquals($antes-500,ConsolidadoPrestacionesSociales::where('tipo_prestacion','vacaciones')->first()->valor_acumulado);
        $this->assertEquals($header->id,$this->contabilidadComplemento()->contabilizar()->id);
        $this->assertEquals(2,DB::table('nom_provisiones_complementos')->where('estado','Contabilizado')->count());
    }

    public function test_complemento_pendiente_bloquea_proceso_general_y_no_reescribe_otras_personas()
    {
        $this->prepararComplementos(); $this->generarComplemento();
        try { $this->servicio('2026-08-30')->contabilizar(); $this->fail('Debe terminar los complementos pendientes'); }
        catch (RuntimeException $e) { $this->assertContains('complementos pendientes',$e->getMessage()); }
        $this->assertEquals(1,DB::table('contab_doc_encabezados')->count());
        $this->assertEquals(400,ConsolidadoPrestacionesSociales::sum('valor_consolidado_mes'));
        $this->assertContains('complementos',$this->servicio('2026-08-30')->retirar_contabilizacion('2026-08-30'));
    }

    public function test_complemento_revalida_nomina_modificada_despues_de_generar()
    {
        $this->prepararComplementos(); $this->generarComplemento();
        DB::table('nom_doc_registros')->insert(['nom_contrato_id'=>1,'core_tercero_id'=>1,'core_empresa_id'=>1,
            'fecha'=>'2026-08-30','nom_concepto_id'=>1,'valor_devengo'=>500]);
        try { $this->contabilidadComplemento()->contabilizar(); $this->fail('Debe recalcular con la nómina nueva'); }
        catch (RuntimeException $e) { $this->assertContains('cambiaron después',$e->getMessage()); }
        $this->assertEquals(1,DB::table('contab_doc_encabezados')->count());
        $this->generarComplemento();
        $this->contabilidadComplemento()->contabilizar();
        $this->assertEquals(1,DB::table('nom_provisiones_complementos')->count());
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
            'nom_contratos' => 'clase_contrato TEXT, core_tercero_id INTEGER, grupo_empleado_id INTEGER, fecha_ingreso TEXT, contrato_hasta TEXT, estado TEXT, tipo_cotizante TEXT, sueldo REAL',
            'core_tipos_docs_apps' => 'estado TEXT, prefijo TEXT',
            'sys_tipos_transacciones' => '',
            'core_transaccion_tiene_documento' => 'core_tipo_transaccion_id INTEGER, core_tipo_doc_id INTEGER',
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
            'nom_doc_encabezados' => 'tipo_liquidacion TEXT, estado TEXT',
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
