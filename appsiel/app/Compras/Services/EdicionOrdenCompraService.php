<?php

namespace App\Compras\Services;

use App\Compras\ComprasDocEncabezado;
use App\Compras\ComprasDocRegistro;
use App\Compras\Proveedor;
use App\Contabilidad\Impuesto;
use App\Inventarios\InvProducto;
use Auth;
use DB;
use Illuminate\Http\Request;

class EdicionOrdenCompraService
{
    public function buscar($id, $bloquear = false)
    {
        $query = ComprasDocEncabezado::where('core_empresa_id', Auth::user()->empresa_id)
            ->where('core_tipo_transaccion_id', 6);
        if ($bloquear) $query->lockForUpdate();
        return $query->findOrFail($id);
    }

    public function motivoBloqueo($orden)
    {
        if ($orden->estado !== 'Pendiente' || trim((string)$orden->entrada_almacen_id, '0, ') !== '') {
            return 'Solo se pueden editar órdenes pendientes sin entradas de almacén.';
        }
        if (ComprasDocRegistro::where('compras_doc_encabezado_id', $orden->id)->where('cantidad_recibida', '>', 0)->exists()
            || ComprasDocEncabezado::where('compras_doc_relacionado_id', $orden->id)->where('estado', '<>', 'Anulado')->exists()
            || (\Schema::hasColumn('compras_doc_registros', 'compras_doc_registro_origen_id') && ComprasDocRegistro::whereIn('compras_doc_registro_origen_id', ComprasDocRegistro::where('compras_doc_encabezado_id', $orden->id)->pluck('id')->all())
                ->where('estado', '<>', 'Anulado')->exists())) {
            return 'La orden ya tiene recepciones o documentos asociados y no se puede editar.';
        }
        return null;
    }

    public function version($orden)
    {
        return hash('sha256', json_encode([$orden->getAttributes(), ComprasDocRegistro::where('compras_doc_encabezado_id', $orden->id)->orderBy('id')->get()->toArray()]));
    }

    public function actualizar($id, Request $request)
    {
        return DB::transaction(function () use ($id, $request) {
            $orden = $this->buscar($id, true);
            ComprasDocRegistro::where('compras_doc_encabezado_id', $id)->lockForUpdate()->get();
            if ($motivo = $this->motivoBloqueo($orden)) abort(409, $motivo);
            if (!hash_equals($this->version($orden), (string)$request->orden_version)) {
                abort(409, 'La orden cambió mientras la editaba. Vuelva a abrirla antes de guardar.');
            }
            $proveedor = Proveedor::where('estado', 'Activo')->findOrFail($request->proveedor_id);
            // La identidad y los vínculos de la transacción nunca se toman del formulario.
            $orden->fill($request->only(['fecha', 'fecha_recepcion', 'fecha_vencimiento', 'forma_pago',
                'descripcion', 'comprador_id', 'doc_proveedor_prefijo', 'doc_proveedor_consecutivo']));
            $orden->proveedor_id = $proveedor->id;
            $orden->core_tercero_id = $proveedor->core_tercero_id;
            $orden->modificado_por = Auth::user()->email;

            $lineas = json_decode($request->lineas_registros, true);
            $validator = \Validator::make(['lineas' => $lineas], [
                'lineas' => 'required|array|min:1',
                'lineas.*.inv_producto_id' => 'required|integer|min:1',
                'lineas.*.cantidad' => 'required|numeric|min:0.000001',
                'lineas.*.precio_unitario' => 'required|numeric|min:0',
                'lineas.*.tasa_descuento' => 'required|numeric|between:0,100',
            ]);
            if ($validator->fails()) throw new \Illuminate\Validation\ValidationException($validator);
            $total = 0;
            ComprasDocRegistro::where('compras_doc_encabezado_id', $id)->delete();
            foreach ($lineas as $linea) {
                $producto = InvProducto::where('core_empresa_id', $orden->core_empresa_id)->where('estado', 'Activo')->findOrFail($linea['inv_producto_id']);
                $cantidad = (float)$linea['cantidad'];
                $precio = (float)$linea['precio_unitario'];
                $descuento = $precio * $cantidad * (float)$linea['tasa_descuento'] / 100;
                $importe = round($precio * $cantidad - $descuento, 2);
                $tasa = Impuesto::get_tasa($producto->id, $proveedor->id, 0);
                $base = round($importe / (1 + $tasa / 100), 2);
                ComprasDocRegistro::create([
                    'compras_doc_encabezado_id' => $orden->id, 'inv_producto_id' => $producto->id,
                    'inv_motivo_id' => 11, 'precio_unitario' => $precio, 'cantidad' => $cantidad,
                    'precio_total' => $importe, 'base_impuesto' => $base, 'tasa_impuesto' => $tasa,
                    'valor_impuesto' => $importe - $base, 'tasa_descuento' => $linea['tasa_descuento'],
                    'valor_total_descuento' => round($descuento, 2), 'cantidad_recibida' => 0, 'cantidad_devuelta' => 0,
                    'estado' => 'Activo', 'creado_por' => Auth::user()->email, 'modificado_por' => Auth::user()->email,
                ]);
                $total += $importe;
            }
            $orden->valor_total = round($total, 2);
            $orden->save();
            $datosEav = $request->all();
            $datosEav['modelo_padre_id'] = 177;
            $datosEav['registro_modelo_padre_id'] = $orden->id;
            $datosEav['modelo_entidad_id'] = 0;
            (new \App\Core\ModeloEavValor())->update_adicional($datosEav, $orden->id);
            return $orden;
        });
    }
}
