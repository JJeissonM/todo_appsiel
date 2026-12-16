<?php
use App\Nomina\LibroVacacion;
use App\Nomina\NomContrato;
use App\Nomina\NomDocRegistro;
use App\Nomina\NomDocEncabezado;
use App\Nomina\ProgramacionVacacion;
use App\Nomina\ModosLiquidacion\LiquidacionPrestacionSocial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

// Regresiones de integridad: flujos reales de libro, nómina y amortización.
class IntegridadLibroVacacionesTest extends TestCase
{
    public function setUp()
    {
        parent::setUp();
        Auth::setUser(new Illuminate\Auth\GenericUser(['id'=>1,'empresa_id'=>1,'email'=>'prueba@example.test']));
        $tables=[
            'nom_libro_vacaciones'=>'nom_contrato_id INTEGER, nom_doc_encabezado_id INTEGER DEFAULT 0, novedad_tnl_id INTEGER, periodo_pagado_desde TEXT DEFAULT "0000-00-00", periodo_pagado_hasta TEXT DEFAULT "0000-00-00", periodo_causado_previsto_desde TEXT, periodo_causado_previsto_hasta TEXT, periodo_disfrute_vacacion_desde TEXT, periodo_disfrute_vacacion_hasta TEXT, dias_pagados REAL, dias_compensados REAL, dias_disfrutados REAL, dias_no_habiles REAL, valor_vacaciones REAL DEFAULT 0',
            'nom_contratos'=>'core_tercero_id INTEGER,grupo_empleado_id INTEGER,fecha_ingreso TEXT,contrato_hasta TEXT,sueldo REAL',
            'nom_novedades_tnl'=>'valor_a_pagar_eps REAL,valor_a_pagar_arl REAL,valor_a_pagar_afp REAL,valor_a_pagar_empresa REAL,nom_contrato_id INTEGER,tipo_novedad_tnl TEXT,fecha_inicial_tnl TEXT,fecha_final_tnl TEXT,cantidad_dias_tnl REAL,cantidad_horas_tnl REAL,cantidad_dias_amortizados REAL,cantidad_dias_pendientes_amortizar REAL,nom_concepto_id INTEGER,estado TEXT',
            'nom_parametros_liquidacion_prestaciones_sociales'=>'concepto_prestacion TEXT,grupo_empleado_id INTEGER,nom_concepto_id INTEGER,dias_a_liquidar REAL,sabado_es_dia_habil INTEGER',
            'nom_parametros_legales'=>'fecha_inicio TEXT,fecha_fin TEXT,estado TEXT,horas_dia_laboral REAL,horas_laborales REAL',
            'nom_doc_registros'=>'nom_doc_encabezado_id INTEGER,nom_contrato_id INTEGER,nom_concepto_id INTEGER,novedad_tnl_id INTEGER,fecha TEXT,core_empresa_id INTEGER,core_tercero_id INTEGER,estado TEXT,creado_por TEXT,modificado_por TEXT,cantidad_horas REAL,valor_devengo REAL,valor_deduccion REAL',
            'nom_conceptos'=>'descripcion TEXT,modo_liquidacion_id INTEGER,naturaleza TEXT',
            'nom_prestaciones_liquidadas'=>'nom_doc_encabezado_id INTEGER,nom_contrato_id INTEGER,prestaciones_liquidadas TEXT',
            'nom_dias_festivos'=>'fecha TEXT,observacion TEXT',
            'nom_doc_encabezados'=>'fecha TEXT,estado TEXT,core_empresa_id INTEGER,tipo_liquidacion TEXT'
        ];
        foreach($tables as $t=>$cols) DB::statement('CREATE TABLE '.$t.' (id INTEGER PRIMARY KEY AUTOINCREMENT,'.$cols.',created_at TEXT,updated_at TEXT)');
        DB::statement('CREATE TABLE core_terceros (id INTEGER PRIMARY KEY, core_empresa_id INTEGER)');
        DB::table('core_terceros')->insert(['id'=>1,'core_empresa_id'=>1]);
        require_once __DIR__.'/../../database/migrations/2026_12_16_000007_protect_libro_vacaciones.php';
        (new ProtectLibroVacaciones)->up();
        DB::table('nom_doc_encabezados')->insert(['id'=>601,'fecha'=>'2026-12-31','estado'=>'Activo','core_empresa_id'=>1]);
        DB::table('nom_parametros_liquidacion_prestaciones_sociales')->insert(['id'=>1,'concepto_prestacion'=>'vacaciones','grupo_empleado_id'=>1,'nom_concepto_id'=>28,'dias_a_liquidar'=>15,'sabado_es_dia_habil'=>0]);
        DB::table('nom_parametros_legales')->insert(['id'=>1,'fecha_inicio'=>'2026-01-01','fecha_fin'=>'2027-12-31','estado'=>'Activo','horas_dia_laboral'=>8,'horas_laborales'=>220]);
        DB::table('nom_conceptos')->insert(['id'=>28,'modo_liquidacion_id'=>7,'naturaleza'=>'devengo']);
        DB::table('nom_contratos')->insert(['id'=>1,'core_tercero_id'=>1,'grupo_empleado_id'=>1,'fecha_ingreso'=>'2026-07-01','contrato_hasta'=>'2027-06-30','sueldo'=>3000000]);
        config(['nomina.dias_calendario_por_dia_vacacion_legal'=>24.33,'nomina.concepto_vacaciones_dias_no_habiles'=>27]);
        $nov=ProgramacionVacacion::create(['nom_contrato_id'=>1,'nom_concepto_id'=>28,'tipo_novedad_tnl'=>'vacaciones','fecha_inicial_tnl'=>'2026-12-21','fecha_final_tnl'=>'2027-01-13','cantidad_dias_tnl'=>24,'cantidad_dias_amortizados'=>0,'cantidad_dias_pendientes_amortizar'=>24,'estado'=>'Activo']);
        LibroVacacion::create(['nom_contrato_id'=>1,'nom_doc_encabezado_id'=>0,'novedad_tnl_id'=>$nov->id,'periodo_pagado_desde'=>'0000-00-00','periodo_pagado_hasta'=>'0000-00-00','periodo_causado_previsto_desde'=>'2026-07-01','periodo_causado_previsto_hasta'=>'2027-06-30','periodo_disfrute_vacacion_desde'=>'2026-12-21','periodo_disfrute_vacacion_hasta'=>'2027-01-13','dias_pagados'=>15,'dias_compensados'=>0,'dias_disfrutados'=>15,'dias_no_habiles'=>9,'valor_vacaciones'=>0,'fecha_aviso'=>'2026-12-01','soporte_anticipo'=>'Acuerdo firmado de vacaciones anticipadas']);
    }
    public function test_calendario_legal_funciona_sin_festivos_y_no_duplica_configurados()
    {
        $service=new App\Nomina\Services\CalculoFechaVacaciones;
        $this->assertEquals('2027-01-13',$service->calcular(1,'2026-12-21',15,0)['fecha_fin']);
        foreach(['2026-12-25','2027-01-01','2027-01-11'] as $fecha)DB::table('nom_dias_festivos')->insert(['fecha'=>$fecha]);
        $this->assertEquals('2027-01-13',$service->calcular(1,'2026-12-21',15,0)['fecha_fin']);
    }
    public function test_continuacion_no_repite_pago_y_bloquea_retiro_del_pago_inicial()
    {
        $empleado=new ContratoIntegridadLibroPruebaVacaciones; $empleado->setRawAttributes(NomContrato::find(1)->getAttributes());
        $doc=new DocumentoIntegridadLibroPruebaVacaciones(['fecha'=>'2026-12-31','tipo_liquidacion'=>'nomina_mensual','core_empresa_id'=>1]);$doc->id=601;
        $r=(new VacacionesIntegridadLibroPrueba)->calcular(new LiquidacionPrestacionSocial('vacaciones',$empleado,$doc,1,'2026-12-31','2026-12-31'));
        $this->assertEquals(1500000,$r[0]['valor_devengo']);
        $this->assertEquals(601,LibroVacacion::first()->nom_doc_encabezado_id);
        $registro=NomDocRegistro::create(['nom_doc_encabezado_id'=>601,'fecha'=>'2026-12-31','nom_contrato_id'=>1,'nom_concepto_id'=>28,'novedad_tnl_id'=>1,'cantidad_horas'=>$r[0]['cantidad_horas'],'valor_devengo'=>$r[0]['valor_devengo']]);
        $registro->setRelation('encabezado_documento',$doc);$registro->setRelation('contrato',$empleado);
        $doc2=new DocumentoIntegridadLibroPruebaVacaciones(['fecha'=>'2027-01-31','tipo_liquidacion'=>'nomina_mensual','tiempo_a_liquidar'=>240]);$doc2->id=602;
        $continuacion=(new App\Nomina\ModosLiquidacion\Estrategias\TiempoNoLaborado)->calcular(new App\Nomina\ModosLiquidacion\LiquidacionConcepto(28,$empleado,$doc2));
        $this->assertCount(1,$continuacion);
        $this->assertLessThan(1,$continuacion[0]['valor_devengo']);
        $this->assertEquals(104,$continuacion[0]['cantidad_horas']);
        NomDocRegistro::create(['nom_doc_encabezado_id'=>602,'fecha'=>'2027-01-31','nom_contrato_id'=>1,'nom_concepto_id'=>28,'novedad_tnl_id'=>1,'cantidad_horas'=>104,'valor_devengo'=>$continuacion[0]['valor_devengo']]);
        $this->assertEquals(0,ProgramacionVacacion::find(1)->cantidad_dias_pendientes_amortizar);
        $this->assertEquals(601,LibroVacacion::first()->nom_doc_encabezado_id);
        try { (new VacacionesIntegridadLibroPrueba)->retirar($registro); $this->fail('Debe rechazar el retiro con amortización posterior'); }
        catch (RuntimeException $e) { $this->assertContains('Retire primero', $e->getMessage()); }
        $this->assertEquals(24,ProgramacionVacacion::find(1)->cantidad_dias_amortizados);
        $this->assertEquals(601,LibroVacacion::first()->nom_doc_encabezado_id);
        $this->assertEquals(2400000,LibroVacacion::first()->valor_vacaciones);
        $this->assertEquals(1,NomDocRegistro::where('nom_doc_encabezado_id',602)->where('nom_concepto_id',28)->count());

    }
    public function test_programacion_liquidada_rechaza_edicion_sin_alterar_importe()
    {
        DB::table('nom_novedades_tnl')->where('id',1)->update(['cantidad_dias_amortizados'=>11]);
        DB::table('nom_libro_vacaciones')->where('id',1)->update(['nom_doc_encabezado_id'=>601,'valor_vacaciones'=>1900000]);
        try {
            (new ProgramacionIntegridadLibroPrueba)->update_adicional(['fecha_inicial_tnl'=>'2026-12-21','cantidad_dias_tomados'=>20,'dias_compensados'=>0],1);
            $this->fail('Debe rechazar la edición');
        } catch (RuntimeException $e) { $this->assertContains('Retire primero', $e->getMessage()); }
        $this->assertEquals(15,LibroVacacion::first()->dias_pagados);
        $this->assertEquals(1900000,LibroVacacion::first()->valor_vacaciones);

    }
    public function test_borrar_programacion_conserva_referencia_sin_novedad_huerfana()
    {
        $nov=ProgramacionVacacion::find(1);$this->assertEquals('ok',$nov->validar_eliminacion(1));$nov->eliminar_con_dependencias();
        $this->assertEquals(0,LibroVacacion::where('novedad_tnl_id',1)->count());
        $this->assertNull(ProgramacionVacacion::find(1));
    }
    public function test_terminacion_clasifica_como_compensados()
    {
        $doc=new DocumentoIntegridadLibroPruebaVacaciones(['fecha'=>'2026-12-31','tipo_liquidacion'=>'terminacion_contrato']);$doc->id=603;
        $r=(new VacacionesIntegridadLibroPrueba)->calcular(new LiquidacionPrestacionSocial('vacaciones',NomContrato::find(1),$doc,1,'2026-12-31','2026-12-31'));
        $libro=LibroVacacion::where('nom_doc_encabezado_id',603)->first();
        $this->assertEquals(15,$libro->dias_pagados);$this->assertEquals(15,$libro->dias_compensados);$this->assertEquals(0,$libro->dias_disfrutados);
    }
    public function test_fallo_al_guardar_programacion_revierte_libro()
    {
        $nov=ProgramacionVacacion::create(['nom_contrato_id'=>1,'fecha_inicial_tnl'=>'2027-02-01','estado'=>'Pendiente']);
        ProgramacionVacacion::saving(function($modelo)use($nov){if($modelo->id==$nov->id)throw new RuntimeException('Fallo simulado al guardar programación');});
        try {
            (new ProgramacionIntegridadLibroPrueba)->store_adicional(['fecha_inicial_tnl'=>'2027-02-01','cantidad_dias_tomados'=>15,'dias_compensados'=>0],$nov);
            $this->fail('Debe producirse el fallo simulado');
        } catch(RuntimeException $error) {
            $this->assertContains('Fallo simulado',$error->getMessage());
            $this->assertEquals(0,LibroVacacion::where('novedad_tnl_id',$nov->id)->count());
            $this->assertEquals('Pendiente',ProgramacionVacacion::find($nov->id)->estado);
        } finally { ProgramacionVacacion::flushEventListeners(); }
    }
    public function test_reporte_historico_no_resta_pagos_futuros_y_si_los_pagos_efectivos()
    {
        $reporte=new App\Http\Controllers\Nomina\ReporteController;
        $empleado=NomContrato::find(1);
        $antes=$reporte->get_dias_pendientes($empleado,'2026-11-30');
        // El pago corresponde al documento de diciembre, posterior al corte consultado.
        DB::table('nom_libro_vacaciones')->where('id',1)->update(['nom_doc_encabezado_id'=>601,'periodo_pagado_desde'=>'2026-07-01','periodo_pagado_hasta'=>'2027-06-30']);
        $despues=$reporte->get_dias_pendientes($empleado,'2026-11-30');
        $this->assertEquals($antes,$despues);
        DB::table('nom_doc_encabezados')->where('id',601)->update(['fecha'=>'2026-11-20']);
        $this->assertEquals($antes - 15, $reporte->get_dias_pendientes($empleado,'2026-11-30'));
        DB::table('nom_doc_encabezados')->where('id',601)->update(['estado'=>'Anulado']);
        $this->assertEquals($antes, $reporte->get_dias_pendientes($empleado,'2026-11-30'));
    }
    public function test_periodo_auto_incluye_compensados_y_cubre_anio_bisiesto()
    {
        $v=new VacacionesIntegridadLibroPrueba;$doc=new DocumentoIntegridadLibroPruebaVacaciones(['fecha'=>'2026-12-31','tipo_liquidacion'=>'nomina_mensual']);
        $empleado=NomContrato::find(1);$empleado->fecha_ingreso='2026-01-01';
        $r=$v->periodo($empleado,$doc,10,5);
        $this->assertEquals('2026-12-31',$r['periodo_pagado_hasta']);
        $empleado->fecha_ingreso='2024-01-01';$r=$v->periodo($empleado,$doc,15);
        $this->assertEquals('2024-12-31',$r['periodo_pagado_hasta']);
    }
    public function test_historia_incompleta_bloquea_compensacion_incluso_en_previsualizacion()
    {
        NomDocRegistro::create(['nom_doc_encabezado_id'=>601,'fecha'=>'2026-12-31','nom_contrato_id'=>1,
            'nom_concepto_id'=>28,'valor_devengo'=>1500000]);
        $doc = new DocumentoIntegridadLibroPruebaVacaciones(['fecha'=>'2026-12-31','tipo_liquidacion'=>'terminacion_contrato']); $doc->id=603;
        foreach ([0,1] as $almacenar) {
            try {
                (new VacacionesIntegridadLibroPrueba)->calcular(new LiquidacionPrestacionSocial('vacaciones',NomContrato::find(1),$doc,$almacenar,null,null));
                $this->fail('No debe volver a pagar una historia incompleta');
            } catch (RuntimeException $e) { $this->assertContains('pagos de vacaciones sin libro', $e->getMessage()); }
        }
        $this->assertEquals(1,LibroVacacion::count());
    }

