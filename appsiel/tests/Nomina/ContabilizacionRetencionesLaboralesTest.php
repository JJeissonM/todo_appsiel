<?php

use App\Nomina\Services\ContabilizacionDocumentoNomina;
use App\Contabilidad\Services\Retenciones\RetencionesReportService;
use App\Contabilidad\Services\Retenciones\TrazabilidadRetenciones;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ContabilizacionRetencionesLaboralesTest extends TestCase
{
    private $conexionOriginal;

    public function setUp()
    {
        parent::setUp();
        $this->conexionOriginal=DB::getDefaultConnection();
        config(['database.connections.nom_retenciones_test'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::setDefaultConnection('nom_retenciones_test');
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        config(['contabilidad.tercero_dian_id'=>90, 'nomina.cuenta_id_salarios_por_pagar'=>195,
            'nomina.tercero_id_salarios_por_pagar'=>0]);
        Auth::setUser(new App\User(['email'=>'nomina@example.test']));
        $schemas = [
            'core_terceros'=>'id INTEGER PRIMARY KEY, core_empresa_id INTEGER, tipo TEXT, descripcion TEXT, numero_identificacion TEXT, digito_verificacion TEXT, estado TEXT',
            'nom_doc_encabezados'=>'id INTEGER PRIMARY KEY, core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, fecha TEXT, estado TEXT, creado_por TEXT, updated_at TEXT',
            'nom_doc_registros'=>'id INTEGER PRIMARY KEY, nom_doc_encabezado_id INTEGER, core_empresa_id INTEGER, core_tercero_id INTEGER, nom_contrato_id INTEGER, nom_concepto_id INTEGER, valor_devengo REAL, valor_deduccion REAL',
            'nom_contratos'=>'id INTEGER PRIMARY KEY, core_tercero_id INTEGER, grupo_empleado_id INTEGER, entidad_salud_id INTEGER, entidad_pension_id INTEGER',
            'nom_empleados_del_documento'=>'nom_doc_encabezado_id INTEGER, nom_contrato_id INTEGER',
            'nom_entidades'=>'id INTEGER PRIMARY KEY, core_tercero_id INTEGER',
            'nom_pila_datos_empresa'=>'id INTEGER PRIMARY KEY, core_empresa_id INTEGER, estado TEXT, operador_pila_core_tercero_id INTEGER',
            'nom_conceptos'=>'id INTEGER PRIMARY KEY, descripcion TEXT, naturaleza TEXT, modo_liquidacion_id INTEGER, cpto_dian_id INTEGER',
            'nom_elect_cat_cptos_dian'=>'id INTEGER PRIMARY KEY, codigo TEXT',
            'nom_equivalencias_contables'=>'id INTEGER PRIMARY KEY, core_empresa_id INTEGER, nom_concepto_id INTEGER, nom_grupo_empleado_id INTEGER, contab_cuenta_id INTEGER, tipo_causacion TEXT, tipo_movimiento TEXT, tercero_movimiento TEXT, core_tercero_id INTEGER, estado TEXT',
            'contab_cuentas'=>'id INTEGER PRIMARY KEY, core_empresa_id INTEGER, codigo TEXT, descripcion TEXT',
            'core_tipos_docs_apps'=>'id INTEGER PRIMARY KEY, prefijo TEXT',
            'contab_categorias_retenciones'=>'id INTEGER PRIMARY KEY, descripcion TEXT, nombre_corto TEXT',
            'contab_retenciones'=>'id INTEGER PRIMARY KEY AUTOINCREMENT, categoria_retenciones_id INTEGER, descripcion TEXT, nombre_corto TEXT, tasa_retencion REAL, cta_compras_id INTEGER, cta_compras_devol_id INTEGER, cta_ventas_id INTEGER, cta_ventas_devol_id INTEGER, estado TEXT, created_at TEXT, updated_at TEXT',
            'contab_retenciones_reporte_config'=>'core_empresa_id INTEGER',
            'contab_registros_retenciones'=>'id INTEGER PRIMARY KEY AUTOINCREMENT, core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, tipo TEXT, contab_retencion_id INTEGER, core_tercero_id INTEGER, fecha TEXT, estado TEXT, documento_id INTEGER, documento_tabla TEXT, tasa_retencion REAL, valor_base_retencion REAL, valor REAL, detalle TEXT, compras_doc_registro_id INTEGER, numero_certificado TEXT, fecha_certificado TEXT, fecha_recepcion_certificado TEXT, numero_doc_identidad_agente_retencion TEXT, razon_social_agente_retencion TEXT, tipo_persona_retenida TEXT, creado_por TEXT, modificado_por TEXT, created_at TEXT, updated_at TEXT',
            'cxp_abonos'=>'id INTEGER PRIMARY KEY, core_empresa_id INTEGER, doc_cxp_transacc_id INTEGER, doc_cxp_tipo_doc_id INTEGER, doc_cxp_consecutivo INTEGER',
            'cxc_abonos'=>'id INTEGER PRIMARY KEY, core_empresa_id INTEGER, doc_cxc_transacc_id INTEGER, doc_cxc_tipo_doc_id INTEGER, doc_cxc_consecutivo INTEGER',
            'cxc_movimientos'=>'id INTEGER PRIMARY KEY, core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER',
            'contab_movimientos'=>'id INTEGER PRIMARY KEY AUTOINCREMENT, core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, contab_cuenta_id INTEGER, core_tercero_id INTEGER, id_registro_doc_tipo_transaccion INTEGER, fecha TEXT, fecha_vencimiento TEXT, valor_debito REAL, valor_credito REAL, valor_saldo REAL, detalle_operacion TEXT, tipo_transaccion TEXT, creado_por TEXT, estado TEXT, created_at TEXT, updated_at TEXT',
            'cxp_movimientos'=>'id INTEGER PRIMARY KEY AUTOINCREMENT, core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, core_tercero_id INTEGER, fecha TEXT, fecha_vencimiento TEXT, valor_documento REAL, valor_pagado REAL, saldo_pendiente REAL, estado TEXT, creado_por TEXT, detalle TEXT, created_at TEXT, updated_at TEXT',
        ];
        foreach ($schemas as $table=>$columns) { DB::statement('CREATE TABLE '.$table.' ('.$columns.')'); }
        DB::table('contab_categorias_retenciones')->insert(['id'=>3,'nombre_corto'=>'RTEFTE','descripcion'=>'Retención en la fuente renta']);
        DB::table('core_terceros')->insert(['id'=>90,'core_empresa_id'=>1,'tipo'=>'Persona jurídica','descripcion'=>'DIAN','numero_identificacion'=>'800197268','estado'=>'Activo']);
        DB::table('nom_doc_encabezados')->insert(['id'=>1,'core_empresa_id'=>1,'core_tipo_transaccion_id'=>14,'core_tipo_doc_app_id'=>21,'consecutivo'=>373,'fecha'=>'2026-11-30','estado'=>'Activo','creado_por'=>'nomina@example.test']);
        DB::table('core_tipos_docs_apps')->insert(['id'=>21,'prefijo'=>'NM']);
        foreach ([[159,'236505','SALARIOS Y PAGOS LABORALES'],[195,'250505','SALARIOS POR PAGAR'],[300,'510506','SUELDOS']] as $c) {
            DB::table('contab_cuentas')->insert(['id'=>$c[0],'core_empresa_id'=>1,'codigo'=>$c[1],'descripcion'=>$c[2]]);
        }
        DB::table('nom_elect_cat_cptos_dian')->insert([['id'=>42,'codigo'=>'RETENCION_FUENTE'],['id'=>1,'codigo'=>'SUELDO']]);
        foreach ([[69,'Retención automática','deduccion',3,42],[70,'Retención manual','deduccion',2,42],[1,'Sueldo','devengo',1,1],[52,'Reintegro de retención','devengo',2,1]] as $c) {
            DB::table('nom_conceptos')->insert(['id'=>$c[0],'descripcion'=>$c[1],'naturaleza'=>$c[2],'modo_liquidacion_id'=>$c[3],'cpto_dian_id'=>$c[4]]);
            foreach ([1,2] as $grupo) {
                DB::table('nom_equivalencias_contables')->insert(['id'=>$c[0]*10+$grupo,'core_empresa_id'=>1,'nom_concepto_id'=>$c[0],'nom_grupo_empleado_id'=>$grupo,'contab_cuenta_id'=>$c[2]==='deduccion'?159:300,'tipo_causacion'=>'causacion','tipo_movimiento'=>$c[2]==='deduccion'?'credito':'debito','tercero_movimiento'=>'empleado','core_tercero_id'=>0,'estado'=>'Activo']);
            }
        }
        foreach ([630000,2117725,420000,393750,945000] as $i=>$valor) {
            $id=10+$i;
            DB::table('core_terceros')->insert(['id'=>$id,'core_empresa_id'=>1,'tipo'=>'Persona natural','descripcion'=>'Empleado '.$id,'numero_identificacion'=>'500'.$id,'estado'=>'Activo']);
            DB::table('nom_contratos')->insert(['id'=>$id,'core_tercero_id'=>$id,'grupo_empleado_id'=>$i%2+1]);
            DB::table('nom_empleados_del_documento')->insert(['nom_doc_encabezado_id'=>1,'nom_contrato_id'=>$id]);
            foreach ([[100+$i,1,5000000,0],[200+$i,$i%2?70:69,0,$valor]] as $r) {
                DB::table('nom_doc_registros')->insert(['id'=>$r[0],'nom_doc_encabezado_id'=>1,'core_empresa_id'=>1,'core_tercero_id'=>$id,'nom_contrato_id'=>$id,'nom_concepto_id'=>$r[1],'valor_devengo'=>$r[2],'valor_deduccion'=>$r[3]]);
            }
        }
    }

    public function tearDown()
    {
        App\CxP\CxpMovimiento::flushEventListeners();
        DB::purge('nom_retenciones_test');
        DB::setDefaultConnection($this->conexionOriginal);
        parent::tearDown();
    }

    public function test_contabiliza_retenciones_y_cxp_dian_conservando_neto_y_beneficiarios()
    {
        $service=new ContabilizacionDocumentoNomina(1);
        $preview=$service->get_lineas_html_movimiento_contable();
        $retenciones=array_values(array_filter($preview,function($r){return strpos($r->concepto,'Retención')!==false;}));
        $this->assertCount(5,$retenciones);
        foreach ($retenciones as $r) {
            $this->assertSame('Crear CxP',$r->tipo_causacion);
            $this->assertContains('DIAN',$r->tercero_movimiento);
            $this->assertSame(0,$r->error);
        }
        $service->almacenar_movimiento_contable();
        $this->assertSame('Contabilizado',DB::table('nom_doc_encabezados')->value('estado'));
        $this->assertEquals(4506475,DB::table('cxp_movimientos')->where('core_tercero_id',90)->sum('saldo_pendiente'));
        $this->assertEquals(20493525,DB::table('cxp_movimientos')->where('core_tercero_id','<>',90)->sum('saldo_pendiente'));
        $this->assertEquals(0,DB::table('contab_movimientos')->sum('valor_saldo'));
        $this->assertEquals(5,DB::table('contab_movimientos')->where('contab_cuenta_id',159)->where('core_tercero_id',90)->count());
        foreach (DB::table('cxp_movimientos')->where('core_tercero_id',90)->get() as $cxp) {
            $this->assertSame('Pendiente',$cxp->estado);
            $this->assertEquals(0,$cxp->valor_pagado);
            $this->assertContains('Empleado tercero #',$cxp->detalle);
        }
        // La regla no reescribe la configuración persistida.
        $this->assertEquals(0,DB::table('nom_equivalencias_contables')->where('tipo_causacion','crear_cxp')->count());
        $filtros=['fecha_desde'=>'2026-11-01','fecha_hasta'=>'2026-11-30','naturaleza'=>'practicada','tipo_impuesto'=>'FUENTE'];
        $report=(new RetencionesReportService)->generar(1,$filtros);
        $this->assertEquals(450647500,$report['retencion_total']);
        $this->assertCount(5,$report['terceros']);
        $this->assertCount(5,$report['detalle']);
        $this->assertEquals(1,DB::table('contab_retenciones')->count());
        foreach ($report['detalle'] as $r) {
            $this->assertTrue($r->base_desconocida);
            $this->assertNull($r->tasa_retencion);
            $this->assertNotEquals(90,$r->core_tercero_id);
            $this->assertEquals(1,$r->documento_id);
        }
        $this->assertSame([10,11,12,13,14],array_map(function($r){return (int)$r->core_tercero_id;},$report['detalle']->all()));
        $empleados=[];
        foreach (DB::table('contab_movimientos')->where('contab_cuenta_id',159)->orderBy('id')->get() as $m) {
            $origen=(new TrazabilidadRetenciones)->resolver((array)$m);
            $empleados[]=(int)$origen['core_tercero_id'];
        }
        $this->assertSame([10,11,12,13,14],$empleados);
        try {
            (new ContabilizacionDocumentoNomina(1))->almacenar_movimiento_contable();
            $this->fail('Debe impedir una segunda contabilización.');
        } catch (RuntimeException $e) {
            $this->assertEquals(10,DB::table('cxp_movimientos')->count());
        }
    }

    public function test_dian_sin_configurar_inexistente_inactiva_o_de_otra_empresa_bloquea_el_documento()
    {
        foreach ([0,999,90,91] as $dianId) {
            config(['contabilidad.tercero_dian_id'=>$dianId]);
            DB::table('core_terceros')->where('id',90)->update(['estado'=>'Inactivo']);
            DB::table('core_terceros')->where('id',91)->delete();
            DB::table('core_terceros')->insert(['id'=>91,'core_empresa_id'=>2,'estado'=>'Activo']);
            $service=new ContabilizacionDocumentoNomina(1);
            $preview=$service->get_lineas_html_movimiento_contable();
            $errores=array_filter($preview,function($r){return strpos($r->observacion,'Configure un tercero DIAN')!==false;});
            $this->assertCount(5,$errores);
            try {
                $service->almacenar_movimiento_contable();
                $this->fail('No debe contabilizarse sin DIAN válida.');
            } catch (RuntimeException $e) {
                $this->assertEquals(0,DB::table('contab_movimientos')->count());
                $this->assertEquals(0,DB::table('cxp_movimientos')->count());
                $this->assertSame('Activo',DB::table('nom_doc_encabezados')->value('estado'));
            }
        }
    }

    public function test_reintegros_y_otras_deducciones_conservan_su_equivalencia()
    {
        DB::table('nom_doc_registros')->where('nom_concepto_id',69)->update(['nom_concepto_id'=>52,'valor_devengo'=>1000,'valor_deduccion'=>0]);
        DB::table('nom_conceptos')->where('id',70)->update(['cpto_dian_id'=>1]);
        config(['contabilidad.tercero_dian_id'=>0]);
        $service=new ContabilizacionDocumentoNomina(1);
        $service->set_movimiento_contabilizar();
        foreach ($service->movimiento_contabilizar as $m) {
            $this->assertNotEquals(90,$m->tercero->id);
            if (!$m->es_contrapartida) { $this->assertSame('causacion',$m->tipo_transaccion); }
        }
        $service->almacenar_movimiento_contable();
        $this->assertEquals(5,DB::table('cxp_movimientos')->count());
    }

    public function test_equivalencia_debito_no_crea_obligacion_invalida()
    {
        DB::table('nom_equivalencias_contables')->where('nom_concepto_id',69)->update(['tipo_movimiento'=>'debito']);
        $service=new ContabilizacionDocumentoNomina(1);
        $preview=$service->get_lineas_html_movimiento_contable();
        $this->assertNotEmpty(array_filter($preview,function($r){return strpos($r->observacion,'equivalencia de crédito')!==false;}));
        try {
            $service->almacenar_movimiento_contable();
            $this->fail('No debe crear CxP de retención con equivalencia de débito.');
        } catch (RuntimeException $e) {
            $this->assertEquals(0,DB::table('cxp_movimientos')->count());
            $this->assertEquals(0,DB::table('contab_movimientos')->count());
        }
    }

    public function test_sin_retencion_no_exige_dian_ni_crea_obligaciones_de_valor_cero()
    {
        DB::table('nom_doc_registros')->whereIn('nom_concepto_id',[69,70])->update(['valor_deduccion'=>0]);
        config(['contabilidad.tercero_dian_id'=>0]);
        (new ContabilizacionDocumentoNomina(1))->almacenar_movimiento_contable();
        $this->assertEquals(5,DB::table('cxp_movimientos')->count());
        $this->assertEquals(25000000,DB::table('cxp_movimientos')->sum('saldo_pendiente'));
        $this->assertEquals(0,DB::table('contab_movimientos')->where('contab_cuenta_id',159)->count());
    }

    public function test_trazabilidad_rechaza_lineas_ajenas_al_documento_o_empresa()
    {
        $base=['core_empresa_id'=>1,'core_tipo_transaccion_id'=>14,'core_tipo_doc_app_id'=>21,'consecutivo'=>373,'core_tercero_id'=>90,'id_registro_doc_tipo_transaccion'=>200];
        foreach ([['nom_doc_encabezado_id'=>2],['core_empresa_id'=>2]] as $cambio) {
            DB::table('nom_doc_registros')->where('id',200)->update(['nom_doc_encabezado_id'=>1,'core_empresa_id'=>1]);
            DB::table('nom_doc_registros')->where('id',200)->update($cambio);
            $this->assertSame([],(new TrazabilidadRetenciones)->resolver($base));
        }
    }

    public function test_un_fallo_al_crear_cxp_revierte_todo_y_permite_reintentar()
    {
        $creadas=0;
        App\CxP\CxpMovimiento::creating(function($cxp) use (&$creadas) {
            if ((int)$cxp->core_tercero_id===90 && ++$creadas===2) {
                throw new RuntimeException('Fallo de CxP simulado');
            }
        });
        try {
            (new ContabilizacionDocumentoNomina(1))->almacenar_movimiento_contable();
            $this->fail('Debe revertir el documento completo.');
        } catch (RuntimeException $e) {
            $this->assertSame('Fallo de CxP simulado',$e->getMessage());
            $this->assertEquals(0,DB::table('cxp_movimientos')->count());
            $this->assertEquals(0,DB::table('contab_movimientos')->count());
            $this->assertSame('Activo',DB::table('nom_doc_encabezados')->value('estado'));
        }
        App\CxP\CxpMovimiento::flushEventListeners();
        (new ContabilizacionDocumentoNomina(1))->almacenar_movimiento_contable();
        $this->assertEquals(5,DB::table('cxp_movimientos')->where('core_tercero_id',90)->count());
        $this->assertEquals(4506475,DB::table('cxp_movimientos')->where('core_tercero_id',90)->sum('saldo_pendiente'));
    }
    public function test_retiro_anula_retenciones_y_recontabilizacion_no_duplica_las_activas()
    {
        $service=new ContabilizacionDocumentoNomina(1);
        $service->almacenar_movimiento_contable();
        // Un comprobante de otra empresa con igual numeración debe conservarse.
        DB::table('contab_registros_retenciones')->insert(['core_empresa_id'=>2,'core_tipo_transaccion_id'=>14,'core_tipo_doc_app_id'=>21,'consecutivo'=>373,'tipo'=>'practicada','estado'=>'Activo','valor'=>999]);
        $this->assertSame('ok',$service->retirar_contabilizacion());
        $this->assertEquals(0,DB::table('contab_movimientos')->count());
        $this->assertEquals(0,DB::table('cxp_movimientos')->count());
        $this->assertEquals(5,DB::table('contab_registros_retenciones')->where('core_empresa_id',1)->where('estado','Anulado')->count());
        $this->assertEquals(1,DB::table('contab_registros_retenciones')->where('core_empresa_id',2)->where('estado','Activo')->count());
        $f=['fecha_desde'=>'2026-11-01','fecha_hasta'=>'2026-11-30','naturaleza'=>'practicada','tipo_impuesto'=>'FUENTE'];
        $this->assertCount(0,(new RetencionesReportService)->generar(1,$f)['detalle']);
        $service->almacenar_movimiento_contable();
        $this->assertEquals(5,DB::table('contab_registros_retenciones')->where('core_empresa_id',1)->where('estado','Activo')->count());
        $this->assertEquals(450647500,(new RetencionesReportService)->generar(1,$f)['retencion_total']);
    }

    public function test_abonos_cxp_o_cxc_y_valor_pagado_impiden_retiro_sin_modificar_datos()
    {
        $service=new ContabilizacionDocumentoNomina(1);
        $service->almacenar_movimiento_contable();
        DB::table('cxc_movimientos')->insert(['id'=>1,'core_empresa_id'=>1,'core_tipo_transaccion_id'=>14,'core_tipo_doc_app_id'=>21,'consecutivo'=>373]);
        $before=DB::table('contab_movimientos')->count();
        foreach (['cxp','cxc','pagado'] as $tipo) {
            if ($tipo==='pagado') {
                DB::table('cxp_movimientos')->where('core_tercero_id',90)->update(['valor_pagado'=>1]);
            } else {
                DB::table($tipo.'_abonos')->insert(['id'=>1,'core_empresa_id'=>1,'doc_'.$tipo.'_transacc_id'=>14,'doc_'.$tipo.'_tipo_doc_id'=>21,'doc_'.$tipo.'_consecutivo'=>373]);
            }
            $this->assertContains('NO puede ser retirado',$service->retirar_contabilizacion());
            $this->assertEquals($before,DB::table('contab_movimientos')->count());
            $this->assertEquals(10,DB::table('cxp_movimientos')->count());
            $this->assertEquals(1,DB::table('cxc_movimientos')->count());
            $this->assertEquals(5,DB::table('contab_registros_retenciones')->where('estado','Activo')->count());
            $this->assertSame('Contabilizado',DB::table('nom_doc_encabezados')->value('estado'));
            DB::table('cxp_abonos')->delete(); DB::table('cxc_abonos')->delete();
        }
    }

    public function test_fallo_del_registro_auxiliar_revierte_catalogo_asientos_y_cxp()
    {
        DB::statement("CREATE TRIGGER fallar_retencion BEFORE INSERT ON contab_registros_retenciones BEGIN SELECT RAISE(ABORT, 'fallo auxiliar'); END");
        try {
            (new ContabilizacionDocumentoNomina(1))->almacenar_movimiento_contable();
            $this->fail('El fallo del auxiliar debe revertir la contabilización.');
        } catch (Illuminate\Database\QueryException $e) {
            $this->assertEquals(0,DB::table('contab_movimientos')->count());
            $this->assertEquals(0,DB::table('cxp_movimientos')->count());
            $this->assertEquals(0,DB::table('contab_registros_retenciones')->count());
            $this->assertEquals(0,DB::table('contab_retenciones')->count());
            $this->assertSame('Activo',DB::table('nom_doc_encabezados')->value('estado'));
        }
    }

    public function test_fallo_al_retirar_revierte_anulacion_del_auxiliar_y_borrados()
    {
        $service=new ContabilizacionDocumentoNomina(1);
        $service->almacenar_movimiento_contable();
        $before=DB::table('contab_movimientos')->count();
        DB::statement("CREATE TRIGGER fallar_retiro BEFORE UPDATE ON nom_doc_encabezados WHEN NEW.estado='Activo' BEGIN SELECT RAISE(ABORT, 'fallo retiro'); END");
        try {
            $service->retirar_contabilizacion();
            $this->fail('El retiro fallido debe revertir todos los cambios.');
        } catch (Illuminate\Database\QueryException $e) {
            $this->assertEquals($before,DB::table('contab_movimientos')->count());
            $this->assertEquals(10,DB::table('cxp_movimientos')->count());
            $this->assertEquals(5,DB::table('contab_registros_retenciones')->where('estado','Activo')->count());
            $this->assertSame('Contabilizado',DB::table('nom_doc_encabezados')->value('estado'));
        }
        DB::statement('DROP TRIGGER fallar_retiro');
        $this->assertSame('ok',$service->retirar_contabilizacion());
    }

    public function test_auxiliar_activo_preexistente_impide_duplicar_registros()
    {
        DB::table('contab_registros_retenciones')->insert(['core_empresa_id'=>1,'core_tipo_transaccion_id'=>14,'core_tipo_doc_app_id'=>21,'consecutivo'=>373,'tipo'=>'practicada','estado'=>'Activo','valor'=>630000]);
        try {
            (new ContabilizacionDocumentoNomina(1))->almacenar_movimiento_contable();
            $this->fail('Un auxiliar previo exige conciliación antes de recontabilizar.');
        } catch (RuntimeException $e) {
            $this->assertContains('registros activos de retenciones',$e->getMessage());
            $this->assertEquals(1,DB::table('contab_registros_retenciones')->count());
            $this->assertEquals(0,DB::table('contab_movimientos')->count());
        }
    }

    public function test_reporte_senala_base_y_tarifa_pendientes_y_no_las_filtra_como_cero()
    {
        (new ContabilizacionDocumentoNomina(1))->almacenar_movimiento_contable();
        $f=['fecha_desde'=>'2026-11-01','fecha_hasta'=>'2026-11-30','naturaleza'=>'practicada','tipo_impuesto'=>'FUENTE','vista'=>'completo','detalla_terceros'=>'Si'];
        $reporte=(new RetencionesReportService)->generar(1,$f);
        $reporte['empresa']=(object)['descripcion'=>'Empresa prueba','numero_identificacion'=>'900123','digito_verificacion'=>'1'];
        $cache=sys_get_temp_dir().'/appsiel-retenciones-laborales-vistas';
        if (!is_dir($cache)) { mkdir($cache,0700,true); }
        config(['view.compiled'=>$cache]);
        $html=view('contabilidad.retenciones.reporte',$reporte)->render();
        $this->assertContains('Pendiente',$html);
        $this->assertContains('base depurada y tarifa pendientes',$html);
        $this->assertEquals(450647500,$reporte['retencion_total']);
        $this->assertCount(0,(new RetencionesReportService)->generar(1,array_merge($f,['tarifa'=>'0']))['detalle']);
        foreach ($reporte['casillas'] as $casilla) { $this->assertNotEquals(77,$casilla->casilla); }
    }

}
