<?php

use App\Inventarios\Services\PhysicalBalancePresentation;

class PhysicalBalancePresentationTest extends TestCase
{
    public function test_oculta_ceros_pero_no_motivos_compensados_y_distingue_siglas()
    {
        $balance = [
            'motivos_entradas' => [
                (object)['id' => 1, 'descripcion' => 'Entrada almacén'],
                (object)['id' => 2, 'descripcion' => 'Entrada ajuste'],
                (object)['id' => 3, 'descripcion' => 'Sin cantidades'],
            ],
            'motivos_salidas' => [],
            'items' => [
                (object)['entradas_por_motivo' => [1 => 5, 2 => 0.001, 3 => 0]],
                (object)['entradas_por_motivo' => [1 => -5, 2 => 0, 3 => 0]],
            ],
        ];
        $result = PhysicalBalancePresentation::prepare($balance);
        $this->assertCount(2, $result['columns']);
        $this->assertSame('EA', $result['columns'][0]->sigla);
        $this->assertSame('EA2', $result['columns'][1]->sigla);
        $this->assertSame(1, $result['columns'][0]->id);
    }

    public function test_muchos_motivos_se_dividen_sin_perder_columnas()
    {
        $reasons = [];
        $values = [];
        for ($id = 1; $id <= 25; $id++) {
            $reasons[] = (object)['id' => $id, 'descripcion' => 'Motivo ' . $id];
            $values[$id] = -$id;
        }
        $result = PhysicalBalancePresentation::prepare([
            'motivos_entradas' => [], 'motivos_salidas' => $reasons,
            'items' => [(object)['salidas_por_motivo' => $values]],
        ]);
        $this->assertCount(25, $result['columns']);
        $this->assertCount(4, $result['blocks']);
        $this->assertCount(8, $result['blocks'][0]);
        $this->assertCount(1, $result['blocks'][3]);
        $this->assertSame(25, $result['blocks'][3][0]->id);
    }
}
