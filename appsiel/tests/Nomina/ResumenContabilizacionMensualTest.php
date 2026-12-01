<?php

use Illuminate\Support\Facades\View;

class ResumenContabilizacionMensualTest extends TestCase
{
    protected $directorioVistas;

    public function setUp()
    {
        parent::setUp();
        $this->directorioVistas = sys_get_temp_dir() . '/appsiel-resumen-mensual-' . uniqid();
        mkdir($this->directorioVistas, 0700);
        config(['view.compiled' => $this->directorioVistas]);
        $this->app->register('Collective\Html\HtmlServiceProvider');
        if (!class_exists('Form', false)) { class_alias('Collective\Html\FormFacade', 'Form'); }
        Form::macro('NombreMes', function ($mes) { return 'Junio'; });
    }

    public function tearDown()
    {
        foreach (glob($this->directorioVistas . '/*') as $archivo) { unlink($archivo); }
        rmdir($this->directorioVistas);
        parent::tearDown();
    }

    public function test_ambas_pantallas_resumen_antes_del_detalle_y_totales_coinciden_con_reversiones()
    {
        // Dos empleados y cuentas distintas de un mismo concepto se agrupan juntos.
        // Una reversión conserva débito/crédito reales, sin restar partidas del resumen.
        $lineas = [
            $this->linea('Prima de servicios', 2000, 0), $this->linea('Prima de servicios', 0, 2000),
            $this->linea('Prima de servicios', 0, 1000), $this->linea('Prima de servicios', 1000, 0),
            $this->linea('Aporte EPS', 500, 0), $this->linea('Aporte EPS', 0, 500),
            $this->linea('Aporte EPS', 1500, 0), $this->linea('Aporte EPS', 0, 1500)
        ];
        foreach (['provision', 'pila'] as $proceso) {
            $html = $this->resultado($proceso, $lineas);
            $xpath = $this->xpath($html);
            $tabla = '//table[contains(@class,"resumen-contabilizacion-mensual")]';
            $this->assertEquals(2, $xpath->query($tabla . '/tbody/tr')->length);
            $this->assertEquals('$3.000', trim($xpath->query($tabla . '/tbody/tr[1]/td[2]')->item(0)->textContent));
            $this->assertEquals('$3.000', trim($xpath->query($tabla . '/tbody/tr[1]/td[3]')->item(0)->textContent));
            $this->assertEquals('$2.000', trim($xpath->query($tabla . '/tbody/tr[2]/td[2]')->item(0)->textContent));
            $this->assertEquals('$5.000', trim($xpath->query($tabla . '/tfoot/tr/th[2]')->item(0)->textContent));
            $this->assertEquals('$5.000', trim($xpath->query($tabla . '/tfoot/tr/th[3]')->item(0)->textContent));
            $detalle = $xpath->query($tabla . '/following::table[1]')->item(0);
            $this->assertNotNull($detalle);
            $this->assertEquals(8, $xpath->query('./tbody/tr', $detalle)->length);
            $this->assertContains('$5.000', $xpath->query('./tfoot', $detalle)->item(0)->textContent);
            $this->assertContains($proceso === 'pila' ? 'Resumen por tipo de aporte' : 'Resumen por prestación', html_entity_decode($html, ENT_QUOTES, 'UTF-8'));
        }
    }

    public function test_resumen_no_oculta_importes_con_error_y_admite_lote_vacio()
    {
        foreach (['provision', 'pila'] as $proceso) {
            $html = $this->resultado($proceso, [$this->linea('Vacaciones <sin cuenta>', 900, 0, 1)]);
            $xpath = $this->xpath($html);
            $tabla = '//table[contains(@class,"resumen-contabilizacion-mensual")]';
            $this->assertEquals(1, $xpath->query($tabla . '/tbody/tr[@class="danger"]')->length);
            $this->assertEquals('$900', trim($xpath->query($tabla . '/tfoot/tr/th[2]')->item(0)->textContent));
            $this->assertEquals('1', trim($xpath->query($tabla . '/tfoot/tr/th[4]')->item(0)->textContent));
            $this->assertContains('Vacaciones &lt;sin cuenta&gt;', $html);
            $this->assertContains('El resumen incluye las líneas con error', $html);
            $vacio = $this->resultado($proceso, []);
            $this->assertContains('No hay registros para resumir.', $vacio);
            $this->assertNotContains('Líneas con error', $vacio);
        }
    }

    protected function linea($concepto, $debito, $credito, $error = 0)
    {
        return (object)['concepto' => $concepto, 'valor_debito' => $debito, 'valor_credito' => $credito,
            'error' => $error, 'tipo_causacion' => 'causacion', 'cuenta_contable' => 'Cuenta de prueba',
            'tercero_movimiento' => 'Empleado de prueba', 'observacion' => '',
            'valor_pila' => 0, 'detalle_calculo_contable' => ''];
    }

    protected function resultado($proceso, array $lineas)
    {
        return View::make('nomina.procesos.incluir.resultado_contabilizacion_' . $proceso, [
            'lineas_tabla' => $lineas, 'contabilizado' => false,
            'encabezado_doc' => (object)['fecha' => '2026-06-30', 'consecutivo' => 0, 'descripcion' => '',
                'tipo_documento_app' => (object)['prefijo' => 'NI']]
        ])->render();
    }

    protected function xpath($html)
    {
        $doc = new DOMDocument;
        @$doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        return new DOMXPath($doc);
    }
}
