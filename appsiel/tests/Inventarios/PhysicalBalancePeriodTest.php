<?php

use App\Inventarios\Services\PhysicalBalancePeriod;
use App\Inventarios\InvMovimiento;

class PhysicalBalancePeriodTest extends TestCase
{
    public function test_sin_turno_usa_fecha_del_documento_aunque_configuracion_horaria_este_activa()
    {
        config(['inventarios.usar_inventario_fisico_por_horas' => 1]);
        $document = (object)['turno_operativo_id' => null, 'core_empresa_id' => 1];
        $this->assertNull(PhysicalBalancePeriod::range($document, null));
        $query = InvMovimiento::query();
        PhysicalBalancePeriod::during($query, '2026-10-04', null, [55]);
        $this->assertSame(['2026-10-04', 55], $query->getBindings());
        $this->assertNotContains('created_at', $query->toSql());
        $this->assertContains('or `inv_movimientos`.`inv_doc_encabezado_id` in (?)', $query->toSql());
    }

    public function test_turno_nocturno_conserva_fechas_reales_aunque_configuracion_horaria_este_apagada()
    {
        config(['inventarios.usar_inventario_fisico_por_horas' => 0]);
        $document = (object)['turno_operativo_id' => 7, 'core_empresa_id' => 1];
        $shift = (object)['id' => 7, 'core_empresa_id' => 1,
            'abierto_en' => '2026-10-04 22:00:00', 'cerrado_en' => '2026-10-05 06:00:00'];
        $range = PhysicalBalancePeriod::range($document, $shift);
        $this->assertSame('2026-10-05', $range['closing_date']);
        $initial = InvMovimiento::query();
        PhysicalBalancePeriod::before($initial, '2026-10-04', $range);
        $this->assertSame(['2026-10-04 22:00:00'], $initial->getBindings());
        $this->assertContains(' < ?', $initial->toSql());
        $period = InvMovimiento::query();
        PhysicalBalancePeriod::during($period, '2026-10-04', $range, []);
        $this->assertSame(['2026-10-04 22:00:00', '2026-10-05 06:00:00'], $period->getBindings());
        $this->assertContains(' BETWEEN ? AND ?', $period->toSql());
    }

    public function test_turno_invalido_no_se_convierte_silenciosamente_en_balance_diario()
    {
        $document = (object)['turno_operativo_id' => 7, 'core_empresa_id' => 1];
        $cases = [null,
            (object)['id' => 7, 'core_empresa_id' => 1, 'abierto_en' => '2026-10-04 22:00:00', 'cerrado_en' => null],
            (object)['id' => 7, 'core_empresa_id' => 2, 'abierto_en' => '2026-10-04 22:00:00', 'cerrado_en' => '2026-10-05 06:00:00'],
            (object)['id' => 7, 'core_empresa_id' => 1, 'abierto_en' => '2026-10-04 22:00:00', 'cerrado_en' => '2026-10-04 06:00:00']];
        foreach ($cases as $shift) {
            try {
                PhysicalBalancePeriod::range($document, $shift);
                $this->fail('Debe rechazar el turno inválido.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
    }
}
