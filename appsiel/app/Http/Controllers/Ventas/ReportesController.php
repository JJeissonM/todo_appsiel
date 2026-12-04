<?php

namespace App\Http\Controllers\Ventas;

use App\Compras\Services\TesoreriaService;
use App\Core\Empresa;
use App\Core\Tercero;
use App\Core\TipoDocApp;
use App\CxC\CxcAbono;
use App\CxC\CxcMovimiento;
use Illuminate\Http\Request;

use App\Http\Controllers\Controller;
use App\Ventas\Cliente;

use App\Ventas\VtasMovimiento;
use App\Ventas\VtasPedido;

use App\Inventarios\InvMovimiento;
use App\Inventarios\InvDocEncabezado;
use App\Inventarios\ItemMandatario;
use App\Ventas\VtasDocEncabezado;
use App\VentasPos\FacturaPos;
use App\VentasPos\Movimiento;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Khill\Lavacharts\Laravel\LavachartsFacade;

use App\Traits\ValidaPermisosReportes;

class ReportesController extends Controller
{
    use ValidaPermisosReportes;

    public function __construct()
    {
        $this->middleware('auth');
    }

    public static function grafica_ventas_diarias($fecha_inicial, $fecha_final)
    {
        $registros = VtasMovimiento::mov_ventas_totales_por_fecha( $fecha_inicial, $fecha_final );

        // Gráfica de rendimiento académico
        $stocksTable1 = LavachartsFacade::DataTable();
      
        $stocksTable1->addStringColumn('Ventas')
                    ->addNumberColumn('$');

        $i = 0;
        $tabla = [];
        foreach ($registros as $linea) 
        {
            $fecha  = date("d-m-Y", strtotime("$linea->fecha"));

            $stocksTable1->addRow( [ $linea->fecha, (float)$linea->total_ventas_netas ]);

            $tabla[$i]['fecha'] = $linea->fecha;
            $tabla[$i]['valor'] = (float)$linea->total_ventas_netas;
            $i++;
        }

        // Se almacena la gráfica en ventas_diarias, luego se llama en la vista [ como mágia :) ]
        LavachartsFacade::BarChart('ventas_diarias', $stocksTable1, [
            'is3D' => True,
            'colors' => ['#574696'],
            'orientation' => 'horizontal',
            'vAxis'=> ['title'=>'Monto Total','format'=> '$ #,###.##'],
            'hAxis'=> ['title'=>'Fecha'],
            'height'=> '400',
            'legend'=> ['position'=>'none'],
            'tooltip'=>null
        ]);

        return $tabla;
    }

    public function precio_venta_por_producto(Request $request)
    {
        if ( !$this->usuarioTienePermisoReporte('vtas_precio_venta_por_producto') ) 
        {
            return $this->respuestaSinPermiso();
        }

        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;

        $inv_producto_id = $request->inv_producto_id;
        $operador1 = '=';

        $cliente_id = $request->cliente_id;
        $operador2 = '=';

        if ($request->inv_producto_id == '') {
            $operador1 = 'LIKE';
            $inv_producto_id = '%' . $request->inv_producto_id . '%';
        }

        if ($request->cliente_id == '') {
            $operador2 = 'LIKE';
            $cliente_id = '%' . $request->cliente_id . '%';
        }

        $movimiento = VtasMovimiento::get_precios_ventas($fecha_desde, $fecha_hasta, $inv_producto_id, $operador1, $cliente_id, $operador2);

        $vista = View::make('ventas.reportes.precio_venta', compact('movimiento'))->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }


