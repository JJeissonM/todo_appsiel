<?php

use App\Compras\ComprasDocEncabezado;
use App\Compras\ComprasDocRegistro;
use App\Compras\Services\EdicionOrdenCompraService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;

class OrdenCompraEdicionTest extends TestCase
{
    use DatabaseTransactions;

    protected $orden;
    protected $producto;
    protected $proveedor;
    protected $service;

    public function setUp()
    {
        parent::setUp();
        if (strpos(DB::connection()->getDatabaseName(), 'codex_confirmation_') !== 0) {
            $this->markTestSkipped('Usar una copia local aislada codex_confirmation_*.');
        }
        $this->be(App\User::whereNotNull('empresa_id')->firstOrFail());
        $this->withoutMiddleware();
        View::share('errors', new Illuminate\Support\MessageBag());
        config(['configuracion.liquidacion_impuestos' => 1]);
        $this->service = new EdicionOrdenCompraService();
        $this->proveedor = App\Compras\Proveedor::where('estado','Activo')->firstOrFail()->replicate();
        $this->proveedor->liquida_impuestos = 1; $this->proveedor->save();
        $tax = App\Contabilidad\Impuesto::firstOrFail()->replicate(); $tax->tasa_impuesto = 19; $tax->save();
        $this->producto = App\Inventarios\InvProducto::where('core_empresa_id', Auth::user()->empresa_id)->firstOrFail()->replicate();
        $this->producto->impuesto_id = $tax->id; $this->producto->estado = 'Activo'; $this->producto->save();
        $this->orden = ComprasDocEncabezado::firstOrFail()->replicate();
        $this->orden->fill(['core_empresa_id' => Auth::user()->empresa_id, 'core_tipo_transaccion_id' => 6,
            'proveedor_id' => $this->proveedor->id, 'core_tercero_id' => $this->proveedor->core_tercero_id,
            'entrada_almacen_id' => 0, 'compras_doc_relacionado_id' => 0, 'estado' => 'Pendiente',
            'fecha' => '2026-12-16', 'fecha_recepcion' => '2026-12-17', 'fecha_vencimiento' => '2026-12-20',
            'forma_pago' => 'credito', 'valor_total' => 119]);
        $this->orden->save();
        ComprasDocRegistro::create(['compras_doc_encabezado_id' => $this->orden->id, 'inv_producto_id' => $this->producto->id,
            'inv_motivo_id' => 11, 'precio_unitario' => 119, 'cantidad' => 1, 'precio_total' => 119,
            'base_impuesto' => 100, 'tasa_impuesto' => 19, 'valor_impuesto' => 19, 'estado' => 'Activo',
            'cantidad_recibida' => 0, 'cantidad_devuelta' => 0, 'tasa_descuento' => 0, 'valor_total_descuento' => 0,
            'creado_por' => Auth::user()->email]);
    }

    protected function datos($lineas = null)
    {
        return ['fecha'=>'2026-12-15','fecha_recepcion'=>'2026-12-18','fecha_vencimiento'=>'2026-12-25',
            'forma_pago'=>'contado','descripcion'=>'Orden modificada','proveedor_id'=>$this->proveedor->id,
            'orden_version'=>$this->service->version($this->orden->fresh()),
            'lineas_registros'=>json_encode($lineas === null ? [['inv_producto_id'=>$this->producto->id,
                'cantidad'=>2.5,'precio_unitario'=>119,'tasa_descuento'=>10]] : $lineas)];
    }

    public function test_actualiza_cabecera_lineas_e_impuestos_sin_afectaciones_financieras()
    {
        $tablas = ['inv_movimientos','contab_movimientos','cxp_movimientos','teso_movimientos','compras_movimientos'];
        $antes = []; foreach ($tablas as $tabla) $antes[$tabla] = DB::table($tabla)->count();
        $identidad = array_intersect_key($this->orden->getAttributes(), array_flip(['core_empresa_id','core_tipo_transaccion_id','core_tipo_doc_app_id','consecutivo','creado_por']));
        $datos = $this->datos(); $datos['core_tipo_transaccion_id']=25; $datos['valor_total']=1; $datos['estado']='Cumplida';
        $this->service->actualizar($this->orden->id, new Request($datos));
        $orden = $this->orden->fresh();
        $this->assertEquals($identidad, array_intersect_key($orden->getAttributes(), $identidad));
        $this->assertEquals('Orden modificada', $orden->descripcion); $this->assertEquals('Pendiente', $orden->estado);
        $this->assertEquals('2026-12-18', $orden->fecha_recepcion); $this->assertEquals('contado', $orden->forma_pago);
        $linea = ComprasDocRegistro::where('compras_doc_encabezado_id',$orden->id)->firstOrFail();
        $this->assertEquals(267.75, $orden->valor_total); $this->assertEquals(225, $linea->base_impuesto);
        $this->assertEquals(42.75, $linea->valor_impuesto); $this->assertEquals(29.75, $linea->valor_total_descuento);
        foreach ($tablas as $tabla) $this->assertEquals($antes[$tabla], DB::table($tabla)->count(), $tabla);
    }

