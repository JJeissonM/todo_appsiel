<?php

use App\Nomina\Services\CierreSemestralPrima;

class CierreSemestralPrimaTest extends PHPUnit_Framework_TestCase
{
    public function test_cierra_junio_y_diciembre_conservando_pago_y_ajuste_explicito()
    {
        foreach (['2026-06-30', '2026-12-30', '2026-12-31'] as $fecha) {
            $this->assertTrue(CierreSemestralPrima::corresponde($fecha, 'prima_legal'));
            foreach ([[1666667, 2456184, 604091, 789517, 185426], [1582545, 1868218, 282906, 285673, 2767]] as $caso) {
                $cierre = CierreSemestralPrima::calcular($caso[0], $caso[1], $caso[2]);
                $this->assertEquals($caso[1], $cierre['valor_pagado_mes']);
                $this->assertEquals($caso[3], $cierre['valor_consolidado_mes']);
                $this->assertEquals(0, $cierre['valor_acumulado']);
                $this->assertEquals(0, $cierre['dias_acumulados']);
                $this->assertContains('Ajuste de provisión: ' . $caso[4], $cierre['observacion']);
            }
        }
        $this->assertFalse(CierreSemestralPrima::corresponde('2026-07-30', 'prima_legal'));
        $this->assertFalse(CierreSemestralPrima::corresponde('2026-06-30', 'cesantias'));
    }

    public function test_reversion_solo_admite_cierre_semestral_trazable_y_balanceado()
    {
        $fila = (object)array_merge(CierreSemestralPrima::calcular(1000, 900, 100), [
            'fecha_fin_mes' => '2026-06-30', 'tipo_prestacion' => 'prima_legal',
            'valor_acumulado_mes_anterior' => 1000]);
        $this->assertEquals(-100, $fila->valor_consolidado_mes);
        $this->assertTrue(CierreSemestralPrima::es_reversion_valida($fila));
        $fila->valor_pagado_mes = 901;
        $this->assertFalse(CierreSemestralPrima::es_reversion_valida($fila));
        $fila->valor_pagado_mes = 900;
        $fila->fecha_fin_mes = '2026-07-30';
        $this->assertFalse(CierreSemestralPrima::es_reversion_valida($fila));
        $fila->fecha_fin_mes = '2026-06-30';
        $fila->observacion = '';
        $this->assertFalse(CierreSemestralPrima::es_reversion_valida($fila));
    }
}