    public function test_anticipo_negativo_no_se_convierte_en_deduccion_de_terminacion()
    {
        $doc=new DocumentoIntegridadLibroPruebaVacaciones(['fecha'=>'2026-12-31','tipo_liquidacion'=>'terminacion_contrato']); $doc->id=603;
        $r=(new VacacionesNegativasIntegridadLibroPrueba)->calcular(new LiquidacionPrestacionSocial('vacaciones',NomContrato::find(1),$doc,1,null,null));
        $this->assertEquals(0,$r[0]['valor_devengo']);
        $this->assertEquals(0,$r[0]['valor_deduccion']);
        $this->assertEquals(0,$r[0]['cantidad_horas']);
        $this->assertEquals(3,$r[0]['tabla_resumen']['dias_anticipados_no_descontados']);
        $this->assertEquals(0,LibroVacacion::where('nom_doc_encabezado_id',603)->count());
    }

    public function test_el_conteo_carga_festivos_una_vez_por_anio_y_cubre_pascua_y_emiliani()
    {
        $calendario = new App\Nomina\Services\CalendarioLaboralColombia;
        foreach (['2026-04-02','2026-04-03','2026-05-18','2026-06-08','2026-06-15','2027-01-11'] as $fecha) {
            $this->assertTrue($calendario->esFestivo($fecha));
        }
        $this->assertFalse($calendario->esFestivo('2027-01-06'));
        DB::enableQueryLog(); DB::flushQueryLog();
        (new App\Nomina\Services\CalculoFechaVacaciones)->calcular(1,'2026-12-21',15,0);
        $queries = array_filter(DB::getQueryLog(), function ($q) { return strpos($q['query'],'nom_dias_festivos') !== false; });
        $this->assertCount(2,$queries);
        DB::disableQueryLog();
    }