    public function test_elimina_agrega_lineas_y_recalcula_con_proveedor_sin_iva()
    {
        $this->proveedor->liquida_impuestos = 0; $this->proveedor->save();
        $this->service->actualizar($this->orden->id, new Request($this->datos([
            ['inv_producto_id'=>$this->producto->id,'cantidad'=>3,'precio_unitario'=>100,'tasa_descuento'=>0],
            ['inv_producto_id'=>$this->producto->id,'cantidad'=>1,'precio_unitario'=>50,'tasa_descuento'=>100],
        ])));
        $this->assertEquals(300, $this->orden->fresh()->valor_total);
        $this->assertEquals(2, ComprasDocRegistro::where('compras_doc_encabezado_id',$this->orden->id)->count());
        $this->assertEquals(0, ComprasDocRegistro::where('compras_doc_encabezado_id',$this->orden->id)->sum('valor_impuesto'));
    }

    public function test_error_en_segunda_linea_revierte_cabecera_y_lineas()
    {
        $antes = ComprasDocRegistro::where('compras_doc_encabezado_id',$this->orden->id)->get()->toArray();
        $lineas = json_decode($this->datos()['lineas_registros'], true); $lineas[] = $lineas[0]; $lineas[1]['inv_producto_id']=2147483647;
        try { $this->service->actualizar($this->orden->id, new Request($this->datos($lineas))); $this->fail('Debe rechazar producto inexistente'); }
        catch (Illuminate\Database\Eloquent\ModelNotFoundException $e) {}
        $this->assertEquals($antes, ComprasDocRegistro::where('compras_doc_encabezado_id',$this->orden->id)->get()->toArray());
        $this->assertEquals(119, $this->orden->fresh()->valor_total);
    }

