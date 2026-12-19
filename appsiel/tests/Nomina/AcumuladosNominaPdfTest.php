<?php

use App\Nomina\Services\AcumuladosNominaPdfService;
use Illuminate\Support\Facades\Auth;

class AcumuladosNominaPdfTest extends TestCase
{
    private $vistas;

    public function setUp()
    {
        parent::setUp();
        $this->vistas=sys_get_temp_dir().'/acumulados-pdf-'.uniqid();
        mkdir($this->vistas,0700);
        config(['view.compiled'=>$this->vistas]);
        // El compilador puede estar resuelto desde el arranque de Laravel.
        // Reiniciarlo impide que las pruebas escriban como root en la caché de Apache.
        (new Illuminate\View\ViewServiceProvider($this->app))
            ->registerBladeEngine($this->app['view.engine.resolver']);
        Auth::setUser(new Illuminate\Auth\GenericUser(['id'=>5,'empresa_id'=>1]));
    }

    public function tearDown()
    {
        foreach (glob($this->vistas.'/*') as $archivo) { unlink($archivo); }
        rmdir($this->vistas);
        parent::tearDown();
    }

    public function test_distribuye_todos_los_conceptos_sin_perder_totales_y_respeta_la_orientacion()
    {
        $servicio=new AcumuladosNominaPdfService;
        $datos=$servicio->preparar($this->datos(14));
        $vertical=$servicio->distribuir($datos,'letter','Portrait');
        $horizontal=$servicio->distribuir($datos,'letter','Landscape');
        $this->assertGreaterThan(count($horizontal['bloques']),count($vertical['bloques']));
        $ids=[];
        foreach ($vertical['bloques'] as $bloque) {
            foreach ($bloque as $columna) { $ids[]=$columna['id']; }
            $this->assertGreaterThanOrEqual(74,($vertical['ancho']-array_sum($vertical['identidad']))/count($bloque));
        }
        $this->assertCount(17,$ids);
        $this->assertCount(17,array_unique($ids));
        $this->assertEquals(['devengos','deducciones','neto'],array_slice($ids,-3));
        $this->assertEquals(14000000,$datos['totales']['neto']['devengo']);
        $this->assertEquals(280000,$datos['totales']['neto']['deduccion']);
    }

    public function test_renderiza_pdf_real_con_carta_vertical_y_horizontal()
    {
        $servicio=new AcumuladosNominaPdfService;
        $datos=$servicio->preparar($this->datos(14));
        foreach (['Portrait','Landscape'] as $orientacion) {
            $pdf=$servicio->generar($datos,'letter',$orientacion);
            $this->assertSame('%PDF',substr($pdf,0,4));
            $this->assertGreaterThan(5000,strlen($pdf));
            if (getenv('ACUMULADOS_PDF_PREVIEW_DIR')) {
                file_put_contents(getenv('ACUMULADOS_PDF_PREVIEW_DIR').'/acumulados-'.$orientacion.'.pdf',$pdf);
            }
        }
    }

    public function test_presenta_negativos_sin_separar_el_signo_y_escapa_los_nombres()
    {
        $servicio=new AcumuladosNominaPdfService;
        $datos=$servicio->preparar($this->datos(2));
        $reporte=$servicio->distribuir($datos,'letter','Portrait');
        $html=view('nomina.reportes.listado_acumulados_pdf',$reporte)->render();
        $ruta=view('nomina.reportes.listado_acumulados_pdf')->getPath();
        $compilada=$this->app['blade.compiler']->getCompiledPath($ruta);
        $this->assertSame($this->vistas,dirname($compilada));
        $this->assertFileExists($compilada);
        $this->assertContains('-20.000',$html);
        $this->assertContains('ANA &lt;PRUEBA&gt;',$html);
        $this->assertContains('ADMINISTRACIÓN',html_entity_decode($html,ENT_QUOTES,'UTF-8'));
        $this->assertContains('EMPLEADO CON NOMBRE LARGO',$html);
        $this->assertNotContains('table-responsive',$html);
        $this->assertContains('white-space: nowrap',$html);
    }

