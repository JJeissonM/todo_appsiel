<?php

use App\Inventarios\InvMovimiento;

class InvMovimientoReporteHoraFiltroTest extends TestCase
{
    public function test_sin_horas_conserva_el_filtro_tradicional_por_fechas()
    {
        $query = InvMovimiento::whereRaw('1 = 1');
        $query->entreFechasHorasReporteMovimientos('2026-08-12', '2026-08-13');

        $sql = strtolower($query->toSql());

        $this->assertContains('`inv_movimientos`.`fecha` between ? and ?', $sql);
        $this->assertNotContains('created_at', $sql);
        $this->assertSame(['2026-08-12', '2026-08-13'], $query->getBindings());
    }

    public function test_con_horas_filtra_el_rango_y_usa_created_at_para_registros_historicos()
    {
        $query = InvMovimiento::whereRaw('1 = 1');
        $query->entreFechasHorasReporteMovimientos('2026-08-12', '2026-08-12', '09:00', '12:00');

        $sql = strtolower($query->toSql());

        $this->assertContains(strtolower(InvMovimiento::fechaHoraReporteMovimientosSql(true)) . ' >= ?', $sql);
        $this->assertContains(strtolower(InvMovimiento::fechaHoraReporteMovimientosSql(false)) . ' <= ?', $sql);
        $this->assertSame(['2026-08-12 09:00:00', '2026-08-12 12:00:00'], $query->getBindings());
    }

    public function test_saldo_inicial_con_hora_incluye_lo_anterior_al_inicio_del_rango()
    {
        $query = InvMovimiento::whereRaw('1 = 1');
        $query->antesInicioReporteMovimientos('2026-08-12', '09:00');

        $sql = strtolower($query->toSql());

        $this->assertContains(strtolower(InvMovimiento::fechaHoraReporteMovimientosSql(false)) . ' < ?', $sql);
        $this->assertSame(['2026-08-12 09:00:00'], $query->getBindings());
    }

    public function test_saldo_inicial_sin_hora_conserva_el_corte_por_fecha()
    {
        $query = InvMovimiento::whereRaw('1 = 1');
        $query->antesInicioReporteMovimientos('2026-08-12');

        $sql = strtolower($query->toSql());

        $this->assertContains('`inv_movimientos`.`fecha` < ?', $sql);
        $this->assertNotContains('created_at', $sql);
        $this->assertSame(['2026-08-12'], $query->getBindings());
    }

    public function test_existencias_usa_una_unica_hora_como_limite_superior_del_corte()
    {
        $query = InvMovimiento::whereRaw('1 = 1');
        $query->hastaFechaHoraCorte('2026-08-12', '14:30');

        $sql = strtolower($query->toSql());

        $this->assertContains('`inv_movimientos`.`fecha` <= ?', $sql);
        $this->assertContains('time(inv_movimientos.created_at) <= ?', $sql);
        $this->assertContains('coalesce(inv_movimientos.hora_finalizacion, inv_movimientos.hora_inicio) <= ?', $sql);
        $this->assertNotContains('coalesce(inv_movimientos.hora_inicio, inv_movimientos.hora_finalizacion) >= ?', $sql);
        $this->assertSame(['2026-08-12', '14:30:00', '14:30:00'], $query->getBindings());
    }

    public function test_existencias_sin_hora_conserva_el_corte_tradicional_por_fecha()
    {
        $query = InvMovimiento::whereRaw('1 = 1');
        $query->hastaFechaHoraCorte('2026-08-12');

        $sql = strtolower($query->toSql());

        $this->assertContains('`inv_movimientos`.`fecha` <= ?', $sql);
        $this->assertNotContains('coalesce', $sql);
        $this->assertSame(['2026-08-12'], $query->getBindings());
    }