    public function vtas_reporte_ventas(Request $request)
    {
        if ( !$this->usuarioTienePermisoReporte('vtas_reporte_ventas') ) 
        {
            return $this->respuestaSinPermiso();
        }

        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;

        $agrupar_por = $request->agrupar_por;
        $ordenar_por = $request->input('ordenar_por', 'mayor_vendido');
        $detalla_productos  = (int)$request->detalla_productos;
        $detalla_clientes  = (int)$request->detalla_clientes;
        // El reporte simplificado de Ventas POS (reporte 47) no muestra el
        // filtro de IVA. En ese caso se debe presentar el valor facturado,
        // igual que el Resumen de ventas, y no asumir cero por un campo que
        // no fue enviado en la solicitud.
        $iva_incluido = $request->has('iva_incluido') ? (int)$request->iva_incluido : 1;

        $movimiento = $this->getMovimientoVentasParaReporte(
            $request,
            $fecha_desde,
            $fecha_hasta,
            $agrupar_por,
            $request->cliente_id
        );

        // En el movimiento se trae el precio_total con IVA incluido
        $mensaje = 'IVA Incluido en precio';
        if ( !$iva_incluido )
        {
            $mensaje = 'IVA <b>NO</b> incluido en precio';
        }

        $vista = View::make('ventas.reportes.reporte_ventas_ordenado', compact('movimiento','agrupar_por','mensaje','iva_incluido','detalla_productos', 'ordenar_por'))->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }

    /**
     * Los reportes 47 y 49 pertenecen a Ventas POS. Para ellos se toman las
     * facturas POS desde sus documentos y se agregan las ventas estándar y
     * electrónicas. Los reportes equivalentes del módulo Ventas conservan su
     * fuente habitual en vtas_movimientos.
     */
    private function getMovimientoVentasParaReporte(Request $request, $fecha_desde, $fecha_hasta, $agrupar_por, $cliente_id = null)
    {
        $reporte_instancia = json_decode($request->reporte_instancia);
        $reporte_id = is_object($reporte_instancia) && isset($reporte_instancia->id)
            ? (int)$reporte_instancia->id
            : 0;

        if (!in_array($reporte_id, [47, 49])) {
            return VtasMovimiento::get_movimiento_ventas(
                $fecha_desde,
                $fecha_hasta,
                $agrupar_por,
                null,
                $cliente_id,
                $request->input('pdv_id')
            );
        }

        $movimiento = Movimiento::get_movimiento_ventas(
            $fecha_desde,
            $fecha_hasta,
            $agrupar_por,
            'Todos',
            null,
            $request->input('pdv_id', 0)
        );

        $movimiento_estandar = VtasMovimiento::get_movimiento_ventas_por_transaccion(
            $fecha_desde,
            $fecha_hasta,
            $agrupar_por,
            [23, 38, 41, 44, 49, 50, 52, 53, 54, 55],
            null,
            0,
            $request->input('pdv_id')
        );

        foreach ($movimiento_estandar as $campo_agrupado => $registros) {
            $registros_pos = $movimiento->get($campo_agrupado, collect([]));
            $movimiento->put(
                $campo_agrupado,
                collect(array_merge($registros_pos->all(), $registros->all()))
            );
        }

        return $movimiento;
    }

