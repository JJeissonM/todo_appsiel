<?php
	$variables_url = '?id=' . Input::get('id') . '&id_modelo=' . Input::get('id_modelo') . '&id_transaccion=' . $id_transaccion;

	$inv_bodega_id = 1;
	if ( $proveedor != null ) {
		$inv_bodega_id = $proveedor->inv_bodega_id;
	}	
?>

@extends('transaccion.show')

@section('botones_acciones')
	@if($puede_editar)
		{{ Form::bsBtnEdit2('orden_compra/'.$id.'/edit'.$variables_url, 'Editar') }}
	@endif
	@if($doc_encabezado->estado != 'Anulado' && $doc_encabezado->estado=='Pendiente')		
		<button class="btn-gmail" id="btn_anular" title="Anular"><i class="fa fa-close"></i></button>
		
	@endif
	
	@if( $doc_encabezado->estado!='Cumplida' && $doc_encabezado->estado!='Anulado')
		<button onclick="enviar()" class="btn-gmail" id="btn_entradaalmacen" title="Crear Entrada Almacén"><i class="fa fa-send"></i></button>
	@endif
@endsection

@section('botones_imprimir_email')
Formato: {{ Form::select('formato_impresion_id',['estandar'=>'Estándar','pos'=>'POS','estandar2'=>'Estándar v2'],null, [ 'id' =>'formato_impresion_id' ]) }}
{{ Form::bsBtnPrint( 'compras_imprimir/'.$id.$variables_url.'&formato_impresion_id=estandar' ) }}
@endsection

@section('botones_anterior_siguiente')
{!! $botones_anterior_siguiente->dibujar( 'orden_compra/', $variables_url ) !!}
@endsection

@section('datos_adicionales_encabezado')
<br>	
	<b>Fecha Recepción Mercancía:</b> {{ $doc_encabezado->fecha_recepcion }}
@endsection

@section('filas_adicionales_encabezado')
<tr>
	<td style="border: solid 1px #ddd;">
		<b>Proveedor:</b> {{ $doc_encabezado->tercero_nombre_completo }}
		<br />
		<b>{{ config("configuracion.tipo_identificador") }}: &nbsp;&nbsp;</b>
			@if( config("configuracion.tipo_identificador") == 'NIT') {{ number_format( $doc_encabezado->numero_identificacion, 0, ',', '.') }}	@else {{ $doc_encabezado->numero_identificacion}} @endif
		<br />
		<b>Dirección: &nbsp;&nbsp;</b> {{ $doc_encabezado->direccion1 }}
		<br />
		<b>Teléfono: &nbsp;&nbsp;</b> {{ $doc_encabezado->telefono1 }}
	</td>
	<td style="border: solid 1px #ddd;">
		<b>Factura del proveedor: &nbsp;&nbsp;</b> {{ $doc_encabezado->doc_proveedor_prefijo }} - {{ $doc_encabezado->doc_proveedor_consecutivo }}
		<br />
		<b>Condición de pago: &nbsp;&nbsp;</b> {{ ucfirst($doc_encabezado->condicion_pago) }}
		<br />
		<b>Fecha vencimiento: &nbsp;&nbsp;</b> {{ $doc_encabezado->fecha_vencimiento }}
		<br />
		<b>Entrada de Almacén: &nbsp;&nbsp;</b> @if($entrada!=null) <a target="_blank" href="{{url('inventarios/'.$entrada->id.'?id='.Input::get('id').'&id_modelo=165&id_transaccion='.$entrada->core_tipo_transaccion_id)}}"> {{$entrada->documento_transaccion_prefijo_consecutivo}} </a> @else - @endif
	</td>
</tr>
<tr>
	<td colspan="2" style="border: solid 1px #ddd;">
		<b>Detalle: &nbsp;&nbsp;</b> {{ $doc_encabezado->descripcion }}
	</td>
</tr>
@endsection

