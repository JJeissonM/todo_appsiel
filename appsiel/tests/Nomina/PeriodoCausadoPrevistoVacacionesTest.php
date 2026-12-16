<?php

use App\Nomina\LibroVacacion;
use App\Nomina\ProgramacionVacacion;
use Illuminate\Support\Facades\DB;

class PeriodoCausadoPrevistoVacacionesTest extends TestCase
{
    public function setUp()
    {
        parent::setUp();
        DB::statement('CREATE TABLE nom_libro_vacaciones (id INTEGER PRIMARY KEY AUTOINCREMENT, nom_contrato_id INTEGER, nom_doc_encabezado_id INTEGER DEFAULT 0, novedad_tnl_id INTEGER, periodo_pagado_desde TEXT, periodo_pagado_hasta TEXT, periodo_causado_previsto_desde TEXT, periodo_causado_previsto_hasta TEXT, periodo_disfrute_vacacion_desde TEXT, periodo_disfrute_vacacion_hasta TEXT, dias_pagados REAL DEFAULT 0, dias_compensados REAL DEFAULT 0, dias_disfrutados REAL DEFAULT 0, dias_no_habiles REAL DEFAULT 0, valor_vacaciones REAL DEFAULT 0, created_at TEXT, updated_at TEXT)');
    }

    public function test_periodo_explicitamente_previsto_reemplaza_ambas_fechas_sin_simular_pagos()
    {
        foreach ([['2026-08-17','2027-06-03'], ['2025-08-15','2026-06-03'], ['2026-04-15','2027-04-14']] as $periodo) {
            $libro = new LibroVacacion(['periodo_causado_previsto_desde'=>$periodo[0], 'periodo_causado_previsto_hasta'=>$periodo[1], 'dias_pagados'=>0, 'valor_vacaciones'=>0]);
            $resultado = (new VacacionesConPeriodoPrevistoPrueba)->aplicar($libro);
            $this->assertEquals($periodo[0], $resultado['periodo_pagado_desde']);
            $this->assertEquals($periodo[1], $resultado['periodo_pagado_hasta']);
            $this->assertEquals(0, $libro->dias_pagados);
            $this->assertEquals(0, $libro->valor_vacaciones);
        }
        $normal = (new VacacionesConPeriodoPrevistoPrueba)->aplicar(new LibroVacacion);
        $this->assertEquals('2026-01-01', $normal['periodo_pagado_desde']);
        $this->assertEquals('2026-12-31', $normal['periodo_pagado_hasta']);
    }

    public function test_rechaza_referencias_incompletas_invalidas_e_invertidas()
    {
        foreach ([['2026-08-01',null], ['2026-02-30','2027-01-01'], ['2027-01-01','2026-01-01']] as $periodo) {
            try {
                (new VacacionesConPeriodoPrevistoPrueba)->aplicar(new LibroVacacion([
                    'periodo_causado_previsto_desde'=>$periodo[0], 'periodo_causado_previsto_hasta'=>$periodo[1]]));
                $this->fail('Debe rechazar el período inválido');
            } catch (InvalidArgumentException $error) { $this->assertContains('período causado previsto', $error->getMessage()); }
        }
    }

    public function test_programacion_reutiliza_referencia_sin_duplicar_el_libro()
    {
        DB::statement('CREATE TABLE nom_contratos (id INTEGER PRIMARY KEY, grupo_empleado_id INTEGER)');
        DB::statement('CREATE TABLE nom_parametros_liquidacion_prestaciones_sociales (id INTEGER PRIMARY KEY, grupo_empleado_id INTEGER, concepto_prestacion TEXT, nom_concepto_id INTEGER)');
        DB::statement('CREATE TABLE nom_conceptos (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE nom_novedades_tnl (id INTEGER PRIMARY KEY, nom_contrato_id INTEGER, tipo_novedad_tnl TEXT, fecha_inicial_tnl TEXT, fecha_final_tnl TEXT, cantidad_dias_tnl REAL, cantidad_horas_tnl REAL, cantidad_dias_pendientes_amortizar REAL, nom_concepto_id INTEGER, estado TEXT, created_at TEXT, updated_at TEXT)');
        DB::table('nom_contratos')->insert(['id'=>1,'grupo_empleado_id'=>1]);
        DB::table('nom_parametros_liquidacion_prestaciones_sociales')->insert(['id'=>1,'grupo_empleado_id'=>1,'concepto_prestacion'=>'vacaciones','nom_concepto_id'=>28]);
        DB::table('nom_conceptos')->insert(['id'=>28]);
        $libro = LibroVacacion::create(['nom_contrato_id'=>1,'nom_doc_encabezado_id'=>0,
            'periodo_causado_previsto_desde'=>'2026-08-08','periodo_causado_previsto_hasta'=>'2027-08-07',
            'periodo_pagado_desde'=>'0000-00-00','periodo_pagado_hasta'=>'0000-00-00',
            'periodo_disfrute_vacacion_desde'=>'2026-12-21','periodo_disfrute_vacacion_hasta'=>'2027-01-08']);
        $this->assertNull(LibroVacacion::reserva_para_programacion(2,'2026-12-21'));
        $this->assertNull(LibroVacacion::reserva_para_programacion(1,'2027-02-01'));
        $programacion = new ProgramacionConPeriodoPrevistoPrueba(['nom_contrato_id'=>1]);
        $programacion->save();
        $programacion->store_adicional(['fecha_inicial_tnl'=>'2026-12-21','cantidad_dias_tomados'=>15,'dias_compensados'=>0],$programacion);
        $this->assertEquals(1, LibroVacacion::count());
        $libro = $libro->fresh();
        $this->assertEquals($programacion->id,$libro->novedad_tnl_id);
        $this->assertEquals('2026-08-08',$libro->periodo_causado_previsto_desde);
        $this->assertEquals('2027-08-07',$libro->periodo_causado_previsto_hasta);
        $this->assertEquals('0000-00-00',$libro->periodo_pagado_hasta);
        $this->assertEquals(0,$libro->nom_doc_encabezado_id);
        $this->assertNull(LibroVacacion::reserva_para_programacion(1,'2026-12-21'));
    }
}

class VacacionesConPeriodoPrevistoPrueba extends App\Nomina\ModosLiquidacion\PrestacionesSociales\Vacaciones
{
    public function aplicar($libro)
    {
        $this->tabla_resumen=['periodo_pagado_desde'=>'2026-01-01','periodo_pagado_hasta'=>'2026-12-31'];
        $this->aplicar_periodo_causado_previsto($libro);
        return $this->tabla_resumen;
    }
}
class ProgramacionConPeriodoPrevistoPrueba extends ProgramacionVacacion
{
    protected function calcularDatosProgramacion(array $datos, $contratoId)
    {
        return ['fecha_final_tnl'=>'2027-01-08','dias_no_habiles'=>4,'dias_disfrutados'=>15,'cantidad_dias_tnl'=>19,'cantidad_horas_tnl'=>152];
    }
}