    public function vtas_reporte_rentabilidad(Request $request)
    {
        if ( !$this->usuarioTienePermisoReporte('vtas_reporte_rentabilidad') ) 
        {
            return $this->respuestaSinPermiso();
        }

        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;

        $agrupar_por = $request->agrupar_por;
        $ordenar_por = $request->input('ordenar_por', 'mayor_vendido');
        
        $costo_desde = $request->costo_desde;

        $aplicar_descuentos_pronto_pago = (int)$request->aplicar_descuentos_pronto_pago;

        if ($costo_desde == 'ultimo_precio_compras') {
            $agrupar_por = 'inv_producto_id';            
        }
        
        $array_wheres = [
            ['vtas_movimientos.core_empresa_id','=', Auth::user()->empresa_id]
        ];

        if ($request->vendedor_id != null) {
            $array_wheres = array_merge($array_wheres,[['vtas_movimientos.vendedor_id','=', $request->vendedor_id]]);
        }

        $movimiento = VtasMovimiento::get_movimiento_ventas_filtrado($fecha_desde, $fecha_hasta, $agrupar_por, $array_wheres, $request->input('pdv_id'));
        
        // Only the first row of each group supplies labels and product metadata.
        $representantes = new \Illuminate\Database\Eloquent\Collection();
        foreach ($movimiento as $registros) {
            $representantes->push($registros->first());
        }
        $representantes->load(['item', 'tercero']);
        $costos_inventario = [];
        $ultimos_precios = [];
        if ($costo_desde == 'ultimo_precio_compras') {
            $ultimos_precios = \App\Ventas\Services\ProfitabilityReportService::latestPurchases(
                $representantes->pluck('inv_producto_id')->all(), Auth::user()->empresa_id
            );
        } else {
            $costos_inventario = \App\Ventas\Services\ProfitabilityReportService::inventoryCosts(
                $movimiento, $agrupar_por, $fecha_desde, $fecha_hasta, Auth::user()->empresa_id
            );
        }

        $iva_incluido  = (int)$request->iva_incluido;
        // En el movimiento se trae el precio_total con IVA incluido
        $mensaje = 'IVA Incluido en precio';
        if ( !$iva_incluido )
        {
            $mensaje = 'IVA <b>NO</b> incluido en precio';
        }

        $items_con_descuento = [];
        if ($aplicar_descuentos_pronto_pago) {
            $items_con_descuento = (new TesoreriaService())->get_items_compras_con_descuentos_por_pronto_pago($fecha_desde, $fecha_hasta);
        }
        
        if ($costo_desde == 'ultimo_precio_compras') {
            $vista = View::make('ventas.reportes.reporte_rentabilidad_ordenado_v2', compact( 'movimiento', 'costos_inventario', 'ultimos_precios', 'agrupar_por', 'mensaje', 'iva_incluido', 'items_con_descuento', 'aplicar_descuentos_pronto_pago', 'ordenar_por') )->render();
        }else{
            $vista = View::make('ventas.reportes.reporte_rentabilidad_ordenado', compact( 'movimiento', 'costos_inventario', 'ultimos_precios', 'agrupar_por', 'mensaje', 'iva_incluido', 'items_con_descuento', 'aplicar_descuentos_pronto_pago', 'ordenar_por') )->render();
        }

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }

    /*
    Reporte de pedidos de venta vencidos
    */
    public static function pedidos_vencidos()
    {
        $parametros = config('ventas');
        $hoy = getdate();
        $fecha = $hoy['year'] . "-" . $hoy['mon'] . "-" . $hoy['mday'];
        $pedidos_db = VtasPedido::where('core_empresa_id', Auth::user()->empresa_id)
                                ->where([['core_tipo_doc_app_id', $parametros['pv_tipo_doc_app_id']], ['fecha_entrega', '<', $fecha], ['estado', 'Pendiente']])->get();
        $pedidos = null;
        if (count($pedidos_db) > 0) {
            foreach ($pedidos_db as $o) {
                $pedidos[] = ReportesController::prepara_datos($o);
            }
        }
        return $pedidos;
    }

    /*
    Reporte de pedidos de ventas futuros
    */
    public static function pedidos_futuros()
    {
        $parametros = config('ventas');
        $hoy = getdate();
        $fecha = $hoy['year'] . "-" . $hoy['mon'] . "-" . $hoy['mday'];
        $inicio = date("Y-m-d",strtotime($fecha.'sunday this week'));
        $pedidos_db = VtasPedido::where('core_empresa_id', Auth::user()->empresa_id)
                                ->where([['core_tipo_doc_app_id', $parametros['pv_tipo_doc_app_id']], ['fecha_entrega', '>', $inicio], ['estado', 'Pendiente']])->get();
        $pedidos = null;
        if (count($pedidos_db) > 0) {
            foreach ($pedidos_db as $o) {
                $pedidos[] = ReportesController::prepara_datos($o);
            }
        }
        return $pedidos;
    }