@section('div_advertencia_anulacion')
{{ Form::open(['url'=>'compras_anular_factura', 'id'=>'form_anular']) }}
<div class="alert alert-warning" style="display: none;">
	<a href="#" id="close" class="close">&times;</a>
	<strong>Advertencia!</strong>
	<br>
	Al anular el documento se eliminan los registros de la Entrada de Almacén, Cuentas por Pagar y el movimiento contable relacionado.
	<br>
	¿Desea eliminar también la(s) entrada(s) de almacén?
	<label class="radio-inline"> <input type="radio" name="anular_entrada_almacen" value="1" id="opcion1">Si</label>
	<label class="radio-inline"> <input type="radio" name="anular_entrada_almacen" value="0" id="opcion2">No</label>
	<br>
	Si realmente quiere anular el documento, haga click en el siguiente enlace: <small> <a href="#" id="enlace_anular" data-url="{{ url('compras_anular_factura/'.$id.$variables_url ) }}"> Anular </a> </small>
</div>

{{ Form::hidden('url_id', Input::get('id')) }}
{{ Form::hidden('url_id_modelo', Input::get('id_modelo')) }}
{{ Form::hidden('url_id_transaccion', Input::get('id_transaccion')) }}

{{ Form::hidden( 'factura_id', $id ) }}

{{ Form::close() }}
@endsection

@section('documento_vista')
<div>
	{{ Form::open( [ 'url' => 'orden_compra/entrada_almacen?id=9&id_modelo=165&id_transaccion=35', 'id' => 'entrada_almacen', 'files' => true ] ) }}
		{{ csrf_field() }}
        {{ Form::hidden('orden_version', $orden_version) }}
		<input type="hidden" name="orden_compra_id" value="{{$doc_encabezado->id}}" />
		<input type="hidden" name="url_id" value="{{Input::get('id')}}" />
		<input type="hidden" name="url_id_modelo" value="165" />
		<input type="hidden" name="url_id_transaccion" value="35" />
		<input type="hidden" name="inv_bodega_id" value="{{ $inv_bodega_id }}" />

		<div class="table-responsive">
			<table class="table table-bordered table-striped">
				{{ Form::bsTableHeader(['Cód.','Producto','Precio','IVA','Cantidad','Total']) }}
				<tbody>
					<?php

					$total_cantidad = 0;
					$subtotal = 0;
					$total_impuestos = 0;
					$total_factura = 0;
					?>
					@foreach($doc_registros as $linea )
					<tr>
						<td class="text-center"> {{ $linea->producto_id }} </td>
						<td> {{ $linea->item->get_value_to_show(true) }} </td>
                        <td class="text-right"> $ {{ $linea->cantidad > 0 ? $linea->precio_total / $linea->cantidad : 0 }}</td>
                        <td class="text-center"> {{ $linea->tasa_impuesto }} %</td>
                        <td class="text-center"> {{ $linea->cantidad }}</td>
                        <td class="text-right"> $ {{ $linea->precio_total }}</td>
					</tr>
					<?php
					$total_cantidad += $linea->cantidad;
					$subtotal += (float) $linea->base_impuesto;
					$total_impuestos += (float) $linea->valor_impuesto;
					$total_factura += $linea->precio_total;
					?>
					@endforeach
				</tbody>
				<tfoot>
					<tr>
						<td colspan="4">&nbsp;</td>
						<td class="text-center" id="tbcant"> {{ number_format($total_cantidad, 2, ',', '.') }} </td>
						<td>&nbsp;</td>
						<td>&nbsp;</td>
					</tr>
				</tfoot>
			</table>
		</div>

		<div class="table-responsive">
			<table class="table table-bordered">
				<tr>
					<td id="tbstotal"> <span style="text-align: right; font-weight: bold;"> Subtotal: </span> $ {{ number_format($subtotal, 0, ',', '.') }}</td>
					<td id="tbimp"> <span style="text-align: right; font-weight: bold;"> Impuestos: </span> $ {{ number_format($total_impuestos, 0, ',', '.') }}</td>
					<td id="tbtotal"> <span style="text-align: right; font-weight: bold;"> Total factura: </span> $ {{ number_format($total_factura, 0, ',', '.') }}</td>
				</tr>
			</table>
		</div>
	{{ Form::close() }}
</div>
@endsection

@section('otros_scripts')
<script type="text/javascript">
    $(document).ready(function() {
        $('#enlace_anular').click(function(event) {
            event.preventDefault();
            if (!$("#opcion1").is(":checked") && !$("#opcion2").is(":checked")) {
                alert('Debe escoger una opción.');
                $("#opcion1").focus();
                return false;
            }
            $('#form_anular').submit();
        });
    });

    function enviar() {
        $('#entrada_almacen').submit();
    }
</script>
@endsection