    public function test_migracion_es_idempotente_y_rechaza_novedades_duplicadas()
    {
        (new ProtectLibroVacaciones)->up();
        $this->assertEquals(1,LibroVacacion::count());
        $this->setExpectedException(Illuminate\Database\QueryException::class);
        LibroVacacion::create(['nom_contrato_id'=>1,'nom_doc_encabezado_id'=>0,'novedad_tnl_id'=>1]);
    }

    public function test_auditoria_conserva_antes_y_despues_y_participa_del_rollback()
    {
        $cantidad = DB::table('nom_libro_vacaciones_auditoria')->count();
        try {
            App\Nomina\Services\OperacionVacaciones::contrato(1,function () {
                $libro=LibroVacacion::first(); $libro->dias_pagados=20; $libro->save();
                throw new RuntimeException('Fallo posterior');
            });
        } catch (RuntimeException $e) { $this->assertEquals('Fallo posterior',$e->getMessage()); }
        $this->assertEquals(15,LibroVacacion::first()->dias_pagados);
        $this->assertEquals($cantidad,DB::table('nom_libro_vacaciones_auditoria')->count());
        $libro=LibroVacacion::first(); $libro->dias_pagados=16; $libro->save();
        $evento=DB::table('nom_libro_vacaciones_auditoria')->orderBy('id','desc')->first();
        $this->assertEquals(15,json_decode($evento->antes)->dias_pagados);
        $this->assertEquals(16,json_decode($evento->despues)->dias_pagados);
        $this->assertEquals(1,$evento->usuario_id);
    }

