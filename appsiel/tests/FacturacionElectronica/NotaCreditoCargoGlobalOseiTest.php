<?php

use App\FacturacionElectronica\OSEI\FacturaGeneralOsei;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Model;

class NotaCreditoCargoGlobalFixture extends FacturaGeneralOsei
{
    public $respuesta_cufe;

    protected function clienteHttpCufe()
    {
        return new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(200, [], json_encode(['tipo' => 'mensaje_ok', 'contenido' => $this->respuesta_cufe]))
        ]))]);
    }

    public function get_encabezado_nota_credito($auth_token, $invoice_id, $prefixFE, $numberFE, $billing_reference_issue_date)
    {
        return '"number":1';
    }

    public function get_lineas_registros() { return '[]'; }
    public function get_datos_cliente() { return '{}'; }
    public function get_aditional_info() { return '{}'; }
}

/** No consulta OSEI ni la base real: el CUFE es simulado y los datos están en sqlite. */
class NotaCreditoCargoGlobalOseiTest extends TestCase
{
    private $resolver;
    private $db;
    private $factura;

    protected function setUp()
    {
        parent::setUp();
        config(['ventas_pos.manejar_propinas' => 1, 'ventas_pos.manejar_datafono' => 1,
            'ventas_pos.motivo_tesoreria_propinas' => 85, 'ventas_pos.motivo_tesoreria_datafono' => 84,
            'facturacion_electronica.proveedor_tecnologico_default' => 'OSEI',
            'facturacion_electronica.enviar_email_clientes' => 'false',
            'facturacion_electronica.email_copia_factura' => '']);

        $this->resolver = Model::getConnectionResolver();
        $capsule = new Capsule;
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $capsule->bootEloquent();
        $this->db = $capsule->getConnection();
        foreach (['vtas_doc_encabezados', 'vtas_pos_doc_encabezados'] as $tabla) {
            $this->db->getSchemaBuilder()->create($tabla, function ($t) {
                $t->integer('id'); $t->integer('core_empresa_id')->default(1);
                $t->integer('core_tipo_transaccion_id'); $t->integer('core_tipo_doc_app_id')->default(57);
                $t->integer('consecutivo')->default(623); $t->integer('ventas_doc_relacionado_id')->default(0);
                $t->string('estado')->default('Enviada'); $t->string('forma_pago')->default('contado');
                $t->text('lineas_registros_medios_recaudos')->nullable();
            });
        }
        $this->db->getSchemaBuilder()->create('vtas_doc_registros', function ($t) {
            $t->integer('vtas_doc_encabezado_id'); $t->decimal('cantidad', 18, 2); $t->decimal('cantidad_devuelta', 18, 2);
        });

        // Productos 100.000 + bolsas 60 + propina 10.000 - redondeo 10.
        $this->db->table('vtas_pos_doc_encabezados')->insert(['id' => 900, 'core_tipo_transaccion_id' => 52,
            'lineas_registros_medios_recaudos' => json_encode([
                ['teso_motivo_id' => '83-Venta', 'valor' => '$100050'],
                ['teso_motivo_id' => '85-Propina', 'valor' => '$10000'],
            ])]);
        $this->db->table('vtas_doc_registros')->insert([
            ['vtas_doc_encabezado_id' => 700, 'cantidad' => 2, 'cantidad_devuelta' => 2],
            ['vtas_doc_encabezado_id' => 700, 'cantidad' => 1, 'cantidad_devuelta' => 1],
        ]);
        $this->notaGuardada(701);
        $this->factura = (object)['id' => 700, 'core_empresa_id' => 1, 'core_tipo_transaccion_id' => 52,
            'core_tipo_doc_app_id' => 57, 'consecutivo' => 623, 'ventas_doc_relacionado_id' => 900, 'fecha' => '2026-12-15',
            'valor_total' => 100000, 'valor_ajuste_al_peso' => -10, 'valor_total_bolsas' => 60,
            'tipo_documento_app' => (object)['prefijo' => 'FE']];
    }

    protected function tearDown()
    {
        if ($this->resolver) Model::setConnectionResolver($this->resolver);
        else Model::unsetConnectionResolver();
        parent::tearDown();
    }

    public function test_la_anulacion_lleva_el_mismo_cargo_global_de_la_factura()
    {
        $this->assertEquals([
            'type' => 'charge',
            'reason' => 'BOLSAS: 60.00; PROPINA: 10000.00; REDONDEO: -10.00',
            'amount' => 10050,
            'base_amount' => 100000,
        ], $this->globalDeNota(110050));
    }

    public function test_la_devolucion_parcial_no_lo_lleva()
    {
        $this->db->table('vtas_doc_registros')->where('cantidad', 1)->update(['cantidad_devuelta' => 0]);
        $this->assertNull($this->globalDeNota(110050));
    }

    public function test_entre_varias_notas_solo_lo_lleva_la_ultima_vigente()
    {
        $this->notaGuardada(702);
        $this->assertNull($this->globalDeNota(110050, 701));
        $this->assertNotNull($this->globalDeNota(110050, 702));

        $this->db->table('vtas_doc_encabezados')->where('id', 702)->update(['estado' => 'Anulado']);
        $this->assertNotNull($this->globalDeNota(110050, 701));
    }

    public function test_no_lo_lleva_si_la_dian_recibio_la_factura_sin_el_cargo()
    {
        $this->assertNull($this->globalDeNota(100000));
        $this->assertNull($this->globalDeNota(100000.4), 'Diferencia de redondeo por línea');
        $this->assertNull($this->globalDeNota(null), 'OSEI sin payable_amount');
    }

    public function test_un_redondeo_negativo_se_envia_como_descuento()
    {
        $this->factura->valor_total_bolsas = 0;
        $this->db->table('vtas_pos_doc_encabezados')->update(['lineas_registros_medios_recaudos' => json_encode([
            ['teso_motivo_id' => '83-Venta', 'valor' => '$99990'],
        ])]);
        $global = $this->globalDeNota(99990);
        $this->assertSame('discount', $global['type']);
        $this->assertEquals(10, $global['amount']);
    }

    public function test_si_no_puede_verificar_el_cargo_no_envia_la_nota()
    {
        $this->db->table('vtas_pos_doc_encabezados')->delete();
        $resultado = $this->preparar(110050, 701);
        $this->assertSame('mensaje_error', $resultado['tipo']);
        $this->assertContains('factura POS de origen', $resultado['contenido']);
    }

    private function notaGuardada($id)
    {
        $this->db->table('vtas_doc_encabezados')->insert(['id' => $id, 'core_tipo_transaccion_id' => 53, 'ventas_doc_relacionado_id' => 700]);
    }

    private function preparar($payable, $nota_id)
    {
        $nota = (object)['id' => $nota_id, 'cliente_facturacion' => (object)['tercero' => (object)['email' => 'a@example.com']],
            'ventas_doc_relacionado_id' => 0];
        $generador = new NotaCreditoCargoGlobalFixture($nota, 'nota_credito');
        $generador->respuesta_cufe = ['cufe' => 'abc', 'issue_date' => '15/12/2026'];
        if ($payable !== null) {
            $generador->respuesta_cufe['payable_amount'] = $payable;
        }
        return $generador->preparar_cadena_json_nota_credito('token', $this->factura);
    }

    private function globalDeNota($payable, $nota_id = 701)
    {
        $payload = json_decode($this->preparar($payable, $nota_id), true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        return isset($payload['credit_note']['global_allowance_charge']) ? $payload['credit_note']['global_allowance_charge'] : null;
    }
}
