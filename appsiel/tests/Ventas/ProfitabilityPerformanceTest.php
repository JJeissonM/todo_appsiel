<?php

use App\Ventas\Services\ProfitabilityReportService as Report;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;

class ProfitabilityPerformanceTest extends PHPUnit_Framework_TestCase
{
    public function testCostsDoNotDuplicateDocumentsAndRetainReturnSigns()
    {
        $this->assertEquals(75, Report::sumDocumentCosts([1 => -100, 2 => 25, 3 => -900], [1, 1, 2, 9]));
        $this->assertEquals(0, Report::sumDocumentCosts([], []));
    }

    public function testBatchQueriesPreserveCompanyDatesMotivesAndLatestPurchase()
    {
        $old = Facade::getFacadeApplication();
        $container = new Container();
        $capsule = new Capsule($container);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $container->instance('db', $capsule->getDatabaseManager());
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($container);
        try {
            $db = $capsule->getConnection();
            $db->statement('CREATE TABLE compras_movimientos (id INTEGER PRIMARY KEY, core_empresa_id INTEGER, inv_producto_id INTEGER, base_impuesto REAL, cantidad REAL)');
            $db->statement('INSERT INTO compras_movimientos VALUES (1,1,10,100,2),(2,1,10,180,3),(3,2,10,999,1),(4,1,11,100,0)');
            $db->enableQueryLog();
            $this->assertEquals([10 => 60], Report::latestPurchases([10,10,11,12], 1));
            $this->assertCount(2, $db->getQueryLog());
            $db->disableQueryLog();
            $db->statement('CREATE TABLE inv_doc_encabezados (id INTEGER PRIMARY KEY, fecha TEXT)');
            $db->statement("INSERT INTO inv_doc_encabezados VALUES (1,'2026-11-01'),(2,'2026-11-02'),(3,'2026-10-01')");
            $db->statement('CREATE TABLE inv_movimientos (inv_doc_encabezado_id INTEGER, core_empresa_id INTEGER, inv_motivo_id INTEGER, inv_producto_id INTEGER, core_tercero_id INTEGER, costo_total REAL)');
            $db->statement('INSERT INTO inv_movimientos VALUES (1,1,17,10,5,-100),(1,1,17,10,5,-50),(2,1,15,10,5,25),(1,2,17,10,5,-999),(1,1,99,10,5,-888),(3,1,17,10,5,-777)');
            $movement = collect([collect([(object)['remision_doc_encabezado_id'=>1],(object)['remision_doc_encabezado_id'=>2],(object)['remision_doc_encabezado_id'=>3]])]);
            foreach (['inv_producto_id'=>10,'core_tercero_id'=>5] as $group=>$key) {
                $db->flushQueryLog();
                $db->enableQueryLog();
                $costs = Report::inventoryCosts($movement,$group,'2026-11-01','2026-11-30',1);
                $this->assertCount(1, $db->getQueryLog());
                $db->disableQueryLog();
                $this->assertEquals([$key=>[1=>-150,2=>25]], $costs);
                $this->assertEquals(125, Report::sumDocumentCosts($costs[$key],[1,1,2]));
            }
        } finally {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($old);
        }
    }
}