    public function test_retiro_inverso_revierte_tiempo_y_pago_sin_perder_periodo_previsto()
    {
        $empleado=new ContratoIntegridadLibroPruebaVacaciones; $empleado->setRawAttributes(NomContrato::find(1)->getAttributes());
        $doc=new DocumentoIntegridadLibroPruebaVacaciones(['fecha'=>'2026-12-31','tipo_liquidacion'=>'nomina_mensual','core_empresa_id'=>1]); $doc->id=601;
        $r=(new VacacionesIntegridadLibroPrueba)->calcular(new LiquidacionPrestacionSocial('vacaciones',$empleado,$doc,1,null,null));
        $pago=NomDocRegistro::create(['nom_doc_encabezado_id'=>601,'fecha'=>'2026-12-31','nom_contrato_id'=>1,
            'nom_concepto_id'=>28,'novedad_tnl_id'=>1,'cantidad_horas'=>$r[0]['cantidad_horas'],'valor_devengo'=>$r[0]['valor_devengo']]);
        $pago->setRelation('encabezado_documento',$doc); $pago->setRelation('contrato',$empleado);
        DB::table('nom_novedades_tnl')->where('id',1)->update(['cantidad_dias_amortizados'=>24,'cantidad_dias_pendientes_amortizar'=>0]);
        $tiempo=NomDocRegistro::create(['nom_doc_encabezado_id'=>602,'fecha'=>'2027-01-31','nom_contrato_id'=>1,
            'nom_concepto_id'=>28,'novedad_tnl_id'=>1,'cantidad_horas'=>104,'valor_devengo'=>0.0001]);
        $tiempo->setRelation('contrato',$empleado);
        (new App\Nomina\ModosLiquidacion\Estrategias\TiempoNoLaborado)->retirar($tiempo);
        (new VacacionesIntegridadLibroPrueba)->retirar($pago);
        $this->assertEquals(0,ProgramacionVacacion::find(1)->cantidad_dias_amortizados);
        $this->assertEquals(0,LibroVacacion::first()->nom_doc_encabezado_id);
        $this->assertEquals(0,LibroVacacion::first()->valor_vacaciones);
        $this->assertEquals('2027-06-30',LibroVacacion::first()->periodo_causado_previsto_hasta);
    }

