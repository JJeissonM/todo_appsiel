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
            'contab_retenciones'=>'id INTEGER, descripcion TEXT, cta_compras_id INTEGER, cta_compras_devol_id INTEGER',
            'contab_retenciones_reporte_config'=>'core_empresa_id INTEGER',
            'contab_registros_retenciones'=>'id INTEGER, core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, tipo TEXT, contab_retencion_id INTEGER, core_tercero_id INTEGER, fecha TEXT, estado TEXT, documento_id INTEGER, documento_tabla TEXT, tasa_retencion REAL',
            'contab_movimientos'=>'id INTEGER PRIMARY KEY AUTOINCREMENT, core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, contab_cuenta_id INTEGER, core_tercero_id INTEGER, id_registro_doc_tipo_transaccion INTEGER, fecha TEXT, fecha_vencimiento TEXT, valor_debito REAL, valor_credito REAL, valor_saldo REAL, detalle_operacion TEXT, tipo_transaccion TEXT, creado_por TEXT, estado TEXT, created_at TEXT, updated_at TEXT',
            'cxp_movimientos'=>'id INTEGER PRIMARY KEY AUTOINCREMENT, core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, core_tipo_doc_app_id INTEGER, consecutivo INTEGER, core_tercero_id INTEGER, fecha TEXT, fecha_vencimiento TEXT, valor_documento REAL, valor_pagado REAL, saldo_pendiente REAL, estado TEXT, creado_por TEXT, detalle TEXT, created_at TEXT, updated_at TEXT',
        ];
        foreach ($schemas as $table=>$columns) { DB::statement('CREATE TABLE '.$table.' ('.$columns.')'); }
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
        // Los asientos y CxP de nómina no sustituyen al registro auxiliar de retención.
        $this->assertEquals(0,$report['retencion_total']);
        $this->assertCount(0,$report['terceros']);
        $this->assertCount(0,$report['detalle']);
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
}