    /*
    Reporte de pedidos de ventas futuros
    */
    public static function pedidos_anulados()
    {
        $parametros = config('ventas');
        $hoy = getdate();
        $fecha = $hoy['year'] . "-" . $hoy['mon'] . "-" . $hoy['mday'];
        $inicio = date("Y-m-d",strtotime($fecha."- 7 days")); 
        $pedidos_db = VtasPedido::where('core_empresa_id', Auth::user()->empresa_id)
                                ->where([
                                    ['core_tipo_doc_app_id', $parametros['pv_tipo_doc_app_id']],
                                    //['fecha_entrega', '>', $inicio],
                                    ['estado', 'Anulado']])
                                    ->orderBy('updated_at','DESC')
                                    ->take(10)
                                    ->get();
        $pedidos = null;
        if (count($pedidos_db) > 0) {
            foreach ($pedidos_db as $o) {
                $pedidos[] = ReportesController::prepara_datos($o);
            }
        }
        return $pedidos;
    }

    /*
    Reporte de pendientes de la semana
    */
    public static function pedidos_semana()
    {
        $hoy = getdate();
        $fecha = $hoy['year'] . "-" . $hoy['mon'] . "-" . $hoy['mday'];
        $date2 = strtotime($fecha);
        $inicio0 = strtotime('sunday this week -1 week', $date2);
        $inicio = date('Y-m-d', $inicio0);
        $fechas = [];
        for ($i = 1; $i <= 7; $i++) {
            $fechas[] = date("Y-m-d", strtotime("$inicio +$i day"));
        }

        $data = null;
        $parametros = config('ventas');

        foreach ($fechas as $f) {

            $diff_fecha = date_create($fecha) > date_create($f);
            
            if(!$diff_fecha){                
                $pedidos_db = VtasPedido::where('core_empresa_id', Auth::user()->empresa_id)
                                ->where([['core_tipo_doc_app_id', $parametros['pv_tipo_doc_app_id']], ['fecha_entrega', 'like','%'.$f.'%'],['estado', 'Pendiente']])->orWhere([['core_tipo_doc_app_id', $parametros['pv_tipo_doc_app_id']], ['fecha_entrega', 'like','%'.$f.'%'],['estado', 'Cumplido']])->get();
            }else{
                $pedidos_db = VtasPedido::where('core_empresa_id', Auth::user()->empresa_id)
                                ->where([['core_tipo_doc_app_id', $parametros['pv_tipo_doc_app_id']], ['fecha_entrega', 'like','%'.$f.'%'],['estado', 'Cumplido']])->get();
            }
            $pedidos = null;            

            if (count($pedidos_db) > 0) {
                foreach ($pedidos_db as $o) {
                    $pedidos[] = ReportesController::prepara_datos($o); 
                }
            }
            $data[] = [
                'fecha' => date_format(date_create($f), 'd-m-Y'),
                'data' => $pedidos
            ];
        }
        
        return $data;
    }
    
    //Prepara los datos a mostrar del pedido de venta
    public static function prepara_datos($o)
    {
        $p = Cliente::find($o->cliente_id);
        $tercero = Tercero::find($p->core_tercero_id);
        $cliente = $tercero->razon_social;
        if ($cliente == "") {
            $cliente = $tercero->descripcion;
        }
        $orden = [
            'id' => $o->id,
            'documento' => TipoDocApp::find($o->core_tipo_doc_app_id)->prefijo . " " . $o->consecutivo,
            'cliente' => $cliente,
            'fecha' => date_format(date_create($o->fecha), 'd-m-Y'),
            'fecha_entrega' => date_format(date_create($o->fecha_entrega), 'd-m-Y'),
            'estado' => $o->estado
        ];
        return $orden;
    }

