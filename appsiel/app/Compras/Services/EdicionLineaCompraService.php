<?php

namespace App\Compras\Services;

use App\Compras\ComprasDocEncabezado;
use App\Compras\ComprasDocRegistro;
use App\Compras\ComprasMovimiento;
use App\Contabilidad\ContabMovimiento;
use App\CxP\CxpAbono;
use App\CxP\CxpMovimiento;
use App\CxP\Services\CxpAccountingAccountResolver;
use App\Inventarios\InvDocEncabezado;
use App\Inventarios\InvDocRegistro;
use App\Inventarios\InvMovimiento;
use App\Inventarios\InvProducto;
use App\Inventarios\Services\AverageCost;
use App\Tesoreria\TesoMovimiento;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

class EdicionLineaCompraService
{
    const PERMISO_EDITAR_CONTADO = 'compras_bloquear_edicion_lineas_contado';
    const PERMISO_EDITAR_CREDITO = 'compras_bloquear_edicion_lineas_credito';

    public function filtros($doc)
    {
        return ['core_empresa_id'=>$doc->core_empresa_id, 'core_tipo_transaccion_id'=>$doc->core_tipo_transaccion_id,
            'core_tipo_doc_app_id'=>$doc->core_tipo_doc_app_id, 'consecutivo'=>$doc->consecutivo];
    }

    public function motivoBloqueo($doc)
    {
        if ($doc->estado !== 'Activo' || !in_array((int)$doc->core_tipo_transaccion_id, [25,48])) {
            return 'Solo se pueden editar líneas de facturas de compra activas.';
        }
        $permisos = ['contado'=>self::PERMISO_EDITAR_CONTADO, 'credito'=>self::PERMISO_EDITAR_CREDITO];
        $permiso = isset($permisos[$doc->forma_pago]) ? Permission::where('name',$permisos[$doc->forma_pago])->first() : null;
        // Se conservan los identificadores existentes; tener el permiso es requisito para editar.
        if (!Auth::user() || !$permiso || !Auth::user()->hasPermissionTo($permiso)) {
            return 'No tiene permiso para editar líneas de facturas de compras de '.$doc->forma_pago.'.';
        }
        if (CxpAbono::where('core_empresa_id',$doc->core_empresa_id)->where('doc_cxp_transacc_id',$doc->core_tipo_transaccion_id)
            ->where('doc_cxp_tipo_doc_id',$doc->core_tipo_doc_app_id)->where('doc_cxp_consecutivo',$doc->consecutivo)->exists()
            || CxpMovimiento::where($this->filtros($doc))->where('valor_pagado','>',0)->exists()
            || TesoMovimiento::where($this->filtros($doc))->exists()) {
            return 'La factura tiene pagos aplicados. No se pueden editar sus líneas.';
        }
        if (ComprasDocEncabezado::where('core_empresa_id',$doc->core_empresa_id)->where('compras_doc_relacionado_id',$doc->id)
            ->where('estado','<>','Anulado')->exists()) {
            return 'La factura tiene notas asociadas. No se pueden editar sus líneas.';
        }
        if ((int)$doc->reteica_retencion_id > 0 || (float)$doc->reteica_valor > 0) {
            return 'Esta compra tiene ReteICA contabilizada. Anule y registre nuevamente el documento para modificar sus importes.';
        }
        if (!(int)$doc->entrada_almacen_id) {
            return 'Confirme la factura antes de editar sus líneas.';
        }
        return null;
    }

    protected function unico($query, $descripcion)
    {
        $rows = $query->lockForUpdate()->get();
        if ($rows->count() !== 1) {
            throw new \InvalidArgumentException('No se pudo identificar de forma única '.$descripcion.'. No se guardaron cambios.');
        }
        return $rows->first();
    }

    protected function verificarBalance($doc)
    {
        $rows = ContabMovimiento::where($this->filtros($doc))->get();
        if (!$rows->count() || abs((float)$rows->sum('valor_debito') + (float)$rows->sum('valor_credito')) > 0.01) {
            throw new \InvalidArgumentException('La edición dejaría un asiento contable descuadrado. No se guardaron cambios.');
        }
    }