    public function test_resumen_sin_empleados_es_vertical_y_soporta_los_tres_modos()
    {
        $servicio=new AcumuladosNominaPdfService;
        foreach (['solo_valores','valores_y_cantidades','solo_cantidades'] as $modo) {
            $entrada=$this->datos(20);
            $entrada['detalla_empleados']=0;
            $entrada['valores_a_mostrar']=$modo;
            $datos=$servicio->distribuir($servicio->preparar($entrada),'a4','Portrait');
            $html=view('nomina.reportes.listado_acumulados_pdf',$datos)->render();
            $this->assertContains('Concepto 20',$html);
            $this->assertContains('Total general',$html);
            $this->assertNotContains('Detalle por empleado',$html);
            $this->assertSame('%PDF',substr($servicio->generar($datos,'a4','Portrait'),0,4));
        }
    }

    public function test_reporte_vacio_y_cache_separado_por_usuario_y_empresa()
    {
        $servicio=new AcumuladosNominaPdfService;
        $entrada=$this->datos(0);
        $entrada['empleados']=collect();
        $datos=$servicio->distribuir($servicio->preparar($entrada),'letter','Portrait');
        $this->assertContains('No hay movimientos',view('nomina.reportes.listado_acumulados_pdf',$datos)->render());
        $clave=AcumuladosNominaPdfService::cacheKey(38);
        Auth::setUser(new Illuminate\Auth\GenericUser(['id'=>6,'empresa_id'=>1]));
        $this->assertNotEquals($clave,AcumuladosNominaPdfService::cacheKey(38));
        Auth::setUser(new Illuminate\Auth\GenericUser(['id'=>5,'empresa_id'=>2]));
        $this->assertNotEquals($clave,AcumuladosNominaPdfService::cacheKey(38));
    }

    public function test_pagina_listados_largos_con_grupos_y_valores_y_cantidades()
    {
        $entrada=$this->datos(8);
        $entrada['grupo_empleado']=null;
        $entrada['valores_a_mostrar']='valores_y_cantidades';
        $empleados=[];
        for ($i=1;$i<=45;$i++) {
            $empleado=clone $entrada['empleados']->first();
            $empleado->tercero=clone $empleado->tercero;
            $empleado->tercero->descripcion='EMPLEADO DE PRUEBA '.sprintf('%03d',$i);
            $empleados[]=$empleado;
        }
        $entrada['empleados']=collect($empleados);
        $servicio=new AcumuladosNominaPdfService;
        $datos=$servicio->distribuir($servicio->preparar($entrada),'folio','Portrait');
        $this->assertCount(3,$datos['identidad']);
        $html=view('nomina.reportes.listado_acumulados_pdf',$datos)->render();
        $this->assertContains('220,00 h',$html);
        $pdf=$servicio->generar($datos,'folio','Portrait');
        $this->assertSame('%PDF',substr($pdf,0,4));
        if (getenv('ACUMULADOS_PDF_PREVIEW_DIR')) {
            file_put_contents(getenv('ACUMULADOS_PDF_PREVIEW_DIR').'/acumulados-largo.pdf',$pdf);
        }
    }

    private function datos($cantidad)
    {
        $conceptos=[];$movimientos=[];
        for ($i=1;$i<=$cantidad;$i++) {
            $conceptos[]=(object)['id'=>$i,'abreviatura'=>'C'.$i,'descripcion'=>'Concepto '.$i];
            foreach ([1,2] as $tercero) {
                $movimientos[]=(object)['core_tercero_id'=>$tercero,'nom_concepto_id'=>$i,
                    'valor_devengo'=>$i%2 ? 1000000 : 0,'valor_deduccion'=>$i%2 ? 0 : 20000,'cantidad_horas'=>220];
            }
        }
        $empleados=[];
        foreach ([1,2] as $id) {
            $empleados[]=(object)['core_tercero_id'=>$id,
                'tercero'=>(object)['numero_identificacion'=>'106558010'.$id,
                    'descripcion'=>$id===1 ? 'ANA <PRUEBA>' : 'EMPLEADO CON NOMBRE LARGO Y VARIOS APELLIDOS'],
                'grupo_empleado'=>(object)['descripcion'=>'ADMINISTRACIÓN'],
                'cargo'=>(object)['descripcion'=>'JEFE ADMINISTRATIVO Y CONTABLE']];
        }
        return ['empresa'=>'EMPRESA DE PRUEBA','grupo_empleado'=>(object)['descripcion'=>'ADMINISTRACIÓN'],
            'agrupacion'=>null,'fecha_desde'=>'2025-01-01','fecha_hasta'=>'2025-12-30',
            'documento_nomina'=>null,'detalla_empleados'=>1,'valores_a_mostrar'=>'solo_valores',
            'conceptos'=>collect($conceptos),'movimientos'=>collect($movimientos),'empleados'=>collect($empleados)];
    }
}