    /*
    Reporte de pendientes de la semana
    */
    public static function pedidos_hoy()
    {
        $hoy = getdate();
        $fecha = $hoy['year'] . "-" . $hoy['mon'] . "-" . $hoy['mday'];
        $date2 = strtotime($fecha);
        $inicio = date('Y-m-d', $date2);
        $fechahoy  = date("Y-m-d", strtotime("$inicio"));

        $data = null;
        $parametros = config('ventas');

        $pedidos_db = VtasPedido::where([['core_tipo_doc_app_id', $parametros['pv_tipo_doc_app_id']], ['fecha_entrega', 'like','%'.$fechahoy.'%'], ['estado', 'Pendiente']])->get();
        
        $pedidos = null;
        if (count($pedidos_db) > 0) {
            foreach ($pedidos_db as $o) {
                $pedidos[] = ReportesController::prepara_datos($o);
            }
        }

        return $pedidos;
    }

    public static function remisiones_pendientes_por_facturar()
    {
        return InvDocEncabezado::where([
                                        ['estado','Pendiente'],
                                        ['core_tipo_transaccion_id',24]
                                    ])
                                ->get();
    }

    public static function facturas_electronicas_pendientes_por_enviar()
    {
        return VtasDocEncabezado::whereIn('core_tipo_transaccion_id',[52,53])
                                ->whereIn('estado',['Sin enviar','Contabilizado - Sin enviar','Activo'])
                                ->get();
    }

    public function remisiones_estado_facturadas_sin_factura_real(Request $request)
    {
        if ( !$this->usuarioTienePermisoReporte('vtas_remisiones_sin_factura_real') ) 
        {
            return $this->respuestaSinPermiso();
        }

        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;

        $records = InvDocEncabezado::where([
                                        ['estado','Facturada'],
                                        ['core_tipo_transaccion_id',24]
                                    ])
                                ->whereBetween('fecha', [$fecha_desde, $fecha_hasta])
                                ->get();
        
        $remisiones = [];                    
        foreach ($records as $record) {
            $fact_vta = VtasDocEncabezado::where([['remision_doc_encabezado_id','LIKE','%'.$record->id.'%']])->get()->first();
            
            if ($fact_vta == null ) {
                $fact_pos = FacturaPos::where([['remision_doc_encabezado_id','LIKE','%'.$record->id.'%']])->get()->first();
                if ($fact_pos == null ) {
                    $remisiones[] = $record;
                }
            }            
        }

        $titulo = 'Remisiones en estado Facturada, pero SIN factura relacionada';

        $vista = View::make('ventas.incluir.lista_remisiones', compact('titulo','remisiones'))->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;     
    }

    public function ventas_por_vendedor(Request $request)
    {
        if ( !$this->usuarioTienePermisoReporte('vtas_reporte_ventas_por_vendedor') )
        {
            return $this->respuestaSinPermiso();
        }

        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;

        $agrupar_por = 'vendedor_id';
        $detalla_productos  = (int)$request->detalla_productos;
        $iva_incluido  = (int)$request->iva_incluido;

        $movimiento = $this->getMovimientoVentasParaReporte(
            $request,
            $fecha_desde,
            $fecha_hasta,
            $agrupar_por
        );

        // En el movimiento se trae el precio_total con IVA incluido
        $mensaje = 'IVA Incluido en precio';
        if ( !$iva_incluido )
        {
            $mensaje = 'IVA <b>NO</b> incluido en precio';
        }

        $vista = View::make('ventas.reportes.ventas_por_vendedor', compact('movimiento','agrupar_por','mensaje','iva_incluido','detalla_productos'))->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }

