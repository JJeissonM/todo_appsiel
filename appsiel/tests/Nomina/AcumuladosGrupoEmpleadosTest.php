<?php

use App\Nomina\NomDocRegistro;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AcumuladosGrupoEmpleadosTest extends TestCase
{
    public function setUp()
    {
        parent::setUp();
        Auth::setUser(new Illuminate\Auth\GenericUser(['id'=>1,'empresa_id'=>1]));
        DB::statement('CREATE TABLE nom_contratos (id INTEGER PRIMARY KEY, grupo_empleado_id INTEGER)');
        DB::statement('CREATE TABLE nom_grupos_empleados (id INTEGER PRIMARY KEY, core_empresa_id INTEGER, descripcion TEXT, estado TEXT)');
        DB::statement('CREATE TABLE nom_doc_registros (id INTEGER PRIMARY KEY, nom_doc_encabezado_id INTEGER, core_tercero_id INTEGER, nom_contrato_id INTEGER, fecha TEXT, core_empresa_id INTEGER, nom_concepto_id INTEGER, cantidad_horas REAL, valor_devengo REAL, valor_deduccion REAL)');
        DB::statement('CREATE TABLE nom_agrupacion_tiene_conceptos (nom_agrupacion_id INTEGER, nom_concepto_id INTEGER)');
        DB::table('nom_contratos')->insert([
            ['id'=>10,'grupo_empleado_id'=>1], ['id'=>20,'grupo_empleado_id'=>2], ['id'=>21,'grupo_empleado_id'=>2],
        ]);
        DB::table('nom_grupos_empleados')->insert([
            ['id'=>1,'core_empresa_id'=>1,'descripcion'=>'Administración','estado'=>'Activo'],
            ['id'=>2,'core_empresa_id'=>1,'descripcion'=>'Docentes','estado'=>'Activo'],
            ['id'=>3,'core_empresa_id'=>2,'descripcion'=>'Otra empresa','estado'=>'Activo'],
        ]);
        // Una persona tiene un contrato administrativo y otro docente.
        $this->movimiento(1, 100, 500, 10, 1, '2026-06-30', 1, 100, 10);
        $this->movimiento(2, 100, 500, 20, 1, '2026-06-30', 1, 200, 20);
        $this->movimiento(3, 101, 501, 21, 1, '2026-07-31', 1, 300, 30);
        $this->movimiento(4, 100, 500, 20, 2, '2026-06-30', 1, 9000, 900);
        $this->movimiento(5, 100, 500, 20, 1, '2026-06-30', 2, 50, 5);
        DB::table('nom_agrupacion_tiene_conceptos')->insert(['nom_agrupacion_id'=>7,'nom_concepto_id'=>1]);
    }

    public function test_filtra_por_grupo_antes_de_sumar_contratos_de_la_misma_persona()
    {
        $todos = NomDocRegistro::listado_acumulados_por_tercero('2026-06-01','2026-06-30',0,0,1);
        $this->assertEquals(300,$todos->first()->valor_devengo);
        $docentes = NomDocRegistro::listado_acumulados_por_tercero('2026-06-01','2026-06-30',0,0,1,2);
        $this->assertCount(1,$docentes);
        $this->assertEquals(20,$docentes->first()->nom_contrato_id);
        $this->assertEquals(200,$docentes->first()->valor_devengo);
        $this->assertEquals(20,$docentes->first()->valor_deduccion);
        $this->assertEquals(8,$docentes->first()->cantidad_horas);
    }

    public function test_por_documento_combina_grupo_tercero_concepto_y_agrupacion()
    {
        $resultado = NomDocRegistro::listado_acumulados_documento_por_tercero(100,7,500,1,2);
        $this->assertCount(1,$resultado);
        $this->assertEquals(200,$resultado->first()->valor_devengo);
        $this->assertCount(0,NomDocRegistro::listado_acumulados_documento_por_tercero(101,0,500,1,2));
        $this->assertCount(0,NomDocRegistro::listado_acumulados_documento_por_tercero(100,0,501,1,2));
        $this->assertCount(0,NomDocRegistro::listado_acumulados_documento_por_tercero(100,0,0,1,999));
    }

    public function test_sin_grupo_conserva_la_consulta_y_el_grupo_respeta_las_fechas()
    {
        $sinFiltro = NomDocRegistro::listado_acumulados_por_tercero('2026-06-01','2026-07-31',0,0,0);
        $grupoCero = NomDocRegistro::listado_acumulados_por_tercero('2026-06-01','2026-07-31',0,0,0,0);
        $this->assertEquals($sinFiltro->toArray(),$grupoCero->toArray());
        $julio = NomDocRegistro::listado_acumulados_por_tercero('2026-07-01','2026-07-31',0,0,1,2);
        $this->assertCount(1,$julio);
        $this->assertEquals(501,$julio->first()->core_tercero_id);
        $this->assertEquals(300,$julio->first()->valor_devengo);
        $this->assertCount(0,NomDocRegistro::listado_acumulados_por_tercero('2026-07-01','2026-07-31',0,0,0,1));
    }

    public function test_formulario_tiene_un_solo_filtro_con_grupos_de_la_empresa()
    {
        $reporte = new App\Sistema\Reporte(['url_form_action'=>'nom_listado_acumulados']);
        $campos = [['name'=>'nom_contrato_id'], ['name'=>'grupo_empleado_id'], ['name'=>'grupo_empleado_id']];
        $controlador = new FormularioAcumuladosGrupoPrueba();
        $resultado = $controlador->campos($reporte,$campos);
        $this->assertCount(2,$resultado);
        $this->assertSame('grupo_empleado_id',$resultado[0]['name']);
        $this->assertSame([''=>'Todos los grupos',1=>'Administración',2=>'Docentes'],$resultado[0]['opciones']);
        $otroReporte = new App\Sistema\Reporte(['url_form_action'=>'otro_reporte']);
        $this->assertEquals($campos,$controlador->campos($otroReporte,$campos));
    }

    private function movimiento($id,$documento,$tercero,$contrato,$empresa,$fecha,$concepto,$devengo,$deduccion)
    {
        DB::table('nom_doc_registros')->insert(['id'=>$id,'nom_doc_encabezado_id'=>$documento,'core_tercero_id'=>$tercero,
            'nom_contrato_id'=>$contrato,'core_empresa_id'=>$empresa,'fecha'=>$fecha,'nom_concepto_id'=>$concepto,
            'cantidad_horas'=>8,'valor_devengo'=>$devengo,'valor_deduccion'=>$deduccion]);
    }
}

class FormularioAcumuladosGrupoPrueba extends App\Http\Controllers\Sistema\ReporteController
{
    public function campos($reporte,$campos) { return $this->configurar_grupo_empleados_acumulados($reporte,$campos); }
}