    public function test_crud_revierte_el_registro_principal_si_falla_el_adicional()
    {
        DB::statement('CREATE TABLE sys_modelos (id INTEGER PRIMARY KEY, name_space TEXT)');
        DB::table('sys_modelos')->insert(['id'=>1,'name_space'=>App\Nomina\ProgramacionVacacion::class]);
        $cantidad = ProgramacionVacacion::count();
        $request = Illuminate\Http\Request::create('/', 'POST', ['url_id_modelo'=>1,'nom_contrato_id'=>1]);
        try { (new CrudVacacionesFalloPrueba)->store($request); $this->fail('Debe revertir también el padre'); }
        catch (RuntimeException $e) { $this->assertEquals('Fallo adicional',$e->getMessage()); }
        $this->assertEquals($cantidad,ProgramacionVacacion::count());
        $this->assertEquals(1,LibroVacacion::count());
    }

    public function test_compensacion_no_procede_sin_aviso_y_acuerdo_escrito()
    {
        foreach ([['2026-12-10','Documento firmado'],['2026-12-01','']] as $datos) {
            try {
                App\Nomina\Services\SoportesVacaciones::validar('2026-12-21',$datos[0],5,$datos[1]);
                $this->fail('El soporte no es válido');
            } catch (InvalidArgumentException $e) { $this->assertNotEmpty($e->getMessage()); }
        }
        App\Nomina\Services\SoportesVacaciones::validar('2026-12-21','2026-12-06',5,'Solicitud y acuerdo firmados');
        $this->assertEquals(0,LibroVacacion::first()->nom_doc_encabezado_id);
    }