    public function test_balance_incluye_documentos_relacionados_aunque_estan_fuera_del_turno()
    {
        config(['inventarios.usar_inventario_fisico_por_horas' => 1]);

        $query = InvMovimiento::whereRaw('1 = 1');
        $query->duranteTurnoInventarioFisicoIncluyendoDocumentos(
            '2026-08-12',
            '06:00',
            '14:00',
            [501, 502, 501, 0]
        );

        $sql = strtolower($query->toSql());

        $this->assertContains(strtolower(InvMovimiento::fechaHoraEfectivaInventarioSql()) . ' between ? and ?', $sql);
        $this->assertContains('or `inv_movimientos`.`inv_doc_encabezado_id` in (?, ?)', $sql);
        $this->assertSame([
            '2026-08-12',
            '2026-08-12',
            '2026-08-12 06:00:00',
            '2026-08-12 14:00:00',
            501,
            502
        ], $query->getBindings());
    }

    public function test_existencia_show_incluye_ajuste_relacionado_despues_del_cierre()
    {
        config(['inventarios.usar_inventario_fisico_por_horas' => 1]);

        $query = InvMovimiento::whereRaw('1 = 1');
        $query->hastaCierreTurnoInventarioFisicoIncluyendoDocumentos(
            '2026-08-12',
            '06:00',
            '14:00',
            [501]
        );

        $sql = strtolower($query->toSql());

        $this->assertContains(strtolower(InvMovimiento::fechaHoraEfectivaInventarioSql()) . ' <= ?', $sql);
        $this->assertContains('or `inv_movimientos`.`inv_doc_encabezado_id` in (?)', $sql);
        $this->assertSame([
            '2026-08-12',
            '2026-08-12',
            '2026-08-12',
            '2026-08-12 14:00:00',
            501
        ], $query->getBindings());
    }

    public function test_kardex_ordena_por_la_misma_fecha_hora_que_utiliza_para_filtrar()
    {
        $query = InvMovimiento::whereRaw('1 = 1');
        $query->ordenCronologicoKardex();

        $sql = strtolower($query->toSql());

        $this->assertContains('order by ' . strtolower(InvMovimiento::fechaHoraReporteMovimientosSql(false)) . ' asc', $sql);
        $this->assertContains('inventario_fisico_origen.core_tipo_transaccion_id = 27', $sql);
        $this->assertContains('order by relacion_origen.id desc limit 1', $sql);
        $this->assertNotContains('left join `inv_documentos_relacionados`', $sql);
        $this->assertContains('`inv_movimientos`.`created_at` asc', $sql);
        $this->assertContains('`inv_movimientos`.`id` asc', $sql);
    }
    public function test_horas_en_cero_usan_creacion_del_documento_y_no_medianoche()
    {
        $controller = new \App\Http\Controllers\Inventarios\ReporteController();
        $formatter = new ReflectionMethod($controller, 'formatearRangoHorasMovimiento');
        $formatter->setAccessible(true);
        $expected = \App\Support\ReportTimeFormatter::time('2026-10-08 18:35:06');
        $this->assertSame($expected, $formatter->invoke($controller, '00:00:00', '00:00:00', '2026-10-08 18:35:06'));
        $this->assertSame($expected, $formatter->invoke($controller, null, null, '2026-10-08 18:35:06'));
    }

