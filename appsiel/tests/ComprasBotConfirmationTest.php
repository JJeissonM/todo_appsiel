<?php

use App\Compras\ComprasDocEncabezado;
use App\Compras\ComprasDocRegistro;
use App\Compras\ComprasMovimiento;
use App\Compras\Services\CompraConfirmationService;
use App\Compras\Services\CompraConfirmationPaymentService;
use App\Contabilidad\ContabCuenta;
use App\Contabilidad\ContabMovimiento;
use App\Inventarios\InvDocEncabezado;
use App\Inventarios\InvDocRegistro;
use App\Inventarios\InvMovimiento;
use App\Tesoreria\TesoMovimiento;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ComprasBotConfirmationTest extends TestCase
{
    use DatabaseTransactions;

    protected $company;
    protected $box;
    protected $bank;
    protected $cashMedium;
    protected $bankMedium;
    protected $motive;
    protected $provider;
    protected $product;
    protected $payable;
    protected $cashAccount;
    protected $bankAccount;

    public function setUp()
    {
        parent::setUp();
        // Requiere una copia aislada de los maestros: nunca ejecutar sobre una base de usuario.
        if (strpos(DB::connection()->getDatabaseName(), 'codex_confirmation_') !== 0) {
            $this->markTestSkipped('Usar una copia local aislada codex_confirmation_*.');
        }
        $user = App\User::whereNotNull('empresa_id')->firstOrFail();
        $this->be($user); $this->company = $user->empresa_id;
        $this->registrarPermisosEdicion();
        foreach (['compras_bloquear_edicion_lineas_contado','compras_bloquear_edicion_lineas_credito'] as $name) {
            $permiso = Spatie\Permission\Models\Permission::where('name',$name)->firstOrFail();
            if (!$user->hasPermissionTo($permiso)) $user->givePermissionTo($permiso);
        }
        $user->load(['roles','permissions']);
        config(['configuracion.liquidacion_impuestos'=>1,'compras.maneja_retenciones_fuente'=>0,
            'compras.ocultar_cantidad_lineas'=>0,'compras.ea_tipo_transaccion_id'=>35,'compras.ea_modelo_id'=>165,'inventarios.maneja_costo_promedio_por_bodegas'=>0]);
        $this->cashAccount = $this->account('Caja prueba'); $this->bankAccount = $this->account('Banco prueba');
        $this->payable = $this->account('CxP prueba'); $inventoryAccount = $this->account('Inventario prueba');
        $this->box = App\Tesoreria\TesoCaja::where('core_empresa_id',$this->company)->firstOrFail()->replicate();
        $this->box->contab_cuenta_id = $this->cashAccount->id; $this->box->estado='Activo'; $this->box->save();
        $this->bank = App\Tesoreria\TesoCuentaBancaria::where('core_empresa_id',$this->company)->firstOrFail()->replicate();
        $this->bank->contab_cuenta_id=$this->bankAccount->id; $this->bank->estado='Activo'; $this->bank->save();
        $this->cashMedium=App\Tesoreria\TesoMedioRecaudo::create(['descripcion'=>'Efectivo prueba','comportamiento'=>'Efectivo','estado'=>'Activo']);
        $this->bankMedium=App\Tesoreria\TesoMedioRecaudo::create(['descripcion'=>'Banco prueba','comportamiento'=>'Tarjeta bancaria','estado'=>'Activo']);
        if(Schema::hasTable('teso_medios_recaudo_destinos')) {
            App\Tesoreria\TesoMedioRecaudoDestino::create(['teso_medio_recaudo_id'=>$this->cashMedium->id,'teso_caja_id'=>$this->box->id,'teso_cuenta_bancaria_id'=>null,'estado'=>'Activo']);
            App\Tesoreria\TesoMedioRecaudoDestino::create(['teso_medio_recaudo_id'=>$this->bankMedium->id,'teso_caja_id'=>null,'teso_cuenta_bancaria_id'=>$this->bank->id,'estado'=>'Activo']);
        }
        $this->motive=App\Tesoreria\TesoMotivo::where('core_empresa_id',$this->company)->where('movimiento','salida')->firstOrFail();
        config(['tesoreria.motivo_tesoreria_compras_contado' => $this->motive->id]);
        $this->provider=App\Compras\Proveedor::where('estado','Activo')->firstOrFail()->replicate();
        $this->provider->inv_bodega_id=App\Inventarios\InvBodega::where('core_empresa_id',$this->company)->where('estado','Activo')->firstOrFail()->id;
        $this->provider->liquida_impuestos=1;$this->provider->save();
        $group=App\Inventarios\InvGrupo::where('core_empresa_id',$this->company)->firstOrFail()->replicate();$group->cta_inventarios_id=$inventoryAccount->id;$group->save();
        $tax=App\Contabilidad\Impuesto::firstOrFail()->replicate();$tax->tasa_impuesto=19;$tax->cta_compras_id=$this->account('IVA descontable prueba')->id;$tax->save();
        $this->product=App\Inventarios\InvProducto::where('core_empresa_id',$this->company)->firstOrFail()->replicate();
        $this->product->inv_grupo_id=$group->id;$this->product->impuesto_id=$tax->id;$this->product->tipo='servicio';$this->product->estado='Activo';$this->product->save();
    }

    protected function account($label)
    {
        $account=ContabCuenta::where('core_empresa_id',$this->company)->where('estado','Activo')->firstOrFail()->replicate();
        $account->codigo='999'.mt_rand(100000,999999);$account->descripcion=$label;$account->save();return $account;
    }

    protected function invoice($payment='contado',$retention=0)
    {
        $doc=ComprasDocEncabezado::create(['core_empresa_id'=>$this->company,'core_tipo_transaccion_id'=>25,
            'core_tipo_doc_app_id'=>App\Core\TipoDocApp::where('estado','Activo')->firstOrFail()->id,
            'consecutivo'=>99999001,'fecha'=>'2026-11-21','fecha_recepcion'=>'2026-11-21','fecha_vencimiento'=>'2026-12-21',
            'core_tercero_id'=>$this->provider->core_tercero_id,'proveedor_id'=>$this->provider->id,'forma_pago'=>$payment,
            'cta_x_pagar_id'=>$payment==='credito'?$this->payable->id:null,'sincronizado_bot'=>1,'valor_total'=>999999,
            'estado'=>'Activo','descripcion'=>'Factura importada de prueba','creado_por'=>Auth::user()->email,
            'modificado_por'=>'','entrada_almacen_id'=>'','doc_proveedor_prefijo'=>'BOT','doc_proveedor_consecutivo'=>'PRUEBA',
            'cotizacion_id'=>0,'compras_doc_relacionado_id'=>0,'comprador_id'=>0]);
        ComprasDocRegistro::create(['compras_doc_encabezado_id'=>$doc->id,'inv_producto_id'=>$this->product->id,'inv_motivo_id'=>0,
            'precio_unitario'=>59.5,'cantidad'=>2,'precio_total'=>119,'base_impuesto'=>100,'tasa_impuesto'=>19,'valor_impuesto'=>19,
            'tasa_descuento'=>0,'valor_total_descuento'=>0,'cantidad_recibida'=>0,'cantidad_devuelta'=>0,
            'contab_retencion_id'=>0,'valor_retencion'=>$retention,'tasa_retencion'=>0,'base_retencion'=>null,
            'estado'=>'Activo','creado_por'=>Auth::user()->email,'modificado_por'=>'']);
        return $doc;
    }

    protected function payments($cash=40,$bank=79)
    {
        return [
            ['teso_medio_recaudo_id'=>$this->cashMedium->id,'teso_motivo_id'=>$this->motive->id,'teso_caja_id'=>$this->box->id,'teso_cuenta_bancaria_id'=>0,'valor_recaudo'=>$cash],
            ['teso_medio_recaudo_id'=>$this->bankMedium->id,'teso_motivo_id'=>$this->motive->id,'teso_caja_id'=>0,'teso_cuenta_bancaria_id'=>$this->bank->id,'valor_recaudo'=>$bank]
        ];
    }

    protected function key($doc)
    {
        return ['core_empresa_id'=>$doc->core_empresa_id,'core_tipo_transaccion_id'=>$doc->core_tipo_transaccion_id,
            'core_tipo_doc_app_id'=>$doc->core_tipo_doc_app_id,'consecutivo'=>$doc->consecutivo];
    }

    public function test_contado_mixto_genera_entrada_compra_contabilidad_y_dos_pagos()
    {
        $doc=$this->invoice();$service=new CompraConfirmationService();$service->confirm($doc,$this->payments());$doc=$doc->fresh();
        $this->assertEquals(119,$doc->valor_total);$this->assertNotEmpty($doc->entrada_almacen_id);
        $this->assertEquals(1,InvDocRegistro::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->count());
        $this->assertEquals(100,InvDocRegistro::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->sum('costo_total'));
        $this->assertEquals(1,ComprasMovimiento::where($this->key($doc))->count());
        $this->assertEquals(2,TesoMovimiento::where($this->key($doc))->count());
        $this->assertEquals(-119,TesoMovimiento::where($this->key($doc))->sum('valor_movimiento'));
        $this->assertEquals(2,TesoMovimiento::where($this->key($doc))->where('teso_motivo_id',$this->motive->id)->count());
        $this->assertEquals(119,ContabMovimiento::where($this->key($doc))->sum('valor_debito'));
        $this->assertEquals(-119,ContabMovimiento::where($this->key($doc))->sum('valor_credito'));
        $bank=ContabMovimiento::where($this->key($doc))->where('contab_cuenta_id',$this->bankAccount->id)->firstOrFail();
        $this->assertEquals(-79,$bank->valor_credito);$this->assertEquals($this->bank->id,$bank->teso_cuenta_bancaria_id);
        $this->assertEquals(0,App\CxP\CxpMovimiento::where($this->key($doc))->count());
        $before=TesoMovimiento::where($this->key($doc))->count();
        try{$service->confirm($doc,$this->payments());$this->fail('Debió rechazar confirmación repetida');}catch(Exception $e){$this->assertContains('ya tiene movimientos',$e->getMessage());}
        $this->assertEquals($before,TesoMovimiento::where($this->key($doc))->count());
    }

    public function test_servicio_confirmado_con_dos_pagos_no_genera_movimientos_de_inventario()
    {
        $this->assertSame('servicio', $this->product->tipo);
        $doc = $this->invoice();
        $movimientos = InvMovimiento::count();
        (new CompraConfirmationService())->confirm($doc, $this->payments());
        $this->assertEquals($movimientos, InvMovimiento::count());
        $this->assertEquals(2, TesoMovimiento::where($this->key($doc))->count());
        $this->assertEquals(1, ComprasMovimiento::where($this->key($doc))->count());
    }

    public function test_item_sin_mapear_informa_la_linea_y_no_genera_entrada_ni_pagos()
    {
        $doc = $this->invoice();
        $linea = $doc->lineas_registros()->first();
        $linea->inv_producto_id = 0;
        $linea->save();
        $entradas = InvDocEncabezado::count();
        try {
            (new CompraConfirmationService())->confirm($doc, $this->payments());
            $this->fail('Debe exigir asociar el producto o servicio.');
        } catch (Exception $e) {
            $this->assertContains('La línea ' . $linea->id . ' está pendiente de mapear', $e->getMessage());
        }
        $this->assertEquals($entradas, InvDocEncabezado::count());
        $this->assertEquals(0, TesoMovimiento::where($this->key($doc))->count());
    }

    public function test_confirmacion_impone_motivo_configurado_aunque_el_cliente_envie_otro()
    {
        $doc = $this->invoice();
        $pagos = $this->payments();
        foreach ($pagos as &$pago) $pago['teso_motivo_id'] = 999999;
        unset($pago);
        (new CompraConfirmationService())->confirm($doc, $pagos);
        $this->assertEquals(2, TesoMovimiento::where($this->key($doc))
            ->where('teso_motivo_id', $this->motive->id)->count());
    }

    public function test_motivo_configurado_invalido_impide_confirmar_sin_crear_entrada()
    {
        config(['tesoreria.motivo_tesoreria_compras_contado' => 0]);
        $doc = $this->invoice();
        $entradas = InvDocEncabezado::count();
        try {
            (new CompraConfirmationService())->confirm($doc, $this->payments());
            $this->fail('Debe exigir el motivo configurado.');
        } catch (InvalidArgumentException $e) {
            $this->assertContains('Configure un motivo activo', $e->getMessage());
        }
        $this->assertEquals($entradas, InvDocEncabezado::count());
    }

    public function test_cufe_duplicado_preexistente_impide_generar_entrada()
    {
        $doc = $this->invoice();
        $doc->cufe = 'cufe-duplicado-preexistente';
        $doc->sincronizado_bot = true;
        $doc->save();
        $otro = $doc->replicate();
        $otro->consecutivo++;
        $otro->save();
        $entradas = InvDocEncabezado::count();
        try {
            (new CompraConfirmationService())->confirm($doc, $this->payments());
            $this->fail('Debe rechazar un CUFE duplicado.');
        } catch (Exception $e) {
            $this->assertContains('mismo CUFE', $e->getMessage());
        }
        $this->assertEquals($entradas, InvDocEncabezado::count());
        $this->assertEmpty($doc->fresh()->entrada_almacen_id);
    }

    public function test_reimportacion_de_cufe_existente_sin_log_no_duplica_factura_ni_entrada()
    {
        $doc = $this->invoice();
        $doc->cufe = 'bot-cufe-prueba-antiduplicado';
        $doc->save();
        (new CompraConfirmationService())->confirm($doc, $this->payments());
        $facturas = ComprasDocEncabezado::count();
        $entradas = InvDocEncabezado::count();
        $payload = ['data' => [
            ['cufe' => $doc->cufe, 'invoice_data' => ['invoice' => []]],
            ['cufe' => $doc->cufe, 'invoice_data' => ['invoice' => []]],
        ]];
        $resultado = (new App\Compras\Services\SyncFacturaCompraService())->sincronizar(
            $payload, $this->company, Auth::user()->email
        );
        $this->assertEquals(2, $resultado['duplicadas']);
        $this->assertEquals(0, $resultado['fallidas']);
        $this->assertEquals($facturas, ComprasDocEncabezado::count());
        $this->assertEquals($entradas, InvDocEncabezado::count());
        try {
            (new CompraConfirmationService())->confirm($doc, $this->payments());
            $this->fail('Debe rechazar una segunda confirmación.');
        } catch (Exception $e) {
            $this->assertContains('ya tiene movimientos', $e->getMessage());
        }
        $this->assertEquals($entradas, InvDocEncabezado::count());
    }

    public function test_producto_genera_existencia_y_asientos_de_entrada_balanceados()
    {
        $this->product->tipo='producto';$this->product->save();$doc=$this->invoice();
        (new CompraConfirmationService())->confirm($doc,$this->payments());$doc=$doc->fresh();
        $this->assertEquals(2,InvMovimiento::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->sum('cantidad'));
        $this->assertEquals(100,InvMovimiento::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->sum('costo_total'));
        $entry=InvDocEncabezado::findOrFail($doc->entrada_almacen_id);
        $this->assertEquals(0,ContabMovimiento::where($this->key($entry))->sum('valor_saldo'),'',0.01);
    }

    public function test_confirmacion_y_store_generan_los_mismos_importes_y_cuentas()
    {
        $doc=$this->invoice();(new CompraConfirmationService())->confirm($doc,$this->payments());$doc=$doc->fresh();
        $motivo=App\Inventarios\InvMotivo::where('core_empresa_id',$this->company)->where('core_tipo_transaccion_id',35)
            ->where('estado','Activo')->where('movimiento','entrada')->orderBy('id')->firstOrFail();
        $pagos=[];
        foreach($this->payments() as $p)$pagos[]=[
            'teso_medio_recaudo_id'=>$p['teso_medio_recaudo_id'].'-Medio','teso_motivo_id'=>$p['teso_motivo_id'].'-Motivo',
            'teso_caja_id'=>$p['teso_caja_id'].'-Caja','teso_cuenta_bancaria_id'=>$p['teso_cuenta_bancaria_id'].'-Banco','valor'=>'$'.$p['valor_recaudo']];
        $pagos[]=['teso_medio_recaudo_id'=>'','valor'=>'$119'];
        $line=['inv_motivo_id'=>$motivo->id,'inv_producto_id'=>$this->product->id,'inv_bodega_id'=>$this->provider->inv_bodega_id,
            'cantidad'=>2,'costo_unitario'=>50,'costo_total'=>100,'precio_unitario'=>59.5,'precio_total'=>119,
            'base_impuesto'=>100,'tasa_impuesto'=>19,'valor_impuesto'=>19,'tasa_descuento'=>0,'valor_total_descuento'=>0,
            'contab_retencion_id'=>0,'tasa_retencion'=>0,'valor_retencion'=>0];
        $request=new Illuminate\Http\Request([
            'core_empresa_id'=>$this->company,'core_tipo_transaccion_id'=>25,'core_tipo_doc_app_id'=>$doc->core_tipo_doc_app_id,
            'core_tercero_id'=>$this->provider->core_tercero_id,'proveedor_id'=>$this->provider->id,'comprador_id'=>0,
            'clase_proveedor_id'=>$this->provider->clase_proveedor_id,'forma_pago'=>'contado','liquida_impuestos'=>1,
            'inv_bodega_id'=>$this->provider->inv_bodega_id,'fecha'=>'2026-11-21','fecha_recepcion'=>'2026-11-21','fecha_vencimiento'=>'2026-12-21',
            'descripcion'=>'Store comparación Bot','doc_proveedor_prefijo'=>'PRUEBA','doc_proveedor_consecutivo'=>'STORE',
            'estado'=>'Activo','creado_por'=>Auth::user()->email,'modificado_por'=>'','cotizacion_id'=>0,'compras_doc_relacionado_id'=>0,
            'url_id'=>9,'url_id_modelo'=>159,'url_id_transaccion'=>25,'reteica_retencion_id'=>0,
            'lineas_registros'=>json_encode([$line]),'lineas_registros_medios_recaudo'=>json_encode($pagos)]);
        $response=app(App\Http\Controllers\Compras\CompraController::class)->store($request);
        $this->assertEquals(302,$response->getStatusCode());
        $normal=ComprasDocEncabezado::where('descripcion','Store comparación Bot')->firstOrFail();
        $this->assertEquals($normal->valor_total,$doc->valor_total);
        $ledger=function($document){return ContabMovimiento::where($this->key($document))->select('contab_cuenta_id',DB::raw('SUM(valor_debito) debito'),DB::raw('SUM(valor_credito) credito'))->groupBy('contab_cuenta_id')->orderBy('contab_cuenta_id')->get()->toArray();};
        $this->assertEquals($ledger($normal),$ledger($doc));
        $payments=function($document){return TesoMovimiento::where($this->key($document))->select('teso_medio_recaudo_id','teso_caja_id','teso_cuenta_bancaria_id','valor_movimiento')->orderBy('teso_medio_recaudo_id')->get()->toArray();};
        $this->assertEquals($payments($normal),$payments($doc));
        $this->assertEquals(InvDocRegistro::where('inv_doc_encabezado_id',$normal->entrada_almacen_id)->sum('costo_total'),InvDocRegistro::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->sum('costo_total'));
    }

    protected function registrarPermisoAnulacion()
    {
        require_once base_path('database/migrations/2026_12_14_000001_register_compras_invoice_void_permission.php');
        $migracion = new RegisterComprasInvoiceVoidPermission(); $migracion->up();
        return $migracion;
    }

    protected function showCompra($doc)
    {
        $response = $this->call('GET','/compras/'.$doc->id.'?id=9&id_modelo=159&id_transaccion=25');
        $this->assertEquals(200,$response->getStatusCode());
        return $response->getContent();
    }

    public function test_permiso_anular_oculta_boton_y_formulario_y_rechaza_post_sin_cambios()
    {
        $doc = $this->facturaEditable();
        $this->assertFalse(ComprasDocEncabezado::usuarioPuedeAnular());
        $html = $this->showCompra($doc);
        $this->assertNotContains('id="btn_anular"',$html);
        $this->assertNotContains('id="form_anular"',$html);
        $antes = $this->snapshotEdicion($doc);
        $response = $this->call('POST','/compras_anular_factura',['factura_id'=>$doc->id,'anular_entrada_almacen'=>1]);
        $this->assertEquals(403,$response->getStatusCode());
        $this->assertSame($antes,$this->snapshotEdicion($doc));
    }

    public function asignacionesPermisoAnular()
    {
        return [[false],[true]];
    }

    /** @dataProvider asignacionesPermisoAnular */
    public function test_permiso_anular_asignado_habilita_boton_y_accion($porRol)
    {
        $doc = $this->facturaEditable();
        $this->registrarPermisoAnulacion();
        $permiso = Spatie\Permission\Models\Permission::where('name',ComprasDocEncabezado::PERMISO_ANULAR_FACTURAS)->firstOrFail();
        if ($porRol) {
            $rol = Spatie\Permission\Models\Role::firstOrFail()->replicate();
            $rol->name = 'Anulación de compras prueba'; $rol->save(); $rol->givePermissionTo($permiso);
            Auth::user()->assignRole($rol);
        } else Auth::user()->givePermissionTo($permiso);
        Auth::user()->load(['roles','permissions']);
        $this->assertTrue(ComprasDocEncabezado::usuarioPuedeAnular());
        $html = $this->showCompra($doc);
        $this->assertContains('id="btn_anular"',$html);
        $this->assertContains('id="form_anular"',$html);
        $entradaId = $doc->entrada_almacen_id;
        $response = app(App\Http\Controllers\Compras\CompraController::class)->anular_factura(new Illuminate\Http\Request([
            'factura_id'=>$doc->id,'anular_entrada_almacen'=>0,
        ]));
        $this->assertEquals(302,$response->getStatusCode());
        $this->assertEquals('Anulado',$doc->fresh()->estado);
        $this->assertEquals('Pendiente',InvDocEncabezado::find($entradaId)->estado);
        $this->assertEquals(0,ComprasMovimiento::where($this->key($doc))->count());
        $this->assertEquals(0,ContabMovimiento::where($this->key($doc))->count());
        $this->assertEquals(0,App\CxP\CxpMovimiento::where($this->key($doc))->count());
        $this->assertNotContains('id="btn_anular"',$this->showCompra($doc));
    }

    public function test_migracion_permiso_anular_sincroniza_perfiles_administrativos_sin_duplicar_ni_quitar_permisos()
    {
        $roles = [];
        foreach (['SuperAdmin','Administrador','Perfil sin anulación de prueba'] as $name) {
            $rol = Spatie\Permission\Models\Role::where('name',$name)->first();
            if (!$rol) {
                $rol = Spatie\Permission\Models\Role::firstOrFail()->replicate();
                $rol->name = $name; $rol->save();
            }
            $roles[$name] = $rol;
        }
        $otroPermiso = Spatie\Permission\Models\Permission::where('name',App\Compras\Services\EdicionLineaCompraService::PERMISO_EDITAR_CREDITO)->firstOrFail();
        foreach ($roles as $rol) {
            if (!DB::table('role_has_permissions')->where('role_id',$rol->id)->where('permission_id',$otroPermiso->id)->exists()) {
                $rol->givePermissionTo($otroPermiso);
            }
        }
        $usuarios = DB::table('user_has_permissions')->count();
        $migracion = $this->registrarPermisoAnulacion();
        $permiso = Spatie\Permission\Models\Permission::where('name',ComprasDocEncabezado::PERMISO_ANULAR_FACTURAS)->firstOrFail();
        $this->assertEquals(9,$permiso->core_app_id); $this->assertEquals(159,$permiso->modelo_id);
        foreach ($roles as $name=>$rol) {
            $esperado = $name !== 'Perfil sin anulación de prueba';
            $this->assertEquals($esperado,DB::table('role_has_permissions')->where('role_id',$rol->id)->where('permission_id',$permiso->id)->exists());
            $this->assertTrue(DB::table('role_has_permissions')->where('role_id',$rol->id)->where('permission_id',$otroPermiso->id)->exists());
            $usuario = Auth::user()->replicate();
            $usuario->email = 'anulacion-rol-'.$rol->id.'@appsiel.test'; $usuario->save(); $usuario->assignRole($rol);
            $this->assertEquals($esperado,ComprasDocEncabezado::usuarioPuedeAnular($usuario->fresh()));
        }
        // Una segunda ejecución completa asignaciones faltantes sin duplicar las existentes.
        DB::table('role_has_permissions')->where('role_id',$roles['Administrador']->id)->where('permission_id',$permiso->id)->delete();
        $migracion->up(); $migracion->up();
        $this->assertEquals(1,DB::table('permissions')->where('name',$permiso->name)->count());
        $this->assertEquals($permiso->id,DB::table('permissions')->where('name',$permiso->name)->value('id'));
        $this->assertEquals(2,DB::table('role_has_permissions')->where('permission_id',$permiso->id)->count());
        $this->assertEquals($usuarios,DB::table('user_has_permissions')->count());
        Auth::user()->givePermissionTo($permiso);
        $migracion->down();
        $this->assertEquals(0,DB::table('permissions')->where('name',$permiso->name)->count());
        $this->assertEquals(0,DB::table('user_has_permissions')->where('permission_id',$permiso->id)->count());
        $this->assertEquals(0,DB::table('role_has_permissions')->where('permission_id',$permiso->id)->count());
        $this->assertTrue(DB::table('role_has_permissions')->where('role_id',$roles['Administrador']->id)->where('permission_id',$otroPermiso->id)->exists());
    }

    protected function registrarPermisosEdicion()
    {
        require_once base_path('database/migrations/2026_12_10_000001_register_compras_line_edit_block_permissions.php');
        $migracion = new RegisterComprasLineEditBlockPermissions();
        $migracion->up();
        return $migracion;
    }

    public function test_migracion_registra_dos_permisos_sin_asignarlos_y_es_idempotente()
    {
        $roles = DB::table('role_has_permissions')->count();
        $usuarios = DB::table('user_has_permissions')->count();
        $migracion = $this->registrarPermisosEdicion();
        $names = [App\Compras\Services\EdicionLineaCompraService::PERMISO_EDITAR_CONTADO,
            App\Compras\Services\EdicionLineaCompraService::PERMISO_EDITAR_CREDITO];
        $ids = DB::table('permissions')->whereIn('name',$names)->orderBy('name')->lists('id');
        $this->assertCount(2,$ids);
        $this->assertEquals($roles,DB::table('role_has_permissions')->count());
        $this->assertEquals($usuarios,DB::table('user_has_permissions')->count());
        $permiso = Spatie\Permission\Models\Permission::where('name',$names[1])->first();
        $migracion->up();
        $this->assertEquals($ids,DB::table('permissions')->whereIn('name',$names)->orderBy('name')->lists('id'));
        $this->assertTrue(DB::table('user_has_permissions')->where('permission_id',$permiso->id)->where('user_id',Auth::id())->exists());
        $migracion->down();
        $this->assertEquals(0,DB::table('permissions')->whereIn('name',$names)->count());
        $this->assertEquals(0,DB::table('user_has_permissions')->whereIn('permission_id',$ids)->count());
    }

    public function modalidadesBloqueoEdicion()
    {
        return [['credito',false],['credito',true],['contado',false],['contado',true]];
    }

    /** @dataProvider modalidadesBloqueoEdicion */
    public function test_show_oculta_botones_sin_permiso_y_protege_formulario_y_guardado($forma, $porRol)
    {
        if ($forma === 'credito') $doc = $this->facturaEditable();
        else {
            $doc = $this->invoice();
            (new CompraConfirmationService())->confirm($doc,$this->payments());
            $doc = $doc->fresh();
        }
        $permiso = Spatie\Permission\Models\Permission::where('name','compras_bloquear_edicion_lineas_'.$forma)->firstOrFail();
        Auth::user()->revokePermissionTo($permiso);
        Auth::user()->load(['roles','permissions']);
        $service = new App\Compras\Services\EdicionLineaCompraService();
        $this->assertContains('No tiene permiso',$service->motivoBloqueo($doc));
        $this->assertNotContains('btn_editar_registro',$this->htmlLineas($doc));
        Input::replace(['linea_registro_id'=>$doc->lineas_registros()->first()->id]);
        $form = app(App\Http\Controllers\Compras\CompraController::class)->get_formulario_edit_registro();
        $this->assertEquals(403,$form->getStatusCode());
        $antes = $this->snapshotEdicion($doc);
        $this->guardarEdicion($doc);
        $this->assertContains('No tiene permiso',session('mensaje_error'));
        $this->assertSame($antes,$this->snapshotEdicion($doc));
        if ($porRol) {
            $rol = Spatie\Permission\Models\Role::firstOrFail()->replicate();
            $rol->name = 'Edición líneas compras prueba'; $rol->save();
            $rol->givePermissionTo($permiso);
            Auth::user()->assignRole($rol);
        } else Auth::user()->givePermissionTo($permiso);
        Auth::user()->load(['roles','permissions']);
        if ($forma === 'contado') {
            $this->assertContains('pagos aplicados',$service->motivoBloqueo($doc));
            $this->assertNotContains('btn_editar_registro',$this->htmlLineas($doc));
        } else {
            $this->assertNull($service->motivoBloqueo($doc));
            $this->assertContains('btn_editar_registro',$this->htmlLineas($doc));
            $this->guardarEdicion($doc);
            $this->assertEquals(321.3,$doc->fresh()->valor_total,'',0.001);
        }
    }

    public function test_permiso_contado_no_habilita_credito_y_viceversa()
    {
        $doc = $this->facturaEditable();
        $credito = Spatie\Permission\Models\Permission::where('name',App\Compras\Services\EdicionLineaCompraService::PERMISO_EDITAR_CREDITO)->firstOrFail();
        $contadoPermiso = Spatie\Permission\Models\Permission::where('name',App\Compras\Services\EdicionLineaCompraService::PERMISO_EDITAR_CONTADO)->firstOrFail();
        Auth::user()->revokePermissionTo($credito); Auth::user()->load(['roles','permissions']);
        $service = new App\Compras\Services\EdicionLineaCompraService();
        $this->assertContains('No tiene permiso',$service->motivoBloqueo($doc));
        $this->assertNotContains('btn_editar_registro',$this->htmlLineas($doc));
        Auth::user()->givePermissionTo($credito); Auth::user()->revokePermissionTo($contadoPermiso);
        Auth::user()->load(['roles','permissions']);
        $this->assertNull($service->motivoBloqueo($doc));
        $this->assertContains('btn_editar_registro',$this->htmlLineas($doc));
        $contado = clone $doc; $contado->forma_pago = 'contado';
        $this->assertContains('No tiene permiso',$service->motivoBloqueo($contado));
    }

    public function test_show_no_muestra_edicion_si_el_permiso_no_esta_registrado()
    {
        $doc = $this->facturaEditable();
        $permiso = Spatie\Permission\Models\Permission::where('name',App\Compras\Services\EdicionLineaCompraService::PERMISO_EDITAR_CREDITO)->firstOrFail();
        Auth::user()->revokePermissionTo($permiso); $permiso->delete();
        Auth::user()->load(['roles','permissions']);
        $this->assertNotContains('btn_editar_registro',$this->htmlLineas($doc));
    }

    protected function facturaEditable($esProducto = true)
    {
        if ($esProducto) { $this->product->tipo = 'producto'; $this->product->save(); }
        $doc = $this->invoice('credito');
        (new CompraConfirmationService())->confirm($doc);
        return $doc->fresh();
    }

    protected function snapshotEdicion($doc)
    {
        return json_encode([
            $doc->fresh()->toArray(), $doc->lineas_registros()->get()->toArray(),
            ComprasMovimiento::where($this->key($doc))->get()->toArray(),
            ContabMovimiento::where($this->key($doc))->get()->toArray(),
            App\CxP\CxpMovimiento::where($this->key($doc))->get()->toArray(),
            InvDocRegistro::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->get()->toArray(),
            InvMovimiento::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->get()->toArray(),
            ContabMovimiento::where($this->key(InvDocEncabezado::find($doc->entrada_almacen_id)))->get()->toArray(),
            $this->product->fresh()->toArray(),
        ]);
    }

    protected function guardarEdicion($doc, $cantidad = 3, $precio = 119, $descuento = 10)
    {
        return app(App\Http\Controllers\Compras\CompraController::class)->doc_registro_guardar(new Illuminate\Http\Request([
            'linea_factura_id'=>$doc->lineas_registros()->first()->id,'cantidad'=>$cantidad,'precio_unitario'=>$precio,
            'tasa_descuento'=>$descuento,'valor_total_descuento'=>999999,'id'=>9,'id_modelo'=>159,'id_transaccion'=>25,
        ]));
    }

    public function test_edicion_reconstruye_total_y_credito_sin_depender_del_encabezado_anterior()
    {
        $doc = $this->facturaEditable();
        $doc->update(['valor_total'=>999999]);
        $response = $this->guardarEdicion($doc);
        $this->assertEquals(302,$response->getStatusCode());
        $this->assertNotEmpty(session('flash_message'));
        $this->assertEquals(321.3,$doc->fresh()->valor_total,'',0.001);
        $linea = $doc->lineas_registros()->first();
        $this->assertEquals(3,$linea->cantidad);
        $this->assertEquals(321.3,$linea->precio_total,'',0.001);
        $this->assertEquals(270,$linea->base_impuesto,'',0.001);
        $this->assertEquals(35.7,$linea->valor_total_descuento,'No confía en el descuento oculto',0.001);
        $this->assertContains('$270',$this->htmlLineas($doc));
        $this->assertNotContains('$234',$this->htmlLineas($doc));
        $this->assertEquals(321.3,ComprasMovimiento::where($this->key($doc))->sum('precio_total'),'',0.001);
        $this->assertEquals(321.3,App\CxP\CxpMovimiento::where($this->key($doc))->where('core_tercero_id',$doc->core_tercero_id)->sum('saldo_pendiente'),'',0.001);
        $this->assertEquals(321.3,ContabMovimiento::where($this->key($doc))->sum('valor_debito'),'',0.001);
        $this->assertEquals(-321.3,ContabMovimiento::where($this->key($doc))->sum('valor_credito'),'',0.001);
        $this->assertEquals(270,InvDocRegistro::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->sum('costo_total'),'',0.001);
        $this->assertEquals(270,InvMovimiento::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->sum('costo_total'),'',0.001);
        $entrada = InvDocEncabezado::find($doc->entrada_almacen_id);
        $this->assertEquals(0,ContabMovimiento::where($this->key($entrada))->sum('valor_saldo'),'',0.001);
        $this->guardarEdicion($doc);
        $this->assertEquals(321.3,$doc->fresh()->valor_total,'Reintentar no acumula el ajuste',0.001);
        $this->assertEquals(1,InvMovimiento::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->count());
    }

    public function test_edicion_descuento_total_y_reedicion_conservan_asientos_identificables()
    {
        $doc = $this->facturaEditable();
        $this->guardarEdicion($doc,2,119,100);
        $this->assertEquals(0,$doc->fresh()->valor_total);
        $this->guardarEdicion($doc,2,119,0);
        $this->assertEmpty(session('mensaje_error'),session('mensaje_error'));
        $this->assertEquals(238,$doc->fresh()->valor_total);
        $this->assertEquals(0,ContabMovimiento::where($this->key($doc))->sum('valor_saldo'),'',0.001);
    }

    public function test_edicion_servicio_actualiza_compra_sin_crear_movimiento_fisico()
    {
        $doc = $this->facturaEditable(false);
        $this->guardarEdicion($doc);
        $this->assertEquals(321.3,$doc->fresh()->valor_total,'',0.001);
        $this->assertEquals(0,InvMovimiento::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->count());
    }

    public function test_edicion_revierte_todas_las_afectaciones_si_el_balance_final_falla()
    {
        $doc = $this->facturaEditable();
        $extra = ContabMovimiento::where($this->key($doc))->where('valor_debito','>',0)->first()->replicate();
        $extra->inv_producto_id = 0; $extra->valor_debito = 5; $extra->valor_saldo = 5; $extra->save();
        $antes = $this->snapshotEdicion($doc);
        $this->guardarEdicion($doc);
        $this->assertContains('descuadrado',session('mensaje_error'));
        $this->assertSame($antes,$this->snapshotEdicion($doc));
    }

    public function test_edicion_rechaza_movimiento_faltante_sin_cambios_parciales()
    {
        $doc = $this->facturaEditable();
        InvMovimiento::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->delete();
        $antes = $this->snapshotEdicion($doc);
        $this->guardarEdicion($doc);
        $this->assertContains('movimiento de inventario',session('mensaje_error'));
        $this->assertSame($antes,$this->snapshotEdicion($doc));
    }

    public function test_edicion_caso_90_a_93_5_kg_no_duplica_la_diferencia_de_80500()
    {
        $this->product->tipo = 'producto'; $this->product->save();
        $this->provider->liquida_impuestos = 0; $this->provider->save();
        $doc = $this->invoice('credito');
        $doc->lineas_registros()->update(['cantidad'=>90,'precio_unitario'=>23000,'precio_total'=>2070000,
            'base_impuesto'=>2070000,'valor_impuesto'=>0,'tasa_impuesto'=>0]);
        (new CompraConfirmationService())->confirm($doc);
        $doc = $doc->fresh();
        $doc->update(['valor_total'=>2150500]);
        $this->guardarEdicion($doc,93.5,23000,0);
        $this->assertEquals(2150500,$doc->fresh()->valor_total);
        $this->assertEquals(2150500,$doc->lineas_registros()->sum('precio_total'));
        $this->assertEquals(2150500,App\CxP\CxpMovimiento::where($this->key($doc))->sum('valor_documento'));
        $this->assertEquals(-2150500,ContabMovimiento::where($this->key($doc))->sum('valor_credito'));
        $this->assertEquals(2150500,InvMovimiento::where('inv_doc_encabezado_id',$doc->entrada_almacen_id)->sum('costo_total'));
        $this->assertEquals(0,ContabMovimiento::where($this->key($doc))->sum('valor_saldo'));
    }

    public function test_edicion_conserva_retencion_confirmada_y_actualiza_solo_cxp_del_proveedor()
    {
        config(['compras.maneja_retenciones_fuente'=>1]);
        $tercero = App\Core\Tercero::firstOrFail()->replicate(); $tercero->save();
        config(['contabilidad.tercero_dian_id'=>$tercero->id]);
        $ret = App\Contabilidad\Retencion::firstOrFail()->replicate();
        $ret->cta_compras_id = $this->account('Retefuente edición')->id;
        $ret->tasa_retencion = 2.5; $ret->estado = 'Activo'; $ret->save();
        $doc = $this->invoice('credito',2.5);
        $doc->lineas_registros()->update(['contab_retencion_id'=>$ret->id,'tasa_retencion'=>2.5,'base_retencion'=>100]);
        (new CompraConfirmationService())->confirm($doc); $doc = $doc->fresh();
        $this->guardarEdicion($doc);
        $this->assertEquals(321.3,$doc->fresh()->valor_total,'',0.001);
        $this->assertEquals(318.8,App\CxP\CxpMovimiento::where($this->key($doc))->where('core_tercero_id',$doc->core_tercero_id)->sum('saldo_pendiente'),'',0.001);
        $this->assertEquals(2.5,App\CxP\CxpMovimiento::where($this->key($doc))->where('core_tercero_id',$tercero->id)->sum('saldo_pendiente'),'',0.001);
        $this->assertEquals(100,$doc->lineas_registros()->first()->base_retencion);
        $this->assertEquals(0,ContabMovimiento::where($this->key($doc))->sum('valor_saldo'),'',0.001);
    }

    public function test_edicion_no_admite_cantidad_cero_ni_descuento_fuera_de_rango()
    {
        $doc = $this->facturaEditable(); $antes = $this->snapshotEdicion($doc);
        foreach ([[0,119,0],[3,119,101],[3,-1,0]] as $valores) {
            try { $this->guardarEdicion($doc,$valores[0],$valores[1],$valores[2]); $this->fail('Debe validar los números.'); }
            catch (Illuminate\Validation\ValidationException $e) {}
            $this->assertSame($antes,$this->snapshotEdicion($doc));
        }
    }

    public function test_cxp_pagada_sin_abono_auxiliar_tambien_bloquea_edicion()
    {
        $doc = $this->facturaEditable();
        App\CxP\CxpMovimiento::where($this->key($doc))->update(['valor_pagado'=>10,'saldo_pendiente'=>109]);
        $antes = $this->snapshotEdicion($doc);
        $this->guardarEdicion($doc);
        $this->assertContains('pagos aplicados',session('mensaje_error'));
        $this->assertNotContains('btn_editar_registro',$this->htmlLineas($doc));
        $this->assertSame($antes,$this->snapshotEdicion($doc));
    }

    protected function htmlLineas($doc)
    {
        return view('compras.incluir.documento_vista',[
            'doc_encabezado'=>ComprasDocEncabezado::get_registro_impresion($doc->id),
            'doc_registros'=>ComprasDocRegistro::get_registros_impresion($doc->id),
            'docs_relacionados'=>['',false],'valor_retenciones'=>0,
        ])->render();
    }

    public function test_pago_cxp_oculta_edicion_y_bloquea_get_y_guardado()
    {
        $doc = $this->facturaEditable();
        $this->assertContains('btn_editar_registro',$this->htmlLineas($doc));
        Input::replace(['linea_registro_id'=>$doc->lineas_registros()->first()->id,'id'=>9,'id_modelo'=>159,'id_transaccion'=>25]);
        $form = app(App\Http\Controllers\Compras\CompraController::class)->get_formulario_edit_registro();
        $this->assertContains('form_edit',$form);
        App\CxP\CxpAbono::create($this->key($doc)+['doc_cxp_transacc_id'=>$doc->core_tipo_transaccion_id,
            'doc_cxp_tipo_doc_id'=>$doc->core_tipo_doc_app_id,'doc_cxp_consecutivo'=>$doc->consecutivo,
            'core_tercero_id'=>$doc->core_tercero_id,'fecha'=>$doc->fecha,'abono'=>10]);
        $this->assertNotContains('btn_editar_registro',$this->htmlLineas($doc));
        $antes = $this->snapshotEdicion($doc);
        $this->guardarEdicion($doc);
        $this->assertContains('pagos aplicados',session('mensaje_error'));
        $this->assertSame($antes,$this->snapshotEdicion($doc));
        Input::replace(['linea_registro_id'=>$doc->lineas_registros()->first()->id]);
        $response = app(App\Http\Controllers\Compras\CompraController::class)->get_formulario_edit_registro();
        $this->assertEquals(403,$response->getStatusCode());
    }

    public function test_notas_activas_ocultan_edicion_y_bloquean_guardado()
    {
        $doc = $this->facturaEditable();
        foreach ([36,61,62] as $tipo) {
            $nota = $doc->replicate(); $nota->core_tipo_transaccion_id = $tipo;
            $nota->compras_doc_relacionado_id = $doc->id; $nota->save();
            $this->assertNotContains('btn_editar_registro',$this->htmlLineas($doc));
            $antes = $this->snapshotEdicion($doc);
            $this->guardarEdicion($doc);
            $this->assertContains('notas asociadas',session('mensaje_error'));
            $this->assertSame($antes,$this->snapshotEdicion($doc));
            $nota->update(['estado'=>'Anulado']);
            $this->assertContains('btn_editar_registro',$this->htmlLineas($doc));
        }
    }

    public function test_pago_contado_oculta_botones_y_bloquea_edicion()
    {
        $doc = $this->invoice(); (new CompraConfirmationService())->confirm($doc,$this->payments());
        $doc = $doc->fresh();
        $this->assertNotContains('btn_editar_registro',$this->htmlLineas($doc));
        $antes = $this->snapshotEdicion($doc);
        $this->guardarEdicion($doc);
        $this->assertContains('pagos aplicados',session('mensaje_error'));
        $this->assertSame($antes,$this->snapshotEdicion($doc));
    }

    public function frontendPayloadCases()
    {
        return [['screenshot','contado'],['screenshot','credito'],['discounted','contado'],['discounted','credito']];
    }

    /** @dataProvider frontendPayloadCases */
    public function test_json_del_create_conserva_importes_en_todas_las_afectaciones($caso, $forma)
    {
        // Este JSON lo genera y verifica compras_totales_test.js usando el serializador real.
        $fixtures = json_decode(file_get_contents(__DIR__.'/fixtures/compras_frontend_lineas.json'), true);
        $lineas = $fixtures[$caso];
        $this->provider->liquida_impuestos = $caso === 'screenshot' ? 0 : 1;
        $this->provider->save();
        $motivo = App\Inventarios\InvMotivo::where('core_empresa_id',$this->company)->where('core_tipo_transaccion_id',35)
            ->where('estado','Activo')->where('movimiento','entrada')->orderBy('id')->firstOrFail();
        foreach ($lineas as &$linea) {
            $producto = $this->product->replicate();
            $producto->tipo = 'producto';
            $producto->save();
            $linea['inv_producto_id'] = $producto->id;
            $linea['inv_motivo_id'] = $motivo->id;
            $linea['inv_bodega_id'] = $this->provider->inv_bodega_id;
        }
        unset($linea);
        $total = array_sum(array_column($lineas,'precio_total'));
        $base = array_sum(array_column($lineas,'base_impuesto'));
        $cantidad = array_sum(array_column($lineas,'cantidad'));
        $pagos = $forma === 'contado' ? [[
            'teso_medio_recaudo_id'=>$this->cashMedium->id.'-Medio','teso_motivo_id'=>$this->motive->id.'-Motivo',
            'teso_caja_id'=>$this->box->id.'-Caja','teso_cuenta_bancaria_id'=>'0-Banco','valor'=>'$'.$total
        ]] : [];
        $request = new Illuminate\Http\Request([
            'core_empresa_id'=>$this->company,'core_tipo_transaccion_id'=>25,
            'core_tipo_doc_app_id'=>App\Core\TipoDocApp::where('estado','Activo')->firstOrFail()->id,
            'core_tercero_id'=>$this->provider->core_tercero_id,'proveedor_id'=>$this->provider->id,'comprador_id'=>0,
            'clase_proveedor_id'=>$this->provider->clase_proveedor_id,'forma_pago'=>$forma,
            'cta_x_pagar_id'=>$forma === 'credito' ? $this->payable->id : null,
            'liquida_impuestos'=>$this->provider->liquida_impuestos,'inv_bodega_id'=>$this->provider->inv_bodega_id,
            'fecha'=>'2026-11-21','fecha_recepcion'=>'2026-11-21','fecha_vencimiento'=>'2026-12-21',
            'descripcion'=>'Regresión JSON create compras','doc_proveedor_prefijo'=>'PRUEBA','doc_proveedor_consecutivo'=>'FRONTEND',
            'estado'=>'Activo','creado_por'=>Auth::user()->email,'modificado_por'=>'','cotizacion_id'=>0,'compras_doc_relacionado_id'=>0,
            'url_id'=>9,'url_id_modelo'=>159,'url_id_transaccion'=>25,'reteica_retencion_id'=>0,
            'lineas_registros'=>json_encode($lineas),'lineas_registros_medios_recaudo'=>json_encode($pagos)
        ]);
        $response = app(App\Http\Controllers\Compras\CompraController::class)->store($request);
        $this->assertEquals(302,$response->getStatusCode());
        $doc = ComprasDocEncabezado::where('descripcion','Regresión JSON create compras')->firstOrFail();
        $entrada = InvDocEncabezado::findOrFail($doc->entrada_almacen_id);
        $this->assertEquals('Facturada',$entrada->estado);
        $this->assertEquals($total,$doc->valor_total,'Total del encabezado','0.01');
        $this->assertEquals(count($lineas),InvDocRegistro::where('inv_doc_encabezado_id',$entrada->id)->count());
        $this->assertEquals($cantidad,InvDocRegistro::where('inv_doc_encabezado_id',$entrada->id)->sum('cantidad'));
        $this->assertEquals($base,InvDocRegistro::where('inv_doc_encabezado_id',$entrada->id)->sum('costo_total'),'Costo de entrada',0.01);
        $this->assertEquals($cantidad,InvMovimiento::where('inv_doc_encabezado_id',$entrada->id)->sum('cantidad'));
        $this->assertEquals($base,InvMovimiento::where('inv_doc_encabezado_id',$entrada->id)->sum('costo_total'),'Costo de inventario',0.01);
        $this->assertEquals(count($lineas),ComprasMovimiento::where($this->key($doc))->count());
        $this->assertEquals($total,ComprasMovimiento::where($this->key($doc))->sum('precio_total'),'Movimiento de compras',0.01);
        $this->assertEquals($total,ComprasDocRegistro::where('compras_doc_encabezado_id',$doc->id)->sum('precio_total'),'Registros de compras',0.01);
        $this->assertEquals($base,ComprasDocRegistro::where('compras_doc_encabezado_id',$doc->id)->sum('base_impuesto'),'Base IVA',0.01);
        $this->assertEquals($total-$base,ComprasDocRegistro::where('compras_doc_encabezado_id',$doc->id)->sum('valor_impuesto'),'IVA',0.01);
        $this->assertEquals($total,ContabMovimiento::where($this->key($doc))->sum('valor_debito'),'Débitos',0.01);
        $this->assertEquals(-$total,ContabMovimiento::where($this->key($doc))->sum('valor_credito'),'Créditos',0.01);
        $this->assertEquals(0,ContabMovimiento::where($this->key($doc))->sum('valor_saldo'),'Contabilidad cuadrada',0.01);
        $this->assertEquals($forma === 'contado' ? -$total : 0,TesoMovimiento::where($this->key($doc))->sum('valor_movimiento'),'Tesorería',0.01);
        $this->assertEquals($forma === 'credito' ? $total : 0,App\CxP\DocumentosPendientes::where($this->key($doc))->sum('saldo_pendiente'),'CxP',0.01);
    }

    public function test_credito_genera_cxp_y_no_tesoreria()
    {
        $doc=$this->invoice('credito');(new CompraConfirmationService())->confirm($doc);$doc=$doc->fresh();
        $this->assertEquals(0,TesoMovimiento::where($this->key($doc))->count());
        $this->assertEquals(119,App\CxP\CxpMovimiento::where($this->key($doc))->sum('saldo_pendiente'));
        $this->assertEquals(119,App\CxP\DocumentosPendientes::where($this->key($doc))->sum('saldo_pendiente'));
        $this->assertEquals(-119,ContabMovimiento::where($this->key($doc))->where('contab_cuenta_id',$this->payable->id)->sum('valor_credito'));
    }

    public function test_monto_incorrecto_no_genera_entrada_ni_movimientos()
    {
        $doc=$this->invoice();$count=InvDocEncabezado::count();
        try{(new CompraConfirmationService())->confirm($doc,$this->payments(40,78));$this->fail('Debió fallar');}
        catch(InvalidArgumentException $e){$this->assertContains('no coincide',$e->getMessage());}
        $this->assertEquals($count,InvDocEncabezado::count());$this->assertEquals('', $doc->fresh()->entrada_almacen_id);
        $this->assertEquals(0,ComprasMovimiento::where($this->key($doc))->count());
        $this->assertEquals(0,TesoMovimiento::where($this->key($doc))->count());
    }

    public function test_sin_iva_conserva_el_precio_importado_completo()
    {
        $this->provider->liquida_impuestos=0;$this->provider->save();$doc=$this->invoice();
        (new CompraConfirmationService())->confirm($doc,$this->payments());$line=$doc->lineas_registros()->first();
        $this->assertEquals(119,$line->base_impuesto);$this->assertEquals(0,$line->valor_impuesto);
        $this->assertEquals(119,InvDocRegistro::where('inv_doc_encabezado_id',$doc->fresh()->entrada_almacen_id)->sum('costo_total'));
    }

    public function test_json_pago_unico_y_mixto_no_descarta_la_ultima_fila()
    {
        $service=new CompraConfirmationPaymentService();$rows=$this->payments();
        $this->assertCount(2,$service->fromJson(json_encode($rows)));$this->assertCount(1,$service->fromJson(json_encode([$rows[0]])));
        $legacy=[['teso_medio_recaudo_id'=>$this->cashMedium->id.'-Efectivo','teso_motivo_id'=>$this->motive->id.'-Motivo','teso_caja_id'=>$this->box->id.'-Caja','teso_cuenta_bancaria_id'=>'0-','valor'=>'$119.00'],['teso_medio_recaudo_id'=>'','valor'=>'$119.00']];
        $this->assertEquals(119,$service->fromJson(json_encode($legacy))[0]['valor_recaudo']);
        foreach(['no-json','0','{}','[{"teso_medio_recaudo_id":1,"valor_recaudo":"$1,000"}]'] as $json){
            try{$service->fromJson($json);$this->fail('Debió rechazar JSON');}catch(InvalidArgumentException $e){$this->assertNotEmpty($e->getMessage());}
        }
    }

    public function test_modal_renderiza_pago_mixto_y_total_calculado_del_documento()
    {
        $doc=$this->invoice();
        $request=Illuminate\Http\Request::create('/compras/'.$doc->id,'GET',['id'=>9,'id_modelo'=>159,'id_transaccion'=>25]);
        $this->app->instance('request',$request);
        Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
        View::share('errors', new Illuminate\Support\ViewErrorBag());
        $html=app(App\Http\Controllers\Compras\CompraController::class)->show($doc->id)->render();
        $this->assertContains('id="confirmar_agregar_pago"',$html);
        $this->assertContains('id="confirmar_tabla_pagos"',$html);
        $this->assertContains('data-total="119.00"',$html);
        $this->assertContains('confirmacion_documento.js',$html);
        $this->assertNotContains('<select class="form-control" id="confirmar_teso_motivo_id">',$html);
    }

    public function test_caja_ajena_o_dos_destinos_son_rechazados()
    {
        $validator=new CompraConfirmationPaymentService();$payments=$this->payments();$payments[0]['teso_cuenta_bancaria_id']=$this->bank->id;
        try{$validator->validate($payments,119,$this->company);$this->fail('Debió rechazar dos destinos');}catch(InvalidArgumentException $e){$this->assertContains('una caja o una cuenta',$e->getMessage());}
        $this->box->core_empresa_id=99999;$this->box->save();
        try{$validator->validate($this->payments(),119,$this->company);$this->fail('Debió rechazar caja ajena');}catch(InvalidArgumentException $e){$this->assertContains('no está activa',$e->getMessage());}
    }
    public function test_reutiliza_entrada_valida_sin_duplicarla_y_rechaza_entrada_ajena()
    {
        $doc=$this->invoice();$service=new BotConfirmationInspectableService();
        $entryId=$service->createEntry($doc);
        $doc->entrada_almacen_id=$entryId;$doc->save();$count=InvDocEncabezado::count();
        $service->confirm($doc,$this->payments());
        $this->assertEquals($count,InvDocEncabezado::count());
        $this->assertEquals($entryId,$doc->fresh()->entrada_almacen_id);
    }

    public function test_entrada_vinculada_ajena_falla_sin_generar_movimientos()
    {
        $doc=$this->invoice();$service=new BotConfirmationInspectableService();$entryId=$service->createEntry($doc);
        DB::table('inv_doc_encabezados')->where('id',$entryId)->update(['core_empresa_id'=>99999]);
        $doc->entrada_almacen_id=$entryId;$doc->save();
        try{$service->confirm($doc,$this->payments());$this->fail('Debió rechazar entrada ajena');}
        catch(Exception $e){$this->assertContains('pertenecer al proveedor y a la empresa',$e->getMessage());}
        $this->assertEquals(0,ComprasMovimiento::where($this->key($doc))->count());
    }

    public function test_fallo_posterior_a_contabilizar_revierte_inventario_pagos_y_asientos()
    {
        $this->product->tipo='producto';$this->product->save();$doc=$this->invoice();$count=InvDocEncabezado::count();
        try{(new BotConfirmationFailingService())->confirm($doc,$this->payments());$this->fail('Debió fallar');}
        catch(RuntimeException $e){$this->assertEquals('Fallo posterior a contabilizar',$e->getMessage());}
        $this->assertEquals($count,InvDocEncabezado::count());
        $this->assertEquals('', $doc->fresh()->entrada_almacen_id);
        foreach([ComprasMovimiento::class,TesoMovimiento::class,ContabMovimiento::class] as $model)$this->assertEquals(0,$model::where($this->key($doc))->count());
    }

    public function test_retefuente_descuenta_el_neto_y_genera_pasivo_tributario_balanceado()
    {
        config(['compras.maneja_retenciones_fuente'=>1]);
        $third=App\Core\Tercero::firstOrFail()->replicate();$third->save();config(['contabilidad.tercero_dian_id'=>$third->id]);
        $ret=App\Contabilidad\Retencion::firstOrFail()->replicate();$ret->cta_compras_id=$this->account('Retefuente prueba')->id;$ret->tasa_retencion=2.5;$ret->estado='Activo';$ret->save();
        $doc=$this->invoice('contado',2.5);$doc->lineas_registros()->update(['contab_retencion_id'=>$ret->id,'tasa_retencion'=>2.5]);
        $this->assertEquals(116.5,(new CompraConfirmationService())->getPayableTotal($doc));
        (new CompraConfirmationService())->confirm($doc,$this->payments(40,76.5));
        $this->assertEquals(119,$doc->fresh()->valor_total);
        $this->assertEquals(-116.5,TesoMovimiento::where($this->key($doc))->sum('valor_movimiento'));
        $this->assertEquals(-2.5,ContabMovimiento::where($this->key($doc))->where('contab_cuenta_id',$ret->cta_compras_id)->sum('valor_credito'));
        $this->assertEquals(0,ContabMovimiento::where($this->key($doc))->sum('valor_saldo'),'',0.01);
    }

    public function test_reteica_descuenta_del_pago_y_se_contabiliza_sin_desbalance()
    {
        config(['compras.maneja_retenciones_fuente'=>1]);
        $third=App\Core\Tercero::where('estado','Activo')->firstOrFail()->replicate();$third->save();config(['contabilidad.tercero_reteica_id'=>$third->id]);
        $category=App\Contabilidad\CategoriaRetencion::where('estado','Activo')->firstOrFail();
        config(['contabilidad.categoria_reteica_id'=>$category->id]);
        $ret=App\Contabilidad\Retencion::firstOrFail()->replicate();$ret->categoria_retenciones_id=$category->id;$ret->cta_compras_id=$this->account('ReteICA prueba')->id;$ret->tasa_retencion=0.5;$ret->estado='Activo';$ret->save();
        $doc=$this->invoice();$doc->reteica_retencion_id=$ret->id;$doc->reteica_base_manual=0;$doc->save();
        $this->assertEquals(118.5,(new CompraConfirmationService())->getPayableTotal($doc));
        (new CompraConfirmationService())->confirm($doc,$this->payments(40,78.5));
        $this->assertEquals(0.5,$doc->fresh()->reteica_valor);
        $this->assertEquals(-118.5,TesoMovimiento::where($this->key($doc))->sum('valor_movimiento'));
        $this->assertEquals(0,ContabMovimiento::where($this->key($doc))->sum('valor_saldo'),'',0.01);
    }

}


class BotConfirmationInspectableService extends CompraConfirmationService
{
    public function createEntry($doc)
    {
        $doc->load(['lineas_registros','proveedor']);$this->ensureLinesHaveMotives($doc);
        return app(App\Http\Controllers\Compras\CompraController::class)->crear_entrada_almacen($this->buildRequestFromDocument($doc));
    }
}

class BotConfirmationFailingService extends CompraConfirmationService
{
    protected function ensureAccountingIsBalanced(ComprasDocEncabezado $doc)
    {
        parent::ensureAccountingIsBalanced($doc);
        throw new RuntimeException('Fallo posterior a contabilizar');
    }
}