    public function test_rechaza_calendario_anterior_y_no_modifica_programacion_ni_libro()
    {
        DB::table('nom_novedades_tnl')->where('id',1)->update(['fecha_final_tnl'=>'2027-01-08']);
        $doc=new DocumentoIntegridadLibroPruebaVacaciones(['fecha'=>'2026-12-31','tipo_liquidacion'=>'nomina_mensual']); $doc->id=601;
        try {
            (new VacacionesIntegridadLibroPrueba)->calcular(new LiquidacionPrestacionSocial('vacaciones',NomContrato::find(1),$doc,1,null,null));
            $this->fail('Debe actualizar el calendario');
        } catch (RuntimeException $e) { $this->assertContains('calendario de la programación',$e->getMessage()); }
        $this->assertEquals(0,LibroVacacion::first()->nom_doc_encabezado_id);
        $this->assertEquals(0,ProgramacionVacacion::find(1)->cantidad_dias_amortizados);
    }

    public function test_programacion_duplicada_no_crea_otro_descanso_ni_otro_libro()
    {
        try {
            App\Nomina\Services\OperacionVacaciones::contrato(1, function () {
                $programacion=ProgramacionVacacion::create(['nom_contrato_id'=>1,'fecha_inicial_tnl'=>'2026-12-21']);
                (new ProgramacionIntegridadLibroPrueba)->store_adicional([
                    'fecha_inicial_tnl'=>'2026-12-21','cantidad_dias_tomados'=>20,'dias_compensados'=>0],$programacion);
            });
            $this->fail('Debe rechazar el descanso duplicado');
        } catch (InvalidArgumentException $e) { $this->assertContains('se solapa',$e->getMessage()); }
        $this->assertEquals(1,LibroVacacion::count());
        $this->assertEquals(1,ProgramacionVacacion::count());
    }