    public function test_documentos_retroactivos_y_ajustes_sin_turno_respetan_fecha_del_movimiento()
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->sqliteCreateFunction('TIMESTAMP', function ($fecha, $hora) {
            return $fecha . ' ' . $hora;
        }, 2);
        $db->exec('CREATE TABLE inv_movimientos (id INTEGER, core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, turno_operativo_id INTEGER, inv_doc_encabezado_id INTEGER, fecha TEXT, hora_inicio TEXT, hora_finalizacion TEXT, created_at TEXT)');
        $db->exec('CREATE TABLE inv_doc_encabezados (id INTEGER, core_empresa_id INTEGER, core_tipo_transaccion_id INTEGER, turno_operativo_id INTEGER, created_at TEXT)');
        $db->exec('CREATE TABLE core_turnos_operativos (id INTEGER, core_empresa_id INTEGER, abierto_en TEXT, cerrado_en TEXT)');
        $db->exec('CREATE TABLE inv_documentos_relacionados (id INTEGER, inv_doc_encabezado_origen_id INTEGER, inv_doc_encabezado_relacionado_id INTEGER, tipo_relacion TEXT)');
        $db->exec("INSERT INTO inv_doc_encabezados VALUES
            (1, 1, 1, NULL, '2026-12-01 14:03:45'),
            (2, 1, 28, NULL, '2026-12-02 15:00:00')");
        $db->exec("INSERT INTO inv_movimientos VALUES
            (1, 1, 1, NULL, 1, '2026-11-30', '00:00:00', '00:00:00', '2026-12-02 18:00:00'),
            (2, 1, 28, NULL, 2, '2026-12-01', NULL, NULL, '2026-12-02 15:00:00')");
        $sql = InvMovimiento::fechaHoraReporteMovimientosSql();
        $this->assertSame(['2026-11-30 14:03:45', '2026-12-01 15:00:00'],
            $db->query("SELECT $sql FROM inv_movimientos ORDER BY $sql")->fetchAll(PDO::FETCH_COLUMN));

        $db->exec("INSERT INTO core_turnos_operativos VALUES (10, 1, '2026-11-30 06:00:00', '2026-11-30 14:00:00')");
        $db->exec('UPDATE inv_movimientos SET turno_operativo_id=10 WHERE id=1');
        $this->assertSame('2026-11-30 14:00:00', $db->query("SELECT $sql FROM inv_movimientos WHERE id=1")->fetchColumn());
        $db->exec("UPDATE inv_movimientos SET created_at='2026-11-30 09:00:00' WHERE id=1");
        $this->assertSame('2026-11-30 09:00:00', $db->query("SELECT $sql FROM inv_movimientos WHERE id=1")->fetchColumn());

        // Caso SA 1715: fecha 4 de diciembre, registrado el 19 de diciembre.
        $db->exec("UPDATE inv_doc_encabezados SET created_at='2026-12-19 05:57:01' WHERE id=1");
        $db->exec("UPDATE inv_movimientos SET turno_operativo_id=NULL, fecha='2026-12-04' WHERE id=1");
        $db->exec("UPDATE inv_doc_encabezados SET created_at='2026-12-04 18:00:00' WHERE id=2");
        $db->exec("UPDATE inv_movimientos SET fecha='2026-12-04' WHERE id=2");
        config(['inventarios.kardex_fecha_posterior_al_final_dia' => 0]);
        $orden = InvMovimiento::fechaHoraOrdenKardexSql();
        $this->assertSame('2026-12-04 05:57:01', $db->query("SELECT $orden FROM inv_movimientos WHERE id=1")->fetchColumn());
        $this->assertEquals([1, 2], $db->query("SELECT id FROM inv_movimientos ORDER BY $orden")->fetchAll(PDO::FETCH_COLUMN));
        config(['inventarios.kardex_fecha_posterior_al_final_dia' => 1]);
        $orden = InvMovimiento::fechaHoraOrdenKardexSql();
        $this->assertSame('2026-12-04 23:59:59', $db->query("SELECT $orden FROM inv_movimientos WHERE id=1")->fetchColumn());
        $this->assertSame('2026-12-04 18:00:00', $db->query("SELECT $orden FROM inv_movimientos WHERE id=2")->fetchColumn());
        $this->assertEquals([2, 1], $db->query("SELECT id FROM inv_movimientos ORDER BY $orden")->fetchAll(PDO::FETCH_COLUMN));
        $db->exec("UPDATE inv_movimientos SET fecha='2026-12-05' WHERE id=2");
        $this->assertSame('2026-12-05 18:00:00', $db->query("SELECT $orden FROM inv_movimientos WHERE id=2")->fetchColumn());
        $db->exec('UPDATE inv_movimientos SET turno_operativo_id=10 WHERE id=1');
        $this->assertSame('2026-11-30 09:00:00', $db->query("SELECT $orden FROM inv_movimientos WHERE id=1")->fetchColumn());
        $db->exec("UPDATE inv_movimientos SET created_at='2026-12-02 18:00:00' WHERE id=1");
        $this->assertSame('2026-11-30 14:00:00', $db->query("SELECT $orden FROM inv_movimientos WHERE id=1")->fetchColumn());

    }

}