    public function test_rechaza_guardado_con_version_anterior()
    {
        $datos = $this->datos(); $this->orden->descripcion='Otro usuario'; $this->orden->save();
        try { $this->service->actualizar($this->orden->id,new Request($datos)); $this->fail('Debe rechazar versión anterior'); }
        catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertEquals(409,$e->getStatusCode()); }
        $this->assertEquals('Otro usuario',$this->orden->fresh()->descripcion);
    }

    public function test_rechaza_orden_recibida_y_otras_transacciones_o_empresas()
    {
        $this->orden->estado='Cumplida'; $this->orden->save();
        $this->assertNotEmpty($this->service->motivoBloqueo($this->orden));
        try { $this->service->actualizar($this->orden->id,new Request($this->datos())); $this->fail('Debe rechazar orden cumplida'); }
        catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertEquals(409,$e->getStatusCode()); }
        foreach (['core_tipo_transaccion_id'=>25,'core_empresa_id'=>2147483647] as $campo=>$valor) {
            $copia=$this->orden->replicate(); $copia->$campo=$valor; $copia->save();
            try { $this->service->buscar($copia->id); $this->fail('Debe limitar empresa y transacción'); }
            catch (Illuminate\Database\Eloquent\ModelNotFoundException $e) { $this->assertTrue(true); }
        }
    }

    public function test_rechaza_lineas_vacias_cantidades_negativas_y_descuentos_invalidos()
    {
        $linea = json_decode($this->datos()['lineas_registros'], true)[0];
        foreach ([[], [array_merge($linea, ['cantidad'=>-1])], [array_merge($linea, ['tasa_descuento'=>101])]] as $lineas) {
            try { $this->service->actualizar($this->orden->id,new Request($this->datos($lineas))); $this->fail('Debe validar líneas'); }
            catch (Illuminate\Validation\ValidationException $e) { $this->assertTrue(true); }
        }
        $this->assertEquals(119,$this->orden->fresh()->valor_total);
    }

    public function test_bloquea_recepciones_parciales_y_documentos_relacionados()
    {
        $linea=ComprasDocRegistro::where('compras_doc_encabezado_id',$this->orden->id)->firstOrFail();
        $linea->cantidad_recibida=0.5; $linea->save();
        $this->assertNotEmpty($this->service->motivoBloqueo($this->orden));
        $linea->cantidad_recibida=0; $linea->save();
        $relacionado=$this->orden->replicate(); $relacionado->compras_doc_relacionado_id=$this->orden->id;
        $relacionado->core_tipo_transaccion_id=25; $relacionado->estado='Activo'; $relacionado->save();
        $this->assertNotEmpty($this->service->motivoBloqueo($this->orden));
        $relacionado->estado='Anulado'; $relacionado->save();
        $this->assertNull($this->service->motivoBloqueo($this->orden));
        $this->orden->entrada_almacen_id=123;
        $this->assertNotEmpty($this->service->motivoBloqueo($this->orden));
    }

    public function test_update_http_guarda_y_redirige_al_mismo_documento()
    {
        $response = $this->call('PUT', '/orden_compra/'.$this->orden->id.'?id=9&id_modelo=177&id_transaccion=6', $this->datos());
        $this->assertEquals(302, $response->getStatusCode());
        $this->assertContains('/orden_compra/'.$this->orden->id.'?', $response->headers->get('Location'));
        $this->assertEquals(267.75, $this->orden->fresh()->valor_total);
    }

    public function test_orden_editada_crea_entrada_con_costo_neto_y_bloquea_ediciones_posteriores()
    {
        config(['compras.ea_modelo_id'=>165,'compras.ea_tipo_transaccion_id'=>35,
            'compras.ea_tipo_doc_app_id'=>App\Sistema\TipoTransaccion::findOrFail(35)->tipos_documentos->first()->id,
            'inventarios.maneja_costo_promedio_por_bodegas'=>0]);
        $this->service->actualizar($this->orden->id, new Request($this->datos()));
        $orden=$this->orden->fresh();
        $linea=ComprasDocRegistro::where('compras_doc_encabezado_id',$orden->id)->firstOrFail();
        $bodega=App\Inventarios\InvBodega::where('core_empresa_id', $orden->core_empresa_id)->where('estado','Activo')->firstOrFail()->id;
        $datos=['orden_compra_id'=>$orden->id,'orden_version'=>$this->service->version($orden), 'inv_bodega_id'=>$bodega,
            'url_id'=>9,'lineas_registros'=>json_encode([[
                'inv_producto_id'=>$linea->inv_producto_id,'inv_motivo_id'=>11,'inv_bodega_id'=>$bodega,
                'cantidad'=>999,'costo_unitario'=>1,'costo_total'=>999,
            ]])];
        $response=app(App\Http\Controllers\Compras\OrdenCompraController::class)->entrada_almacen(new Request($datos));
        $this->assertEquals(302,$response->getStatusCode());
        $orden=$orden->fresh(); $this->assertEquals('Cumplida',$orden->estado);
        $this->assertNotEmpty($orden->entrada_almacen_id);
        $this->assertEquals(225, App\Inventarios\InvDocRegistro::where('inv_doc_encabezado_id',$orden->entrada_almacen_id)->sum('costo_total'));
        $this->assertEquals(2.5, App\Inventarios\InvDocRegistro::where('inv_doc_encabezado_id',$orden->entrada_almacen_id)->sum('cantidad'));
        $this->assertNotEmpty($this->service->motivoBloqueo($orden));
    }

    public function test_vista_edit_precarga_cabecera_y_productos_y_show_oculta_editar_cuando_se_recibe()
    {
        $url='/orden_compra/'.$this->orden->id;
        $response=$this->call('GET',$url.'/edit?id=9&id_modelo=177&id_transaccion=6');
        $this->assertEquals(200,$response->getStatusCode(), substr(strip_tags($response->getContent()),0,1000));
        $this->assertContains('value="PUT"',$response->getContent());
        $this->assertContains('lineasIniciales',$response->getContent());
        if ($ruta = getenv('ORDEN_COMPRA_EDIT_HTML')) file_put_contents($ruta, $response->getContent());
        $response=$this->call('GET',$url.'?id=9&id_modelo=177&id_transaccion=6');
        $this->assertEquals(200,$response->getStatusCode()); $this->assertContains('/edit?', $response->getContent());
        $this->assertNotContains('name="dcantidad_', $response->getContent());
        $this->assertNotContains('name="dpreciounitario_', $response->getContent());
        $this->assertNotContains('compras_get_formulario_edit_registro', $response->getContent());
        $this->orden->estado='Cumplida'; $this->orden->save();
        $response=$this->call('GET',$url.'?id=9&id_modelo=177&id_transaccion=6');
        $this->assertEquals(200,$response->getStatusCode()); $this->assertNotContains('/edit?', $response->getContent());
    }
}