    public function test_configuracion_permite_liquidar_anticipo_sin_soportes_solo_al_desactivarla()
    {
        $libro=LibroVacacion::first(); $libro->soporte_anticipo=''; $libro->save();
        $doc=new DocumentoIntegridadLibroPruebaVacaciones(['fecha'=>'2026-12-31','tipo_liquidacion'=>'nomina_mensual']); $doc->id=601;
        config(['nomina.validar_soportes_vacaciones'=>'1']);
        try {
            (new VacacionesAnticipadasConfiguracionPrueba)->calcular(new LiquidacionPrestacionSocial('vacaciones',NomContrato::find(1),$doc,0,null,null));
            $this->fail('Debe exigir el soporte del anticipo');
        } catch (RuntimeException $e) { $this->assertContains('acuerdo de vacaciones anticipadas',$e->getMessage()); }
        config(['nomina.validar_soportes_vacaciones'=>'0']);
        $libro->fecha_aviso=null; $libro->save();
        $r=(new VacacionesAnticipadasConfiguracionPrueba)->calcular(new LiquidacionPrestacionSocial('vacaciones',NomContrato::find(1),$doc,0,null,null));
        $this->assertEquals(1500000,$r[0]['valor_devengo']);
        $this->assertEquals(0,LibroVacacion::first()->nom_doc_encabezado_id);
        $this->assertEquals(0,ProgramacionVacacion::find(1)->cantidad_dias_amortizados);
    }

