{{-- Notas por valor (conceptos 3, 4 y 5): las líneas no mueven cantidades (cantidad 0) y documento_vista las omite. --}}
<?php
    $total_base = 0;
    $total_iva = 0;
    $total_nota = 0;
?>
<div class="table-responsive">
    <table class="table table-bordered table-striped" style="font-size: 13px;">
        {{ Form::bsTableHeader(['Cód.','Producto','Valor ajustado (sin IVA)','IVA','Total IVA','Total']) }}
        <tbody>
            @foreach($doc_registros as $linea)
                <tr>
                    <td class="text-center"> {{ $linea->producto_id }} </td>
                    <td> {{ is_null($linea->item) ? '' : $linea->item->get_value_to_show(true) }} </td>
                    <td style="text-align: right;"> ${{ number_format( $linea->base_impuesto, 2, ',', '.') }} </td>
                    <td style="text-align: center;"> {{ number_format( $linea->tasa_impuesto, 0, ',', '.').'%' }} </td>
                    <td style="text-align: right;"> ${{ number_format( $linea->valor_impuesto, 2, ',', '.') }} </td>
                    <td style="text-align: right;"> ${{ number_format( $linea->precio_total, 2, ',', '.') }} </td>
                </tr>
                <?php
                    $total_base += (float)$linea->base_impuesto;
                    $total_iva += (float)$linea->valor_impuesto;
                    $total_nota += (float)$linea->precio_total;
                ?>
            @endforeach
        </tbody>
        <tfoot>
            <tr style="font-weight: bold;">
                <td colspan="2"> Cantidad de items: {{ count($doc_registros) }} </td>
                <td style="text-align: right;"> ${{ number_format($total_base, 0, ',', '.') }} </td>
                <td>&nbsp;</td>
                <td style="text-align: right;"> ${{ number_format($total_iva, 0, ',', '.') }} </td>
                <td style="text-align: right;"> ${{ number_format($total_nota, 0, ',', '.') }} </td>
            </tr>
        </tfoot>
    </table>
</div>
