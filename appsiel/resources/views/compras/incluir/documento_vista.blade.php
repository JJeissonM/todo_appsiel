<?php $puede_editar_lineas = (new \App\Compras\Services\EdicionLineaCompraService())->motivoBloqueo($doc_encabezado) === null; ?>
@if($doc_encabezado->cta_x_pagar_id && $doc_encabezado->cuenta_por_pagar_directa)
<p><strong>Cuenta por pagar directa:</strong>
    {{ $doc_encabezado->cuenta_por_pagar_directa->codigo }} — {{ $doc_encabezado->cuenta_por_pagar_directa->descripcion }}
</p>
@endif
<div class="table-responsive">
    <table class="table table-bordered table-striped" style="font-size: 13px;">
        {{ Form::bsTableHeader(['Cód.','Producto','U.M.','Cantidad','Precio','Total bruto','Sub-total <br> (Sin IVA)','Dcto.','Total Dcto.','IVA','Total IVA','Total','Acción']) }}
        <tbody>
            <?php            
                $total_cantidad = 0;
                $total_bruto = 0;
                $subtotal = 0;
                $total_impuestos = 0;
                $total_descuentos = 0;
                $total_factura = 0;
                $cantidad_items = 0;
            ?>
            
            @foreach($doc_registros as $linea )

                <?php
                    if ($linea->cantidad == 0) {
                        continue;
                    }
                    $precio_original = $linea->precio_unitario + ( $linea->valor_total_descuento / $linea->cantidad );

                    // El subtotal sin IVA se obtiene de base_impuesto (almacenado directamente
                    // desde el XML en facturas BOT, y calculado correctamente en compras manuales).
                    // La fórmula anterior (precio_original*cantidad - valor_impuesto) fallaba
                    // cuando el precio_unitario del XML no incluye IVA.
                    $subtotal_linea = (float)$linea->base_impuesto;

                    $es_pendiente = false;
                    if (is_null($linea->item)) {
                        $producto_descripcion = '* ' . ($linea->xml_producto ?? 'Pendiente de mapeo');
                        $pivot_um = \App\Compras\ComprasPivotItemXml::where('codigo_item_xml', $linea->xml_codigo)->where('proveedor_id', $doc_encabezado->proveedor_id)->first();
                        $unidad_medida = $pivot_um ? $pivot_um->unidad_medida_xml : 'No Def.';
                        $es_pendiente = true;
                    } else {
                        $producto_descripcion = $linea->item->get_value_to_show(true);
                        $unidad_medida = $linea->item->get_unidad_medida1();
                    }
                    
                    $referencia = '';
                    if($linea->referencia != '')
                    {
                        $referencia = ' - ' . $linea->referencia;
                    }
                    
                    $producto_descripcion .= $referencia;

                ?>
                <tr>
                    <td class="text-center"> {{ $linea->producto_id }} </td>
                    <td> {{ $producto_descripcion }} </td>
                    <td style="text-align: center;"> {{ $unidad_medida }} </td>
                    <td style="text-align: center;"> {{ number_format( $linea->cantidad, 2, ',', '.') }} </td>
                    <td style="text-align: right;"> ${{ number_format( $precio_original, 2, ',', '.') }} </td>
                    <td style="text-align: right;"> ${{ number_format( $linea->cantidad * $precio_original, 0, ',', '.') }} </td>
                    <td style="text-align: right;"> ${{ number_format( $subtotal_linea, 0, ',', '.') }} </td>
                    <td style="text-align: right;"> {{ number_format( $linea->tasa_descuento, 2, ',', '.') }}% </td>
                    <td style="text-align: right;"> ${{ number_format( $linea->valor_total_descuento, 0, ',', '.') }} </td>
                    <td style="text-align: center;"> {{ number_format( $linea->tasa_impuesto, 0, ',', '.').'%' }} </td>
                    <td style="text-align: right;"> ${{ number_format( $linea->valor_impuesto, 0, ',', '.') }} </td>
                    <td style="text-align: right;"> ${{ number_format( $linea->precio_total, 2, ',', '.') }} </td>
                    <td class="text-center">
                        @if($puede_editar_lineas && !$docs_relacionados[1])
                            @if($es_pendiente)
                                <button class="btn btn-default btn-xs" type="button" title="Debes mapear el producto al final de la página primero" disabled><i class="fa fa-ban"></i></button>
                            @else
                                <button class="btn btn-warning btn-xs btn-detail btn_editar_registro" type="button" title="Modificar" data-linea_registro_id="{{$linea->id}}"><i class="fa fa-btn fa-edit"></i>&nbsp; </button>
                                @include('components.design.ventana_modal',['titulo'=>'Editar registro','texto_mensaje'=>''])
                            @endif
                        @endif
                    </td>
                </tr>
                <?php 
                    $total_cantidad += $linea->cantidad;
                    $total_bruto += (float)$precio_original * (float)$linea->cantidad;
                    $subtotal += $subtotal_linea;
                    $total_impuestos += (float)$linea->valor_impuesto;
                    $total_factura += $linea->precio_total;
                    $total_descuentos += $linea->valor_total_descuento;
                    $cantidad_items++;
                ?>
            @endforeach
        </tbody>
        <tfoot>
        <tr style="font-weight: bold;">
            <td colspan="3"> Cantidad de items: {{ $cantidad_items }} </td>
            <td style="text-align: center;"> {{ number_format($total_cantidad, 2, ',', '.') }} </td>
            <td >&nbsp;</td>
            <td style="text-align: right;"> {{ number_format($total_bruto, 0, ',', '.') }} </td>
            <td style="text-align: right;"> {{ number_format($subtotal, 0, ',', '.') }} </td>
            <td>&nbsp;</td>
            <td style="text-align: right;"> ${{ number_format($total_descuentos, 0, ',', '.') }} </td>
            <td>&nbsp;</td>
            <td style="text-align: right;"> ${{ number_format($total_impuestos, 0, ',', '.') }} </td>
            <td style="text-align: right;"> ${{ number_format($total_factura, 0, ',', '.') }} </td>
            <td>&nbsp;</td>
        </tr>
        </tfoot>
    </table>
</div>

<div class="table-responsive">
    <table class="table table-bordered">
        <tr>
            <td> <span style="text-align: right; font-weight: bold;"> Subtotal: </span> $ {{ number_format($subtotal, 0, ',', '.') }}</td>
            <td> <span style="text-align: right; font-weight: bold;"> (-) Descuentos: </span> $ {{ number_format($total_descuentos, 0, ',', '.') }}</td>
            <td> <span style="text-align: right; font-weight: bold;"> (+) Impuestos: </span> $ {{ number_format($total_impuestos, 0, ',', '.') }}</td>
            <td> <span style="text-align: right; font-weight: bold;"> (-) Retenciones: </span> $ {{ number_format($valor_retenciones, 0, ',', '.') }}</td>
            <td> <span style="text-align: right; font-weight: bold;"> Total a pagar: </span> $ {{ number_format($total_factura - $valor_retenciones, 0, ',', '.') }}</td>
        </tr>
    </table>
</div>
@if((float)$doc_encabezado->reteica_valor > 0)
<p style="text-align:right">ReteICA: {{ (float)$doc_encabezado->reteica_tasa * 10 }} por mil;
    base $ {{ number_format($doc_encabezado->reteica_base, 2, ',', '.') }};
    valor $ {{ number_format($doc_encabezado->reteica_valor, 2, ',', '.') }}
    @if($doc_encabezado->estado == 'Anulado') (Anulada) @endif
</p>
@endif
