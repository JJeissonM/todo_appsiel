<?php

use App\Nomina\NomContrato;
use App\Nomina\ModosLiquidacion\Estrategias\PrestacionSocial;
use App\Nomina\Services\AcumuladoPrimaServicios;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class AcumuladoPrimaVacacionesTest extends TestCase
{
    private $conexionOriginal;
    private $configOriginal;
    private $empleado;

    public function setUp()
    {
        parent::setUp();
        $this->conexionOriginal = config('database.default');
        $this->configOriginal = [
            'nomina.prima_vacaciones_por_disfrute' => config('nomina.prima_vacaciones_por_disfrute'),
            'nomina.concepto_vacaciones_dias_no_habiles' => config('nomina.concepto_vacaciones_dias_no_habiles'),
            'nomina.pagar_prima_completa_docentes' => config('nomina.pagar_prima_completa_docentes'),
        ];
        config(['database.connections.prima_disfrute_testing' => [
            'driver'=>'sqlite','database'=>':memory:','prefix'=>'',
        ], 'database.default'=>'prima_disfrute_testing',
            'nomina.prima_vacaciones_por_disfrute'=>'1', 'nomina.concepto_vacaciones_dias_no_habiles'=>84]);
        DB::purge('prima_disfrute_testing');
        $tablas = [
            'nom_doc_encabezados'=>'fecha TEXT, estado TEXT, tipo_liquidacion TEXT',
            'nom_doc_registros'=>'nom_doc_encabezado_id INTEGER,nom_contrato_id INTEGER,nom_concepto_id INTEGER,novedad_tnl_id INTEGER,fecha TEXT,valor_devengo REAL,valor_deduccion REAL DEFAULT 0,estado TEXT DEFAULT "Activo"',
            'nom_libro_vacaciones'=>'nom_contrato_id INTEGER,nom_doc_encabezado_id INTEGER,novedad_tnl_id INTEGER,periodo_disfrute_vacacion_desde TEXT,periodo_disfrute_vacacion_hasta TEXT,dias_pagados REAL DEFAULT 0,dias_disfrutados REAL,dias_compensados REAL DEFAULT 0,dias_no_habiles REAL',
            'nom_parametros_liquidacion_prestaciones_sociales'=>'concepto_prestacion TEXT,grupo_empleado_id INTEGER,nom_concepto_id INTEGER,sabado_es_dia_habil INTEGER,base_liquidacion TEXT,nom_agrupacion_id INTEGER,cantidad_meses_a_promediar INTEGER,dias_a_liquidar INTEGER',
            'nom_dias_festivos'=>'fecha TEXT',
            'nom_parametros_legales'=>'fecha_inicio TEXT,fecha_fin TEXT,estado TEXT,horas_dia_laboral REAL,horas_laborales REAL',
            'nom_agrupaciones_conceptos'=>'descripcion TEXT',
            'nom_agrupacion_tiene_conceptos'=>'nom_agrupacion_id INTEGER,nom_concepto_id INTEGER',
            'nom_conceptos'=>'forma_parte_basico INTEGER',
            'nom_cambios_salarios'=>'nom_contrato_id INTEGER,fecha_modificacion TEXT,salario_anterior REAL,nuevo_salario REAL',
        ];
        foreach ($tablas as $tabla=>$columnas) {
            DB::statement('CREATE TABLE '.$tabla.' (id INTEGER PRIMARY KEY AUTOINCREMENT,'.$columnas.')');
        }
        DB::table('nom_parametros_liquidacion_prestaciones_sociales')->insert([
            'concepto_prestacion'=>'vacaciones','grupo_empleado_id'=>1,'nom_concepto_id'=>66,'sabado_es_dia_habil'=>0,
        ]);
        DB::table('nom_agrupaciones_conceptos')->insert(['id'=>4,'descripcion'=>'PRIMA']);
        foreach ([1=>1,57=>0,66=>1,84=>0] as $id=>$basico) {
            DB::table('nom_conceptos')->insert(['id'=>$id,'forma_parte_basico'=>$basico]);
            DB::table('nom_agrupacion_tiene_conceptos')->insert(['nom_agrupacion_id'=>4,'nom_concepto_id'=>$id]);
        }
        $this->empleado = new NomContrato(['grupo_empleado_id'=>1,'sueldo'=>1750905,
            'fecha_ingreso'=>'2026-02-01','contrato_hasta'=>'2027-11-30','tipo_cotizante'=>'01','estado'=>'Activo']);
        $this->empleado->id=47;
        for ($mes=7;$mes<=11;$mes++) {
            $doc=$this->documento(sprintf('2026-%02d-30',$mes));
            $this->registro($doc,1,1750905);
            $this->registro($doc,57,249095);
        }
        $doc=$this->documento('2026-12-30');
        $this->registro($doc,1,1167270);
        $this->registro($doc,57,166063);
        $this->registro($doc,66,875453,1);
        $this->registro($doc,84,525272,1);
        DB::table('nom_libro_vacaciones')->insert([
            'nom_contrato_id'=>47,'nom_doc_encabezado_id'=>$doc,'novedad_tnl_id'=>1,
            'periodo_disfrute_vacacion_desde'=>'2026-12-21','periodo_disfrute_vacacion_hasta'=>'2027-01-13',
            'dias_disfrutados'=>15,'dias_compensados'=>0,'dias_no_habiles'=>9,
        ]);
    }

    public function tearDown()
    {
        DB::purge('prima_disfrute_testing');
        config(['database.default'=>$this->conexionOriginal]);
        config($this->configOriginal);
        parent::tearDown();
    }

    public function test_prima_de_karoll_no_incluye_enero_ni_un_dia_salarial_adicional_por_el_31()
    {
        $base=$this->base('2026-07-01','2026-12-30');
        $this->assertEquals(11916968.4,$base,'',0.01);
        $this->assertEquals(993081,round($base/12));
        $this->assertEquals($base,$this->base('2026-07-01','2026-12-31'),'',0.001);
    }

    public function test_enero_recupera_el_anticipo_de_diciembre_y_no_duplica_la_amortizacion()
    {
        $doc=$this->documento('2027-01-30');
        $this->registro($doc,66,0.0001,1);
        $this->assertEquals(758726.0666667,$this->base('2027-01-01','2027-06-30'),'',0.01);
        $this->assertEquals(350181.3333333,
            (new AcumuladoPrimaServicios)->calcular($this->empleado,[84],'2027-01-01','2027-01-30'),'',0.01);
    }

    public function test_configuracion_no_conserva_la_base_anterior_y_por_defecto_se_corrige()
    {
        config(['nomina.prima_vacaciones_por_disfrute'=>'0']);
        $this->assertEquals(12734058,$this->base('2026-07-01','2026-12-30'));
        config(['nomina.prima_vacaciones_por_disfrute'=>null]);
        $this->assertEquals(993081,round($this->base('2026-07-01','2026-12-30')/12));
    }

    public function test_sueldo_mas_promedios_no_suma_otra_vez_las_vacaciones_no_habiles()
    {
        $this->assertEquals(1411538,PrestacionSocial::get_valor_acumulado_para_prima(
            $this->empleado,4,'2026-07-01','2026-12-30',true));
    }

    public function test_no_usa_pagos_anulados_ni_documentos_de_otros_contratos()
    {
        DB::table('nom_doc_encabezados')->where('fecha','2026-12-30')->update(['estado'=>'Anulado']);
        $this->assertEquals(10000000,$this->base('2026-07-01','2026-12-30'));
        $this->assertEquals(0,$this->base('2027-01-01','2027-06-30'));
    }

    public function test_excluye_vacaciones_compensadas_al_terminar_el_contrato()
    {
        $doc=$this->documento('2027-02-28','terminacion_contrato');
        $this->registro($doc,66,1500000);
        $this->registro($doc,84,200000);
        $this->assertEquals(0,$this->base('2027-02-01','2027-02-28'));
    }

    public function test_exige_soporte_para_un_pago_de_vacaciones_sin_libro()
    {
        DB::table('nom_libro_vacaciones')->delete();
        $this->setExpectedException(RuntimeException::class,'complete el libro');
        $this->base('2026-07-01','2026-12-30');
    }

    public function test_no_incluye_pagos_registrados_despues_del_corte()
    {
        DB::table('nom_doc_registros')->whereIn('nom_concepto_id',[66,84])->update(['fecha'=>'2027-02-01']);
        $this->assertEquals(0,$this->base('2027-01-01','2027-01-30'));
    }

    public function test_respeta_los_pagos_mixtos_y_excluye_la_compensacion_a_otra_base_diaria()
    {
        $doc=$this->documento('2027-03-30');
        DB::table('nom_libro_vacaciones')->insert([
            'nom_contrato_id'=>47,'nom_doc_encabezado_id'=>$doc,'novedad_tnl_id'=>2,
            'periodo_disfrute_vacacion_desde'=>'2027-03-01','periodo_disfrute_vacacion_hasta'=>'2027-03-05',
            'dias_disfrutados'=>5,'dias_compensados'=>5,'dias_no_habiles'=>0,
        ]);
        // Cinco días disfrutados a $50.000, más cinco compensados al salario histórico / 30.
        $this->registro($doc,66,250000+round(1750905/30*5),2);
        $this->assertEquals(250000,$this->base('2027-03-01','2027-03-30'),'',0.01);
    }

    public function test_febrero_completo_reconoce_30_dias_y_conserva_los_signos()
    {
        $doc=$this->documento('2027-02-28');
        DB::table('nom_libro_vacaciones')->insert([
            'nom_contrato_id'=>47,'nom_doc_encabezado_id'=>$doc,'novedad_tnl_id'=>2,
            'periodo_disfrute_vacacion_desde'=>'2027-02-01','periodo_disfrute_vacacion_hasta'=>'2027-02-28',
            'dias_disfrutados'=>20,'dias_compensados'=>0,'dias_no_habiles'=>8,
        ]);
        $this->registro($doc,66,-2000000,2);
        $this->registro($doc,84,-800000,2);
        $this->assertEquals(-3000000,$this->base('2027-02-01','2027-02-28'));
    }

    public function test_no_cruza_pagos_de_otro_contrato_con_el_libro_de_karoll()
    {
        DB::table('nom_doc_registros')->whereIn('nom_concepto_id',[66,84])->update(['nom_contrato_id'=>99]);
        $this->assertEquals(11333333,$this->base('2026-07-01','2026-12-30'));
        $this->assertEquals(0,$this->base('2027-01-01','2027-06-30'));
    }

    public function test_no_acepta_un_calendario_que_no_coincida_con_los_dias_pagados()
    {
        DB::table('nom_libro_vacaciones')->update(['dias_no_habiles'=>8]);
        $this->setExpectedException(RuntimeException::class,'no coinciden con su calendario');
        $this->base('2026-07-01','2026-12-30');
    }

    public function test_liquidacion_completa_usa_el_nuevo_promedio_sin_modificar_los_pagos()
    {
        DB::table('nom_parametros_liquidacion_prestaciones_sociales')->insert([
            'concepto_prestacion'=>'prima_legal','grupo_empleado_id'=>1,'nom_concepto_id'=>67,
            'base_liquidacion'=>'promedio_agrupacion','nom_agrupacion_id'=>4,
            'cantidad_meses_a_promediar'=>6,'dias_a_liquidar'=>15,
        ]);
        DB::table('nom_parametros_legales')->insert([
            'fecha_inicio'=>'2026-01-01','fecha_fin'=>'2026-12-31','estado'=>'Activo',
            'horas_dia_laboral'=>7,'horas_laborales'=>210,
        ]);
        $doc=App\Nomina\NomDocEncabezado::where('fecha','2026-12-30')->first();
        $antes=DB::table('nom_doc_registros')->get();
        $liquidacion = new App\Nomina\ModosLiquidacion\LiquidacionPrestacionSocial(
            'prima_legal',$this->empleado,$doc,0,'2026-12-30','2026-12-30');
        $estrategia=new App\Nomina\ModosLiquidacion\PrestacionesSociales\PrimaServicios;
        $resultado=$estrategia->calcular($liquidacion);
        $this->assertEquals(993081,round($resultado[0]['valor_devengo']));
        $this->assertEquals(180,$resultado[0]['tabla_resumen']['dias_totales_laborados']);
        $this->assertEquals($antes,DB::table('nom_doc_registros')->get());
        // También los docentes tipo 22 deben usar el promedio semestral imputado.
        $this->empleado->tipo_cotizante='22';
        config(['nomina.pagar_prima_completa_docentes'=>'0']);
        $this->assertEquals(993081,round($estrategia->calcular($liquidacion)[0]['valor_devengo']));
    }

    private function base($desde,$hasta)
    {
        return PrestacionSocial::get_valor_acumulado_para_prima($this->empleado,4,$desde,$hasta);
    }

    private function documento($fecha,$tipo='normal')
    {
        return DB::table('nom_doc_encabezados')->insertGetId(['fecha'=>$fecha,'estado'=>'Activo','tipo_liquidacion'=>$tipo]);
    }

    private function registro($doc,$concepto,$valor,$novedad=null)
    {
        DB::table('nom_doc_registros')->insert([
            'nom_doc_encabezado_id'=>$doc,'nom_contrato_id'=>47,'nom_concepto_id'=>$concepto,
            'fecha'=>DB::table('nom_doc_encabezados')->where('id',$doc)->value('fecha'),
            'valor_devengo'=>$valor,'novedad_tnl_id'=>$novedad,
        ]);
    }
}