    public function test_configuracion_no_hace_opcional_el_aviso_en_programacion_y_la_compensacion()
    {
        config(['nomina.validar_soportes_vacaciones'=>'0']);
        App\Nomina\Services\SoportesVacaciones::validar('2026-12-21',null,5,'');
        $campos=App\Nomina\Services\SoportesVacaciones::campos([]);
        $this->assertEquals(0,$campos[0]['requerido']);
        config(['nomina.validar_soportes_vacaciones'=>'1']);
        $campos=App\Nomina\Services\SoportesVacaciones::campos([]);
        $this->assertEquals(1,$campos[0]['requerido']);
        try {
            App\Nomina\Services\SoportesVacaciones::validar('2026-12-21','2026-12-01',5,'');
            $this->fail('Con Sí debe exigir el acuerdo de compensación');
        } catch (InvalidArgumentException $e) { $this->assertContains('solicitud escrita',$e->getMessage()); }
    }

    public function test_configuracion_ausente_mantiene_validaciones_activas()
    {
        $nomina=config('nomina'); unset($nomina['validar_soportes_vacaciones']); config(['nomina'=>$nomina]);
        $this->assertTrue(App\Nomina\Services\SoportesVacaciones::validacionesHabilitadas());
        $this->setExpectedException(InvalidArgumentException::class,'fecha de aviso');
        App\Nomina\Services\SoportesVacaciones::validar('2026-12-21',null,0,'');
    }

}
class VacacionesIntegridadLibroPrueba extends App\Nomina\ModosLiquidacion\PrestacionesSociales\Vacaciones
{
    // Aislar la base salarial y acumulado para probar persistencia y partición, no su cálculo.
    public function get_dias_pendientes($e,$d,$p){$this->tabla_resumen['dias_pagados_vacaciones']=0;return 15;}
    public function get_valor_base_diaria($e,$f,$t,$p){return 100000;}
    public function get_valor_base_diaria_compensacion($e,$f=null){return 100000;}
    public function periodo($e,$d,$habiles,$compensados=0){$this->historial_vacaciones=collect([]);$this->tabla_resumen['dias_habiles']=$habiles;$this->tabla_resumen['dias_compensados']=$compensados;$this->set_periodo_causacion_vacaciones($e,$d);return $this->tabla_resumen;}
}
class DocumentoIntegridadLibroPruebaVacaciones extends NomDocEncabezado{public function lapso(){return (object)['fecha_inicial'=>date('Y-m-01',strtotime($this->fecha)),'fecha_final'=>date('Y-m-t',strtotime($this->fecha))];}}
class ProgramacionIntegridadLibroPrueba extends ProgramacionVacacion
{
 protected function calcularDatosProgramacion(array $d,$id){return ['fecha_final_tnl'=>'2027-01-15','dias_no_habiles'=>6,'dias_disfrutados'=>20,'cantidad_dias_tnl'=>26,'cantidad_horas_tnl'=>208];}
}

class ContratoIntegridadLibroPruebaVacaciones extends NomContrato { public function salario_x_hora(){return 12500;} }

class VacacionesNegativasIntegridadLibroPrueba extends VacacionesIntegridadLibroPrueba
{
    public function get_dias_pendientes($e,$d,$p) { return -3; }
}

class CrudVacacionesFalloPrueba extends App\Http\Controllers\Sistema\ModeloController
{
    public function __construct() {}
    protected function storeSinTransaccion(Illuminate\Http\Request $request)
    {
        ProgramacionVacacion::create(['nom_contrato_id'=>1,'fecha_inicial_tnl'=>'2027-02-01']);
        throw new RuntimeException('Fallo adicional');
    }
}

class VacacionesAnticipadasConfiguracionPrueba extends VacacionesIntegridadLibroPrueba
{
    public function get_dias_pendientes($e,$d,$p) { parent::get_dias_pendientes($e,$d,$p); return 5; }
}
