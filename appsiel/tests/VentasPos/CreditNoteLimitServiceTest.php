<?php

use App\FacturacionElectronica\Services\CreditNoteLimitService;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Model;

class CreditNoteLimitServiceTest extends PHPUnit_Framework_TestCase
{
    private $resolver;
    private $db;
    private $invoice;
    private $note;

    protected function setUp()
    {
        $this->resolver = Model::getConnectionResolver();
        $capsule = new Capsule;
        $capsule->addConnection(['driver'=>'sqlite', 'database'=>':memory:', 'prefix'=>'']);
        $capsule->bootEloquent();
        $this->db = $capsule->getConnection();
        $this->db->getSchemaBuilder()->create('vtas_doc_encabezados', function ($t) {
            $t->integer('id'); $t->integer('core_empresa_id'); $t->integer('ventas_doc_relacionado_id');
            $t->integer('core_tipo_transaccion_id'); $t->string('estado'); $t->decimal('valor_total', 18, 2);
        });
        $this->invoice = (object)['id'=>722,'core_empresa_id'=>1,'valor_total'=>1439809,'valor_ajuste_al_peso'=>0,'valor_total_bolsas'=>0];
        $this->note = (object)['id'=>726,'core_empresa_id'=>1,'ventas_doc_relacionado_id'=>722,'valor_total'=>-266120];
        $this->db->table('vtas_doc_encabezados')->insert([
            ['id'=>725,'core_empresa_id'=>1,'ventas_doc_relacionado_id'=>722,'core_tipo_transaccion_id'=>53,'estado'=>'Enviada','valor_total'=>-1311229],
            ['id'=>726,'core_empresa_id'=>1,'ventas_doc_relacionado_id'=>722,'core_tipo_transaccion_id'=>53,'estado'=>'Sin enviar','valor_total'=>-266120],
            ['id'=>727,'core_empresa_id'=>1,'ventas_doc_relacionado_id'=>722,'core_tipo_transaccion_id'=>53,'estado'=>'Anulado','valor_total'=>-1000000],
            ['id'=>728,'core_empresa_id'=>2,'ventas_doc_relacionado_id'=>722,'core_tipo_transaccion_id'=>53,'estado'=>'Enviada','valor_total'=>-1000000],
        ]);
    }
    protected function tearDown()
    {
        if ($this->resolver) Model::setConnectionResolver($this->resolver);
        else Model::unsetConnectionResolver();
    }
    public function test_rechaza_exceso_reportado_y_explica_saldo()
    {
        try {
            (new CreditNoteLimitService)->validate($this->invoice,$this->note);
            $this->fail('Debió rechazar el exceso');
        } catch (InvalidArgumentException $e) {
            $this->assertContains('128.580,00', $e->getMessage());
        }
    }
    public function test_admite_saldo_exacto_sin_contar_dos_veces_nota_actual_ni_anuladas()
    {
        $this->note->valor_total=-128580;
        (new CreditNoteLimitService)->validate($this->invoice,$this->note);
        $this->assertTrue(true);
    }
    public function test_incluye_notas_sin_enviar_y_rechaza_un_centavo_de_exceso()
    {
        $this->db->table('vtas_doc_encabezados')->where('id',725)->update(['estado'=>'Sin enviar']);
        $this->note->valor_total=-128580.01;
        $this->setExpectedException(InvalidArgumentException::class);
        (new CreditNoteLimitService)->validate($this->invoice,$this->note);
    }
    public function test_considera_redondeo_y_bolsas_de_factura()
    {
        $this->invoice->valor_ajuste_al_peso=-9;
        $this->invoice->valor_total_bolsas=60;
        $this->note->valor_total=-128631;
        (new CreditNoteLimitService)->validate($this->invoice,$this->note);
        $this->assertTrue(true);
    }
}