    public function lineas_de_movimiento_repetidas(Request $request)
    {
        if ( !$this->usuarioTienePermisoReporte('vtas_lineas_de_movimiento_repetidas') )
        {
            return $this->respuestaSinPermiso();
        }

        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;

        $movimientos_ventas = VtasMovimiento::get_movimiento_entre_fechas($fecha_desde, $fecha_hasta);

        $movimiento_inventarios = InvMovimiento::get_movimiento_transacciones_ventas( $fecha_desde, $fecha_hasta );

        $resumen_ventas = collect([]);
        $arr_registros_unicos = [];
        foreach ($movimientos_ventas as $linea_movimiento) {

            if ( $linea_movimiento->producto->tipo == 'servicio' ) {
                continue;
            }
            
            $llave = $linea_movimiento->remision_doc_encabezado_id . $linea_movimiento->inv_producto_id;
            if (in_array($llave,$arr_registros_unicos)) {
                continue;
            }

            $cant_venta = abs( $linea_movimiento->where( 'remision_doc_encabezado_id', $linea_movimiento->remision_doc_encabezado_id )
                    ->where( 'inv_producto_id', $linea_movimiento->inv_producto_id )
                    ->sum('cantidad') );

            $cant_inventario = abs( $movimiento_inventarios->where( 'inv_doc_encabezado_id', $linea_movimiento->remision_doc_encabezado_id )
                    ->where( 'inv_producto_id', $linea_movimiento->inv_producto_id )
                    ->sum('cantidad') );

            $resumen_ventas->push([
                'core_tipo_transaccion_id' => $linea_movimiento->core_tipo_transaccion_id,
                'core_tipo_doc_app_id' => $linea_movimiento->core_tipo_doc_app_id,
                'consecutivo' => $linea_movimiento->consecutivo,
                'remision_doc_encabezado_id' => $linea_movimiento->remision_doc_encabezado_id,
                'inv_producto_id' => $linea_movimiento->inv_producto_id,
                'fecha' => $linea_movimiento->fecha,
                'doc_ventas' => $linea_movimiento->get_label_documento(),
                'item' => $linea_movimiento->producto->descripcion,
                'cant_venta' => $cant_venta,
                'cant_inventario' => $cant_inventario,
                'diferencia' => $cant_venta - $cant_inventario
            ]);

            $arr_registros_unicos[] = $llave;
        }

        $mensaje = 'IVA <b>NO</b> incluido en precio';

        $vista = View::make('ventas.reportes.lineas_de_movimiento_repetidas', compact( 'resumen_ventas',  'mensaje') )->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }

    public function reporte_pedidos(Request $request)
    {
        if ( !$this->usuarioTienePermisoReporte('vtas_reporte_pedidos') ) 
        {
            return $this->respuestaSinPermiso();
        }

        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;

        $documentos_ventas = VtasMovimiento::get_documentos_ventas_por_transaccion($fecha_desde, $fecha_hasta, [42,60], $request->estado);

        $mensaje = 'Estado: ' . $request->estado;

        $divisor_minutos = 1;
        
        if( ItemMandatario::get()->count() > 0 )
        {
            $divisor_minutos = 60 * 24; // 60 minutos x 24 horas
        }

        $vista = View::make('ventas.reportes.pedidos_de_ventas', compact( 'documentos_ventas',  'mensaje', 'divisor_minutos') )->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }

    public function movimientos(Request $request)
    {
        if ( !$this->usuarioTienePermisoReporte('vtas_reporte_movimientos') ) 
        {
            return $this->respuestaSinPermiso();
        }

        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;

        $movimiento = VtasMovimiento::get_movimiento_entre_fechas($fecha_desde, $fecha_hasta);

        $vista = View::make('ventas.reportes.movimientos', compact('movimiento'))->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }

    public function documentos_facturacion(Request $request)
    {
        if ( !$this->usuarioTienePermisoReporte('vtas_documentos_facturacion') ) 
        {
            return $this->respuestaSinPermiso();
        }
        
        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;

        $detalla_productos = $request->detalla_productos;
        $cliente_id = $request->cliente_id;
        $cliente_filtro = null;

        if ($cliente_id != null && $cliente_id != '') {
            $cliente_filtro = Cliente::find($cliente_id);
        }

        if ( $request->transacciones_a_mostrar == null) {
            return '<h4>Error. No se envio el parametro transacciones_a_mostrar.</h4>';
        }
        
        /**
         * 23 = Factura de ventas
         * 38 = Nota crédito ventas
         * 41 = Nota crédito directa
         * 44 = Factura Médica
         * 47 = Factura de ventas POS
         * 49 = Factura de estudiantes
         * 52 = Factura Electrónica de Ventas
         * 53 = Nota Crédito Electrónica de Ventas
         * 54 = Nota Débito Electrónica de Ventas
         */
        switch ($request->transacciones_a_mostrar) {
            case 'todas_las_facturas':
                $arr_ids = [ 23, 38, 41, 44, 47, 49, 52, 53, 54];
                break;

            case 'solo_electronicas':
                $arr_ids = [ 52, 53, 54];
                break;
            
            default:
                # code...
                break;
        }

        $documentos_ventas = VtasMovimiento::get_documentos_ventas_por_transaccion_arr_estados($fecha_desde, $fecha_hasta, $arr_ids, ['Enviada','Activo'], $cliente_id);

        $documentos_ventas_pos = Movimiento::get_documentos_ventas_por_transaccion_arr_estados($fecha_desde, $fecha_hasta, $arr_ids, ['Contabilizado'], $cliente_id);

        $mensaje = '';

        $empresa = Empresa::find( Auth::user()->empresa_id );
        
        $vista = View::make('ventas.reportes.documentos_de_facturacion', compact( 'documentos_ventas',  'mensaje','detalla_productos','empresa','documentos_ventas_pos','fecha_desde','fecha_hasta','cliente_filtro') )->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }

    public function movimientos_de_cxc(Request $request)
    {
        if (!$this->usuarioTienePermisoReporte('vtas_movimientos_de_cxc')) {
            return $this->respuestaSinPermiso();
        }

        $this->validate($request, [
            'fecha_desde' => 'required|date_format:Y-m-d',
            'fecha_hasta' => 'required|date_format:Y-m-d',
            'core_tercero_id' => 'required|integer|min:1'
        ]);

        $fecha_desde = $request->fecha_desde;
        $fecha_hasta = $request->fecha_hasta;
        $core_tercero_id = (int)$request->core_tercero_id;

        if ($fecha_hasta < $fecha_desde) {
            abort(422, 'La fecha hasta no puede ser anterior a la fecha desde.');
        }

        $core_empresa_id = (int)Auth::user()->empresa_id;
        $tercero = Tercero::where('core_empresa_id', $core_empresa_id)
            ->where('id', $core_tercero_id)
            ->firstOrFail();

        $data = $this->get_saldo_anterior_cxc(
            $core_empresa_id,
            $core_tercero_id,
            $fecha_desde
        );
        $data = $this->get_datos_movimientos_cxc(
            $data,
            $core_empresa_id,
            $core_tercero_id,
            $fecha_desde,
            $fecha_hasta
        );
        $data = $this->get_datos_abonos_cxc(
            $data,
            $core_empresa_id,
            $core_tercero_id,
            $fecha_desde,
            $fecha_hasta
        );

        $data_ordered = $this->ordenar_y_calcular_saldos_cxc($data)->all();

        $vista = View::make(
            'ventas.incluir.movimientos_ctas_por_cobrar',
            compact('data_ordered', 'tercero', 'fecha_desde', 'fecha_hasta')
        )->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }

    public function get_saldo_anterior_cxc($core_empresa_id, $core_tercero_id, $fecha_desde)
    {
        $fecha_anterior = restar_dias_calendario_a_fecha($fecha_desde, 1);

        $saldos_movimientos = CxcMovimiento::where('core_empresa_id', $core_empresa_id)
            ->where('core_tercero_id', $core_tercero_id)
            ->where('fecha', '<=', $fecha_anterior)
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN valor_documento >= 0 THEN valor_documento ELSE 0 END), 0) AS valor_cartera, ' .
                'COALESCE(SUM(CASE WHEN valor_documento < 0 THEN -valor_documento ELSE 0 END), 0) AS valor_a_favor'
            )
            ->first();

        $valor_cartera = (float)$saldos_movimientos->valor_cartera;
        $valor_a_favor = (float)$saldos_movimientos->valor_a_favor;

        // Un cruce ya está representado por el documento de cartera y el
        // anticipo; incluir su abono descontaría el valor una segunda vez.
        $valor_a_favor += (float)CxcAbono::where('core_empresa_id', $core_empresa_id)
            ->where('core_tercero_id', $core_tercero_id)
            ->where('fecha', '<=', $fecha_anterior)
            ->where('doc_cruce_transacc_id', 0)
            ->sum('abono');

        return collect([(object)[
            'fecha' => $fecha_anterior,
            'documento' => 'Movimientos anteriores',
            'estado' => '',
            'detalle' => '',
            'valor_cartera' => $valor_cartera,
            'valor_a_favor' => $valor_a_favor,
            'valor_saldo' => $valor_cartera - $valor_a_favor,
            'orden_momento' => $fecha_anterior . ' 00:00:00',
            'orden_tipo' => 0,
            'orden_id' => 0
        ]]);
    }

    public function get_datos_movimientos_cxc(
        $data,
        $core_empresa_id,
        $core_tercero_id,
        $fecha_desde,
        $fecha_hasta
    )
    {
        $movimientos = CxcMovimiento::where('core_empresa_id', $core_empresa_id)
            ->where('core_tercero_id', $core_tercero_id)
            ->whereBetween('fecha', [$fecha_desde, $fecha_hasta])
            ->orderBy('fecha')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($movimientos as $movimiento) {
            $valor_cartera = $movimiento->valor_documento >= 0
                ? (float)$movimiento->valor_documento
                : 0;
            $valor_a_favor = $movimiento->valor_documento < 0
                ? (float)$movimiento->valor_documento * -1
                : 0;

            $data->push((object)[
                'fecha' => $movimiento->fecha,
                'documento' => $movimiento->enlace_show_documento(),
                'estado' => $movimiento->estado,
                'detalle' => $movimiento->detalle,
                'valor_cartera' => $valor_cartera,
                'valor_a_favor' => $valor_a_favor,
                'valor_saldo' => 0,
                'orden_momento' => (string)($movimiento->created_at ?: $movimiento->fecha . ' 00:00:00'),
                'orden_tipo' => 1,
                'orden_id' => (int)$movimiento->id
            ]);
        }

        return $data;
    }

    public function get_datos_abonos_cxc(
        $data,
        $core_empresa_id,
        $core_tercero_id,
        $fecha_desde,
        $fecha_hasta
    )
    {
        $abonos = CxcAbono::where('core_empresa_id', $core_empresa_id)
            ->where('core_tercero_id', $core_tercero_id)
            ->whereBetween('fecha', [$fecha_desde, $fecha_hasta])
            ->where('doc_cruce_transacc_id', 0)
            ->orderBy('fecha')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($abonos as $abono) {
            $data->push((object)[
                'fecha' => $abono->fecha,
                'documento' => $abono->enlace_show_documento(),
                'estado' => '',
                'detalle' => '',
                'valor_cartera' => 0,
                'valor_a_favor' => (float)$abono->abono,
                'valor_saldo' => 0,
                'orden_momento' => (string)($abono->created_at ?: $abono->fecha . ' 00:00:00'),
                'orden_tipo' => 2,
                'orden_id' => (int)$abono->id
            ]);
        }

        return $data;
    }

    public function ordenar_y_calcular_saldos_cxc($data)
    {
        $saldo = 0;

        return $data->sort(function ($a, $b) {
            $clave_a = sprintf(
                '%s|%s|%02d|%012d',
                $a->fecha,
                $a->orden_momento,
                $a->orden_tipo,
                $a->orden_id
            );
            $clave_b = sprintf(
                '%s|%s|%02d|%012d',
                $b->fecha,
                $b->orden_momento,
                $b->orden_tipo,
                $b->orden_id
            );

            return strcmp($clave_a, $clave_b);
        })->values()->map(function ($linea) use (&$saldo) {
            $saldo += (float)$linea->valor_cartera - (float)$linea->valor_a_favor;
            $linea->valor_saldo = $saldo;

            return $linea;
        });
    }
}