    public function guardar($lineaId, array $valores)
    {
        $referencia = ComprasDocRegistro::findOrFail($lineaId);
        return DB::transaction(function () use ($lineaId, $valores, $referencia) {
            $doc = ComprasDocEncabezado::where('core_empresa_id',Auth::user()->empresa_id)
                ->where('id',$referencia->compras_doc_encabezado_id)->lockForUpdate()->firstOrFail();
            // El mismo bloqueo de CxP se usa al aplicar pagos para impedir saldos obsoletos.
            $cxps = CxpMovimiento::where($this->filtros($doc))->lockForUpdate()->get();
            if ($cxps->filter(function ($row) { return (float)$row->valor_pagado > 0; })->count()) {
                throw new \InvalidArgumentException('La factura tiene pagos aplicados. No se pueden editar sus líneas.');
            }
            $motivo = $this->motivoBloqueo($doc);
            if ($motivo) throw new \InvalidArgumentException($motivo);
            $lineas = ComprasDocRegistro::where('compras_doc_encabezado_id',$doc->id)->orderBy('id')->lockForUpdate()->get();
            $linea = $lineas->find($lineaId);
            $producto = InvProducto::where('id',$linea->inv_producto_id)->lockForUpdate()->firstOrFail();
            $cxp = $cxps->filter(function ($row) use ($doc) { return (int)$row->core_tercero_id === (int)$doc->core_tercero_id; });
            if ($doc->forma_pago !== 'credito' || $cxp->count() !== 1) {
                throw new \InvalidArgumentException('La factura debe tener una cuenta por pagar pendiente identificable para editar sus líneas.');
            }
            $cxp = $cxp->first();
            $cuentaCxp = (new CxpAccountingAccountResolver())->getPayableAccountId($cxp);
            $creditoQuery = ContabMovimiento::where($this->filtros($doc))->where('core_tercero_id',$doc->core_tercero_id)
                ->where('inv_producto_id',0)->where('valor_debito',0);
            if ($cuentaCxp) $creditoQuery->where('contab_cuenta_id',$cuentaCxp);
            $credito = $this->unico($creditoQuery, 'el crédito a proveedores');
            $movCompra = $this->unico(ComprasMovimiento::where($this->filtros($doc))->where('inv_producto_id',$linea->inv_producto_id)
                ->where('cantidad',$linea->cantidad)->where('precio_unitario',$linea->precio_unitario), 'el movimiento de compras');
            $idsEntradas = array_filter(array_map('intval',explode(',',$doc->entrada_almacen_id)));
            $registro = InvDocRegistro::whereIn('inv_doc_encabezado_id',$idsEntradas)->where('inv_producto_id',$linea->inv_producto_id);
            if ((int)$linea->inv_doc_registro_id) $registro->where('id',$linea->inv_doc_registro_id);
            else $registro->where('cantidad',$linea->cantidad)->whereRaw('ABS(costo_total - ?) < 0.01',[(float)$linea->base_impuesto]);
            $registro = $this->unico($registro, 'la línea de entrada de almacén');
            $entrada = InvDocEncabezado::where('core_empresa_id',$doc->core_empresa_id)->where('id',$registro->inv_doc_encabezado_id)
                ->where('estado','<>','Anulado')->lockForUpdate()->firstOrFail();
            // La línea contable se identifica por producto y valores anteriores; nunca se actualizan varias a ciegas.
            $debitoQuery = ContabMovimiento::where($this->filtros($doc))->where('inv_producto_id',$linea->inv_producto_id)
                ->where('cantidad',$linea->cantidad)->where('valor_credito',0)->where('valor_debito',$linea->base_impuesto);
            if ((float)$linea->tasa_impuesto > 0) {
                $debitoQuery->where('contab_cuenta_id','<>',InvProducto::get_cuenta_impuesto_compras($producto->id));
            }
            $debito = $this->unico($debitoQuery, 'el débito de la compra');
            $impuesto = null;
            if ((float)$linea->tasa_impuesto > 0) {
                $impuesto = $this->unico(ContabMovimiento::where($this->filtros($doc))->where('inv_producto_id',$linea->inv_producto_id)
                    ->where('cantidad',$linea->cantidad)->where('contab_cuenta_id',InvProducto::get_cuenta_impuesto_compras($producto->id))
                    ->where('valor_debito',$linea->valor_impuesto), 'el IVA descontable');
            }
            $cantidad = (float)$valores['cantidad'];
            $precio = (float)$valores['precio_unitario'];
            $tasa = (float)$valores['tasa_descuento'];
            $descuento = $precio * $cantidad * $tasa / 100;
            $total = $precio * $cantidad - $descuento;
            $base = $total / (1 + (float)$linea->tasa_impuesto / 100);
            $iva = $total - $base;
            $datos = ['cantidad'=>$cantidad,'precio_unitario'=>$total/$cantidad,'precio_total'=>$total,'base_impuesto'=>$base,
                'valor_impuesto'=>$iva,'tasa_descuento'=>$tasa,'valor_total_descuento'=>$descuento];
            $costos = ['cantidad'=>$cantidad,'costo_unitario'=>$base/$cantidad,'costo_total'=>$base];
            $stock = InvMovimiento::where($this->filtros($entrada))->where('inv_producto_id',$producto->id)
                ->where('inv_bodega_id',$registro->inv_bodega_id)->where('cantidad',$registro->cantidad);
            if ($producto->tipo === 'producto' || $stock->exists()) {
                $stock = $this->unico($stock,'el movimiento de inventario');
                $dbStockQuery = ContabMovimiento::where($this->filtros($entrada))->where('inv_producto_id',$producto->id)
                    ->where('cantidad',$registro->cantidad)->where('valor_debito',$registro->costo_total)->where('valor_credito',0);
                $crStockQuery = ContabMovimiento::where($this->filtros($entrada))->where('inv_producto_id',$producto->id)
                    ->where('cantidad',$registro->cantidad)->where('valor_credito',-(float)$registro->costo_total)->where('valor_debito',0);
                if ((float)$registro->costo_total == 0) {
                    $cuentaInventario = InvProducto::get_cuenta_inventarios($producto->id);
                    $dbStockQuery->where('contab_cuenta_id',$cuentaInventario);
                    $crStockQuery->where('contab_cuenta_id','<>',$cuentaInventario);
                }
                $dbStock = $this->unico($dbStockQuery, 'el débito de inventario');
                $crStock = $this->unico($crStockQuery, 'el crédito de inventario');
                $stock->update($costos);
                $dbStock->update(['cantidad'=>$cantidad,'valor_debito'=>$base,'valor_saldo'=>$base]);
                $crStock->update(['cantidad'=>$cantidad,'valor_credito'=>-$base,'valor_saldo'=>-$base]);
                $this->verificarBalance($entrada);
            }
            $registro->update($costos);
            $movCompra->update($datos);
            $linea->update($datos + ['modificado_por'=>Auth::user()->email]);
            $debito->update(['cantidad'=>$cantidad,'valor_debito'=>$base,'valor_saldo'=>$base,'base_impuesto'=>$base,'valor_impuesto'=>$iva]);
            if ($impuesto) $impuesto->update(['cantidad'=>$cantidad,'valor_debito'=>$iva,'valor_saldo'=>$iva,'base_impuesto'=>$base,'valor_impuesto'=>$iva]);
            // Las bases de retención ya confirmadas se conservan: no forman parte de este formulario.
            $totalDocumento = (float)ComprasDocRegistro::where('compras_doc_encabezado_id',$doc->id)->sum('precio_total');
            $retenciones = (float)ComprasDocRegistro::where('compras_doc_encabezado_id',$doc->id)->sum('valor_retencion');
            $neto = $totalDocumento - $retenciones;
            if ($neto < 0) throw new \InvalidArgumentException('El total no puede ser inferior a las retenciones confirmadas.');
            $doc->update(['valor_total'=>$totalDocumento,'modificado_por'=>Auth::user()->email]);
            $cxp->update(['valor_documento'=>$neto,'saldo_pendiente'=>$neto,'estado'=>$neto > 0 ? 'Pendiente' : 'Pagado']);
            $credito->update(['valor_credito'=>-$neto,'valor_saldo'=>-$neto]);
            $this->verificarBalance($doc);
            if ($producto->tipo === 'producto') {
                $average = new AverageCost();
                $costo = $average->calculate_average_cost($registro->inv_bodega_id,$producto->id,$base/$cantidad,$entrada->fecha,$cantidad);
                $average->set_costo_promedio($registro->inv_bodega_id,$producto->id,$costo);
            }
            return $doc;
        });
    }
}
