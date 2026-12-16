@extends('layouts.principal')

<?php
	use App\Http\Controllers\Sistema\VistaController;
?>

@section('estilos_1')
	<style>
		#suggestions {
		    position: absolute;
		    z-index: 9999;
		}
		#proveedores_suggestions {
		    position: absolute;
		    z-index: 9999;
		}

		#existencia_actual, #tasa_impuesto, #tasa_descuento{
			width: 40px;
		}

		#popup_alerta{
			display: none;/**/
			color: #FFFFFF;
			background: red;
			border-radius: 5px;
			position: fixed; /*El div será ubicado con relación a la pantalla*/
			/*left:0px; A la derecha deje un espacio de 0px*/
			right:10px; /*A la izquierda deje un espacio de 0px*/
			bottom:10px; /*Abajo deje un espacio de 0px*/
			/*height:50px; alto del div */
			width: 20%;
			z-index:999999;
			float: right;
    		text-align: center;
    		padding: 5px;
    		opacity: 0.7;
		}
	</style>
@endsection

@section('content')
	{{ Form::bsMigaPan($miga_pan) }}
	<hr>

	@include('layouts.mensajes')

	<div class="container-fluid">
		<div class="marco_formulario">		    

			<h4>{{ isset($registro) ? 'Editar orden de compra' : 'Nuevo registro' }}</h4>
			<hr>
			{{ Form::open([ 'url' => $form_create['url'], 'id'=>'form_create', 'method' => isset($registro) ? 'PUT' : 'POST']) }}
				<?php
				  if (count($form_create['campos'])>0) {
                $url = isset($registro) ? url('orden_compra/'.$registro->id.'?id=9&id_modelo=177&id_transaccion=6') : (isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : url('/'));
				  	echo '<div class="row" style="margin: 5px;">'.Form::bsButtonsForm2($url).'</div>';
				  }else{
				  	echo "<p>El modelo no tiene campos asociados.</p>";
				  }
				?>

				{{ VistaController::campos_dos_colummnas($form_create['campos']) }}

				@if(isset($registro))
                    {{ Form::hidden('orden_version', $orden_version) }}
                @endif
                {{ Form::hidden('url_id', Input::get('id'), ['id'=>'url_id']) }}
				{{ Form::hidden('url_id_modelo', Input::get('id_modelo'), ['id'=>'url_id_modelo']) }}
				{{ Form::hidden('url_id_transaccion', Input::get('id_transaccion'), ['id'=>'url_id_transaccion'] ) }}

				<input type="hidden" name="proveedor_id" id="proveedor_id" value="{{ isset($registro) ? $registro->proveedor_id : '' }}" required="required">
				<input type="hidden" name="clase_proveedor_id" id="clase_proveedor_id" value="{{ isset($registro) ? $proveedor_edicion->clase_proveedor_id : '' }}" required="required">


				<input type="hidden" name="core_tercero_id" id="core_tercero_id" value="{{ isset($registro) ? $registro->core_tercero_id : '' }}" required="required">
				<input type="hidden" name="liquida_impuestos" id="liquida_impuestos" value="{{ isset($registro) ? $proveedor_edicion->liquida_impuestos : '' }}" required="required">
				<input type="hidden" name="lineas_registros" id="lineas_registros" value="0">

				<input type="hidden" name="tipo_transaccion"  id="tipo_transaccion" value="factura_directa">

				<input type="hidden" name="saldo_original" id="saldo_original" value="0">
  
				
				<div id="popup_alerta"> </div>

			{{ Form::close() }}

			<br/>

			@include('compras.incluir.elementos_entradas_pendientes')

			<br/>

			<div id="div_ingreso_registros">

			    {!! $tabla->dibujar() !!}

			    Productos ingresados: <span id="numero_lineas"> 0 </span>
				
				<div style="text-align: right;">
					<div id="total_cantidad" style="display: none;"> 0 </div>
	            	<table style="display: inline;">
	            		<tr>
	            			<td style="text-align: right; font-weight: bold;"> Subtotal: &nbsp; </td> <td> <div id="subtotal"> $ 0 </div> </td>
	            		</tr>
	            		<tr>
	            			<td style="text-align: right; font-weight: bold;"> Descuento: &nbsp; </td> <td> <div id="descuento"> $ 0 </div> </td>
	            		</tr>
	            		<tr>
	            			<td style="text-align: right; font-weight: bold;"> Impuestos: &nbsp; </td> <td> <div id="total_impuestos"> $ 0 </div> </td>
	            		</tr>
	            		<tr>
	            			<td style="text-align: right; font-weight: bold;"> Total factura: &nbsp; </td> <td> <div id="total_factura"> $ 0 </div> </td>
	            		</tr>
	            	</table>
				</div>

			</div>
			
		</div>
	</div>
	<br/><br/>
@endsection

@section('scripts')

	<script type="text/javascript">

		var dias_plazo;

		$(document).ready(function(){

			// Variables de cada línea de ingresos de registros.
			var producto_id, precio_total, costo_total, base_impuesto_total, valor_impuesto_total, tasa_impuesto, valor_total_descuento, cantidad, inv_producto_id, inv_bodega_id, inv_motivo_id;
			var costo_unitario = 0;
			var precio_unitario = 0;
			var base_impuesto_unitario = 0;
			var valor_impuesto_unitario = 0;
			var valor_unitario_descuento = 0;
			var tasa_descuento = 0;

			var hay_productos = 0;

			checkCookie();


            @if(!isset($registro))
			$('#fecha').val( get_fecha_hoy() );
			$('#fecha_recepcion').val( get_fecha_hoy() );
            @endif

			//$('#fecha_vencimiento').attr( 'readonly','readonly' );

			$('#proveedor_input').select( );

			$("#proveedor_input").after('<div id="div_list_suggestions"> </div>');

			$('#fecha').on('change',function(event){
				var fecha = new Date( $(this).val() );
				$('#fecha_vencimiento').val( actualizar_fecha_vencimiento( fecha ) );
		    	
		    	// Reset línea de registro
		    	$('#linea_ingreso_default input[type="text"]').val('');
				$('#linea_ingreso_default input[type="text"]').attr('style','background-color:#ECECE5;');
				$('#linea_ingreso_default input[type="text"]').attr('disabled','disabled');


				$('#inv_motivo_id').attr('style','background-color:#ECECE5;');
				$('#inv_motivo_id').attr('disabled','disabled');


				$('#precio_unitario').removeAttr('style');
				$('#precio_unitario').removeAttr('disabled');

				$('#inv_producto_id').removeAttr('style');
				$('#inv_producto_id').removeAttr('disabled');

			});


		    $('#proveedor_input').on('focus',function(){
		    	$(this).select();
		    });

			
			// Al ingresar número de identificacion o descripción del proveedor
		    $('#proveedor_input').on('keyup',function(){

		    	reset_campos_formulario();

		    	var codigo_tecla_presionada = event.which || event.keyCode;

		    	switch( codigo_tecla_presionada )
		    	{
		    		case 27:// 27 = ESC
						$('#div_list_suggestions').html('');
                		$('#div_list_suggestions').hide();
		    			break;

		    		case 40:// Flecha hacia abajo
		    			var item_activo = $("a.list-group-item.active");

						// Si es el útimo item, entonces no se mueve hacia abajo
						if( item_activo.attr('data-ultimo_item') == 1 )
						{
							return false;
						}
					
						item_activo.next().attr('class','list-group-item list-group-item-proveedor active');
						item_activo.attr('class','list-group-item list-group-item-proveedor');
						$('#proveedor_input').val( item_activo.next().html() );
		    			break;

		    		case 38:// Flecha hacia arriba
		    			var item_activo = $("a.list-group-item.active");

						// Si es el útimo item, entonces no se mueve hacia abajo
						if( item_activo.attr('data-primer_item') == 1 )
						{
							return false;
						}

						item_activo.prev().attr('class','list-group-item list-group-item-proveedor active');
						item_activo.attr('class','list-group-item list-group-item-proveedor');
						$('#proveedor_input').val( item_activo.prev().html() );
		    			break;

		    		case 13:// Al presionar Enter

		    			if ( $(this).val() == '' )
						{
							return false;
						}

		    			window[tecla_enter_on_keyup( $('a.list-group-item.active') ) ];
		    			break;

		    		default :
		    			// Si no se presiona tecla especial, se muestra listado de sugerencias

		    		// Manejo código de producto o nombre
		    		var campo_busqueda = 'descripcion';
		    		if( $.isNumeric( $(this).val() ) ){
			    		var campo_busqueda = 'numero_identificacion';
			    	}

			    	// Si la longitud es menor a tres, todavía no busca
				    if ( $(this).val().length < 2 ) { return false; }

                var url = '{{ url('compras_consultar_proveedores') }}';

					$.get( url, { texto_busqueda: $(this).val(), campo_busqueda: campo_busqueda, url_id: $('#url_id').val() } )
						.done(function( data ) {
							// Se llena el DIV con las sugerencias que arooja la consulta
			                $('#div_list_suggestions').show().html(data);
			                $('a.list-group-item.active').focus();
						});
		    			break;
		    	}	
		    });


		    function tecla_enter_on_keyup( item )
		    {
		    	if( item.attr('data-proveedor_id') === undefined )
				{
					alert('El proveedor ingresado no existe.');
					reset_campos_formulario();
				}else{
					seleccionar_proveedor( item );
				}
		    }


		    //Al hacer click en alguna de las sugerencias (escoger un producto)
            $(document).on('click','.list-group-item-proveedor', function(){
            	seleccionar_proveedor( $(this) );
            	return false;
            });


			// Al seleccionar una bodega, se ubica en el siguiente elemento
			$('#inv_bodega_id').change(function(){

				$('#inv_producto_id').select();

			});

			
			$('#doc_proveedor_prefijo').on('keyup',function(){
				var codigo_tecla_presionada = event.which || event.keyCode;
				if( codigo_tecla_presionada == 13 )
				{
					$('#doc_proveedor_consecutivo').focus();
				}
				
			});
			
			$('#doc_proveedor_consecutivo').on('keyup',function(){

				$('#popup_alerta').hide();

				var codigo_tecla_presionada = event.which || event.keyCode;
				if( codigo_tecla_presionada == 13 )
				{
					$('#inv_producto_id').select();
					$("html, body").animate( { scrollTop: $(document).height()+"px"} );
				}
				
				validar_documento_proveedor();

			});

			var ya_esta;
			function validar_documento_proveedor()
			{
                if ($('#url_id_transaccion').val() == 6) return false;
				url = '{{ url('compras_validar_documento_proveedor') }}';
				$.get( url, { proveedor_id: $('#proveedor_id').val(), doc_proveedor_prefijo: $('#doc_proveedor_prefijo').val(), doc_proveedor_consecutivo: $('#doc_proveedor_consecutivo').val() } )
					.done(function( data ) {

						if( data == 'true' )
						{
							ya_esta = true;
							$('#doc_proveedor_consecutivo').focus();
							$('#popup_alerta').show();
							$('#popup_alerta').css('background-color','red');
							$('#popup_alerta').text( 'Ya existe una factura ingresada para el proveedor con ese prefijo y consecutivo: ' + $('#doc_proveedor_prefijo').val() + ' - ' + $('#doc_proveedor_consecutivo').val() );
						}else{
							ya_esta = false;
						}
					});

				return ya_esta;
			}


		    $('[data-toggle="tooltip"]').tooltip();
		    var terminar = 0; // Al presionar ESC dos veces, se posiciona en el botón guardar
		    
		    // Al ingresar código, descripción o código de barras del producto
		    $('#inv_producto_id').on('keyup',function(event){

		    	$("[data-toggle='tooltip']").tooltip('hide');

		    	if ( validar_requeridos() == false )
				{
					return false;
				}

				var codigo_tecla_presionada = event.which || event.keyCode;

		    	switch( codigo_tecla_presionada )
		    	{
		    		case 27:// 27 = ESC
						terminar++;
						$('#suggestions').html('');
	                	$('#suggestions').hide();

	                	if ( terminar == 2 ){ 
	                		terminar = 0;
	                		$('#btn_guardar').focus(); 
	                	}
		    			break;

		    		case 40:// Flecha hacia abajo
		    			var item_activo = $("a.list-group-item.active");					
						item_activo.next().attr('class','list-group-item list-group-item-productos active');
						item_activo.attr('class','list-group-item list-group-item-productos');
						$('#inv_producto_id').val( item_activo.html() );
		    			break;

		    		case 38:// Flecha hacia arriba
		    			$(".flecha_mover:focus").prev().focus();
						var item_activo = $("a.list-group-item.active");					
						item_activo.prev().attr('class','list-group-item list-group-item-productos active');
						item_activo.attr('class','list-group-item list-group-item-productos');
						$('#inv_producto_id').val( item_activo.html() );
		    			break;

		    		case 13:// Al presionar Enter

		    			if ( $(this).val() == '' )
						{
							return false;
						}

		    			var item = $('a.list-group-item.active');
						
						if( item.attr('data-producto_id') === undefined )
						{
							alert('El producto ingresado no existe.');
							reset_linea_ingreso_default();
						}else{
							seleccionar_producto( item );
		                	consultar_existencia( $('#inv_bodega_id').val(), item.attr('data-producto_id') );
		                	return false;
						}
		    			break;

		    		default :
		    			if( $.isNumeric( $(this).val() ) ){
				    		var campo_busqueda = 'id'; // Busqueda por CODIGO (ID en base de datos)
				    	}else{
				    		var campo_busqueda = 'descripcion'; // Busqueda por NOMBRE

				    		// Si la longitud es menor a tres, todavía no busca
				    		if ( $(this).val().length < 2 ) { return false; }
				    	}

				    	terminar = 0;

				    	// Realizar consulta y mostar sugerencias
                var url = '{{ url('inv_consultar_productos') }}';

						var url_id = $('#url_id').val();

						$.get( url, { texto_busqueda: $(this).val(), campo_busqueda: campo_busqueda, url_id:url_id } )
							.done(function( data ) {
								//Escribimos las sugerencias que nos manda la consulta
				                $('#suggestions').show().html(data);
				                $('.list-group-item-productos:first').focus();
							});
		    			break;
		    	}
		    });


            //Al hacer click en alguna de las sugerencias (escoger un producto)
            $(document).on('click','.list-group-item-productos', function(){
                
            	seleccionar_producto( $(this) );

                // Consultar datos de existencia y costo y asignarlos a los inputs
                consultar_existencia( $('#inv_bodega_id').val(), $(this).attr('data-producto_id') );
            });


			/*
			** Al digitar la cantidad, se valida la existencia actual y se calcula el precio total
			*/
			$('#cantidad').keyup(function(event){

				if( validar_input_numerico( $(this) ) && $(this).val() > 0 )
				{
					cantidad = parseFloat( $(this).val() );

					if( $('#url_id_transaccion').val() == 40 ) 
					{ 
						// Si es una Nota Crédito Directa
						calcular_nuevo_saldo_a_la_fecha();
					}

					var codigo_tecla_presionada = event.which || event.keyCode;
					if( codigo_tecla_presionada == 13 )
					{
						/*$('#precio_unitario').removeAttr('disabled');
						$('#precio_unitario').attr('style','background-color:white;');*/
						$('#precio_unitario').select();
						return true;
						
					}

					// Si el costo_unitario del producto es cero (por algún motivo de la APP Inventarios, ejemplo al hacer ENSAMBLES)
					if ( costo_unitario == 0 || costo_unitario == "" ) 
					{
						costo_unitario = 0.0000001;
					}

					if ( !validar_existencia_actual() )
					{
						return false;
					}

					if ( $(this).val() != '')
					{
						calcular_valor_descuento();
						calcular_impuestos();
						calcular_precio_total();
					}

				}else{
					return false;
				}
			});


            // Al modificar el precio de compra
            $('#precio_unitario').keyup(function(event){
				
				if( validar_input_numerico( $(this) ) && $(this).val() > 0 )
				{
					precio_unitario = parseFloat( $(this).val() );

					var codigo_tecla_presionada = event.which || event.keyCode;
					if( codigo_tecla_presionada == 13 )
					{
						$('#tasa_descuento').select();			
					}
					
					calcular_valor_descuento();
					calcular_impuestos();
					calcular_precio_total();
				}else{
					$(this).select();
					return false;
				}

			});

            // Valores unitarios
			function calcular_impuestos()
			{
				var precio_compra = precio_unitario - valor_unitario_descuento;

	            base_impuesto_unitario = precio_compra / ( 1 + tasa_impuesto / 100 );

	            valor_impuesto_unitario = precio_compra - base_impuesto_unitario;

	            costo_unitario = base_impuesto_unitario;
			}


            $('#tasa_descuento').keyup(function(){

            	if( validar_input_numerico( $(this) ) )
				{	
					tasa_descuento = parseFloat( $(this).val() );

					var codigo_tecla_presionada = event.which || event.keyCode;
					if( codigo_tecla_presionada == 13 )
					{
						agregar_nueva_linea();
						return true;
					}

					// máximo valor permitido = 100
					if ( $(this).val() > 100 )
					{ 
						$(this).val(100);
					}
					
					calcular_valor_descuento();
					calcular_impuestos();
					calcular_precio_total();

				}else{

					$(this).select();
					return false;
				}
			});


			function calcular_valor_descuento()
			{
				// El descuento se calcula cuando el precio tiene el IVA incluido
				valor_unitario_descuento = precio_unitario * tasa_descuento / 100;
				$('#valor_unitario_descuento').val( valor_unitario_descuento );

				valor_total_descuento = valor_unitario_descuento * cantidad;
				$('#valor_total_descuento').val( valor_total_descuento );
			}


			function reset_descuento()
			{
				$('#tasa_descuento').val( 0 );
				calcular_valor_descuento();
			}
			

		    function seleccionar_proveedor(item_sugerencia)
            {

				// Asignar descripción al TextInput
                $('#proveedor_input').val( item_sugerencia.html() );
                $('#proveedor_input').css( 'background-color','white ' );

                // Asignar Campos ocultos
                $('#proveedor_id').val( item_sugerencia.attr('data-proveedor_id') );
                $('#clase_proveedor_id').val( item_sugerencia.attr('data-clase_proveedor_id') );
                $('#liquida_impuestos').val( item_sugerencia.attr('data-liquida_impuestos') );
                $('#core_tercero_id').val( item_sugerencia.attr('data-core_tercero_id') );

                // Asignar resto de campos
                $('#vendedor_id').val( item_sugerencia.attr('data-vendedor_id') );
                $('#inv_bodega_id').val( item_sugerencia.attr('data-inv_bodega_id') );


                var forma_pago = 'contado';
                dias_plazo = parseInt( item_sugerencia.attr('data-dias_plazo') );
                if ( dias_plazo > 0 ) { forma_pago = 'credito'; }
                $('#forma_pago').val( forma_pago );

                // Para llenar la fecha de vencimiento
                var fecha = new Date( $('#fecha').val() );
				
                $('#fecha_vencimiento').val( actualizar_fecha_vencimiento( fecha) );


                //Hacemos desaparecer el resto de sugerencias
                $('#div_list_suggestions').html('');
                $('#div_list_suggestions').hide();

                reset_tabla_ingreso();

                $('#fecha_recepcion').focus();
            }

            // Recibe objeto Date()
            function actualizar_fecha_vencimiento( fecha )
            {

            	fecha.setDate( fecha.getDate() + (dias_plazo + 1) );
				
				var mes = fecha.getMonth() + 1; // Se le suma 1, Los meses van de 0 a 11
				var dia = fecha.getDate();// + 1; // Se le suma 1,

                if( mes < 10 )
                {
                	mes = '0' + mes;
                }

                if( dia < 10 )
                {
                	dia = '0' + dia;
                }

                return fecha.getFullYear() + '-' +  mes + '-' + dia;
            }

            function seleccionar_producto(item_sugerencia)
            {
            	reset_linea_ingreso_default();
            	var fila = $('#linea_ingreso_default');

            	// Asignar ID del producto al campo oculto
            	inv_producto_id = item_sugerencia.attr('data-producto_id');

                // Asignar ID del motivo al campo oculto
                var mov = $('#inv_motivo_id').val().split('-');
				fila.find('.inv_motivo_id').html( mov[0] );

				// Asignar descripción del producto al TextInput
                $('#inv_producto_id').val( item_sugerencia.html() );
                //Hacemos desaparecer el resto de sugerencias
                $('#suggestions').html('');
                $('#suggestions').hide();
            }

            // Asignar valores de existecia_actual y costo_unitario
            function consultar_existencia(bodega_id, producto_id)
            {
            	$('#div_cargando').show();
                var url = '{{ url('compras_consultar_existencia_producto') }}';

				$.get( url, { transaccion_id: $('#core_tipo_transaccion_id').val(), liquida_impuestos: $('#liquida_impuestos').val(), bodega_id: bodega_id, producto_id: producto_id, fecha: $('#fecha').val(), proveedor_id: $('#proveedor_id').val() } )
					.done(function( respuesta ) {

						$('#div_cargando').hide();
					
						// Se valida la existencia actual
						$('#existencia_actual').val(respuesta.existencia_actual);
						$('#saldo_original').val( respuesta.existencia_actual );
						$('#tipo_producto').val(respuesta.tipo);

						$('#existencia_actual').attr('style','background-color:#97D897;'); // color verde

						if (respuesta.existencia_actual<=0)
						{
							$('#existencia_actual').attr('style','background-color:#FF8C8C;'); // color rojo
							
							var mov = $('#inv_motivo_id').val().split('-');
							// Si no es un motivo de entrada, no se permite seguir con existencia 0
							if ( mov[1] != 'entrada' && respuesta.tipo != 'servicio' ) 
							{	
								$('#inv_producto_id').select();
								return false;
							}
						}

						costo_unitario = respuesta.precio_compra;
						precio_unitario = respuesta.precio_compra;
						tasa_impuesto = respuesta.tasa_impuesto;

						if ( tasa_impuesto > 0 )
						{
							costo_unitario = respuesta.base_impuesto;
						}

						// Asignar datos a los controles (formateados visualmente para el usuario)
						//var precio_compra = 
						$('#precio_unitario').val( respuesta.precio_compra  );
						$('#tasa_impuesto').val( respuesta.tasa_impuesto + '%' );

						// Se pasa a ingresar las cantidades
						$('#cantidad').removeAttr('disabled');
						$('#cantidad').attr('style','background-color:white;');
						if ($('#ingreso_registros').attr('data-ocultar-cantidad') === '1') {
                $('#cantidad').val(1).trigger('keyup');
                $('#precio_unitario').select();
            } else {
                $('#cantidad').select();
            }

						return true;
					});
            }

			/*
				validar_existencia_actual
			*/
			function validar_existencia_actual()
			{
				return true;
			}


            $('#btn_agregar_nueva_linea').removeAttr('onclick').on('click', function(event) {
                event.preventDefault(); agregar_nueva_linea();
            });
			var numero_linea = 1;
			function agregar_nueva_linea()
            {
                cantidad = Number($('#cantidad').val());
                precio_unitario = Number($('#precio_unitario').val());
                tasa_descuento = Number($('#tasa_descuento').val());
                if (!inv_producto_id || !isFinite(cantidad) || cantidad <= 0 || !isFinite(precio_unitario) || precio_unitario < 0 || !isFinite(tasa_descuento) || tasa_descuento < 0 || tasa_descuento > 100) {
                    alert('Revise el producto, cantidad, precio y descuento de la línea.'); return false;
                }
                calcular_valor_descuento(); calcular_impuestos();
				if ( !calcular_precio_total() )
				{
					return false;
				}

				if ( !validar_existencia_actual() )
				{
					return false;
				}

				if( $('#url_id_transaccion').val() == 40 ) 
				{ 
					// Si es una Nota Crédito Directa (salida de invetario)
					validacion_saldo_movimientos_posteriores();
				}else{
					agregar_la_linea()
				}

				
			}

			function agregar_la_linea()
			{
				// Se escogen los campos de la fila ingresada
				var fila = $('#linea_ingreso_default');

				// agregar nueva fila a la tabla
				$('#ingreso_registros').find('tbody:last').append('<tr class="linea_registro" data-numero_linea="'+numero_linea+'">' + generar_string_celdas( fila ) + '</tr>');
				
				// Se calculan los totales
				calcular_totales();

				hay_productos++;
				$('#numero_lineas').text(hay_productos);

				// Bajar el Scroll hasta el final de la página
				$("html, body").animate( { scrollTop: $(document).height()+"px"} );

				reset_linea_ingreso_default();

				numero_linea++;
			}



			// Crea la cadena de la celdas que se agregarán a la línea de ingreso de productos
			// Debe ser complatible con las columnas de la tabla de ingreso de registros
			function generar_string_celdas( fila )
			{
                var datos = {
                    inv_motivo_id: 11, inv_bodega_id: $('#inv_bodega_id').val(), inv_producto_id: inv_producto_id,
                    costo_unitario: costo_unitario, precio_unitario: precio_unitario,
                    base_impuesto: Math.round(precio_total / (1 + tasa_impuesto / 100) * 100) / 100, tasa_impuesto: tasa_impuesto,
                    valor_impuesto: precio_total - Math.round(precio_total / (1 + tasa_impuesto / 100) * 100) / 100, cantidad: cantidad,
                    costo_total: costo_unitario * cantidad, precio_total: precio_total,
                    tasa_descuento: tasa_descuento, valor_total_descuento: Math.round(valor_total_descuento * 100) / 100
                };
                var columnas = {!! json_encode($tabla->datos['columnas']) !!};
                var visibles = [' ', $('#inv_producto_id').val(), $('#inv_motivo_id option:selected').text(),
                    $('#existencia_actual').val(), cantidad, '$ ' + new Intl.NumberFormat('de-DE').format(precio_unitario),
                    tasa_descuento + '%', '$ ' + new Intl.NumberFormat('de-DE').format(valor_total_descuento),
                    tasa_impuesto + '%', '$ ' + new Intl.NumberFormat('de-DE').format(precio_total)];
                var indice = 0;
                var filaNueva = $('<tr>');
                columnas.forEach(function(columna) {
                    var celda = $('<td>');
                    if (columna.name) {
                        celda.hide().append($('<div>').addClass(columna.name).text(datos[columna.name] || 0));
                    } else if (indice < visibles.length) {
                        celda.text(visibles[indice++]);
                    } else {
                        celda.append('<button type="button" class="btn btn-default btn-xs btn_editar_linea" title="Editar"><i class="fa fa-pencil"></i></button> ' +
                            '<button type="button" class="btn btn-danger btn-xs btn_eliminar" title="Eliminar"><i class="fa fa-trash"></i></button>');
                    }
                    filaNueva.append(celda);
                });
                return filaNueva.html();
            }

            $(document).on('click', '.btn_editar_linea', function() {
                var fila = $(this).closest('tr');
                if (inv_producto_id > 0) { alert('Termine de agregar la línea actual.'); return; }
                inv_producto_id = parseInt(fila.find('.inv_producto_id').text(), 10);
                $('#inv_producto_id').val(fila.children('td').filter(function() { return $(this).css('display') !== 'none'; }).eq(1).text());
                cantidad = parseFloat(fila.find('.cantidad').text());
                precio_unitario = parseFloat(fila.find('.precio_unitario').text());
                tasa_descuento = parseFloat(fila.find('.tasa_descuento').text());
                tasa_impuesto = parseFloat(fila.find('.tasa_impuesto').text());
                $('#cantidad').prop('disabled', false).val(cantidad);
                $('#precio_unitario').val(precio_unitario);
                $('#tasa_descuento').val(tasa_descuento);
                $('#tasa_impuesto').val(tasa_impuesto + '%');
                calcular_valor_descuento(); calcular_impuestos(); calcular_precio_total();
                fila.remove(); hay_productos--;
                $('#numero_lineas').text(hay_productos); calcular_totales();
                $('#cantidad').focus();
            });

            @if(isset($registro))
                dias_plazo = Math.max(0, Math.round((new Date($('#fecha_vencimiento').val()) - new Date($('#fecha').val())) / 86400000));
                $('#proveedor_input').val({!! json_encode($registro->proveedor->tercero->get_label_to_show(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!});
                $('#inv_bodega_id').val({{ (int)$proveedor_edicion->inv_bodega_id }});
                $('#core_tipo_doc_app_id').prop('disabled', true);
                var lineasIniciales = {!! json_encode($lineas_edicion, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};
                lineasIniciales.forEach(function(linea) {
                    inv_producto_id = linea.inv_producto_id;
                    cantidad = parseFloat(linea.cantidad);
                    tasa_impuesto = parseFloat(linea.tasa_impuesto);
                    tasa_descuento = parseFloat(linea.tasa_descuento || 0);
                    // Algunas órdenes antiguas almacenaron el precio neto como precio unitario.
                    precio_unitario = parseFloat(linea.precio_unitario);
                    var totalGuardado = parseFloat(linea.precio_total);
                    if (Math.abs(Math.round(precio_unitario * cantidad * (1 - tasa_descuento / 100) * 100) / 100 - totalGuardado) > 0.005) {
                        precio_unitario = (totalGuardado + parseFloat(linea.valor_total_descuento || 0)) / cantidad;
                    }
                    $('#inv_producto_id').val(linea.item ? linea.item.descripcion : linea.inv_producto_id);
                    $('#existencia_actual').val('');
                    calcular_valor_descuento(); calcular_impuestos(); calcular_precio_total();
                    $('#ingreso_registros tbody').append('<tr class="linea_registro">' + generar_string_celdas($('#linea_ingreso_default')) + '</tr>');
                    hay_productos++;
                });
                $('#numero_lineas').text(hay_productos); calcular_totales(); reset_linea_ingreso_default();
            @endif

			/*
			** Al eliminar una fila
			*/
			$(document).on('click', '.btn_eliminar', function(event) {
				event.preventDefault();
				var fila = $(this).closest("tr");

				fila.remove();

				calcular_totales();

				hay_productos--;
				$('#numero_lineas').text(hay_productos);

				if ( hay_productos == 0)
				{
					$('#proveedor_input').removeAttr('disabled');
					$('#fecha').removeAttr('disabled');
				}

				reset_linea_ingreso_default();

			});

            $('#cantidad, #precio_unitario, #tasa_descuento').on('input change', function() {
                cantidad = Number($('#cantidad').val()); precio_unitario = Number($('#precio_unitario').val());
                tasa_descuento = Number($('#tasa_descuento').val());
                calcular_valor_descuento(); calcular_impuestos(); calcular_precio_total();
            });

			// GUARDAR EL FORMULARIO
			$('#btn_guardar').click(function(event){
				event.preventDefault();

				var object = $('#ingreso_registros').val();
				
				if( typeof object == typeof undefined){
					// Si no existe la tabla de ingreso_registros, se envía el formulario
					// Esto es para los otros modelos que usan el ModeloController y que no
					// son una transacción
					$('#form_create').submit();
				}

				if ( !validar_todo() )
				{
					return false;
				}

				// Desactivar el click del botón
				$( this ).off( event );
				
				$('#linea_ingreso_default').remove();

				if ( $('#tipo_transaccion').val() == 'factura_directa' ) 
				{

					// Se transfoma la tabla a formato JSON a través de un plugin JQuery
					var table = $('#ingreso_registros').tableToJSON();

			 		// No se puede enviar controles disabled
			 		$('#fecha').removeAttr('disabled');
				}else{

					var table = $('#tabla_registros_documento').tableToJSON();					
				}

				// Se asigna el objeto JSON a un campo oculto del formulario
		 		$('#lineas_registros').val( JSON.stringify(table) );

		 		// Se envía el formulario
				$('#form_create').submit();
					
			});

			function validar_todo()
			{
                if (inv_producto_id > 0) { alert('Agregue la línea en edición antes de guardar.'); return false; }
				
				if ( !validar_requeridos() ) { return false; }

				if( hay_productos == 0) 
				{
					alert('No ha ingresado productos.');
					reset_linea_ingreso_default();
					return false;		  			
				}

				return true;
			}

			var control_requeridos; // es global para que se pueda usar dentro de la función each() de abajo
			function validar_requeridos()
			{
				control_requeridos = true;
				$( "*[required]" ).each(function() {
					if ( $(this).val() == "" )
					{
					  $(this).focus();
					  alert( 'Este campo es requerido: ' + $(this).attr('name') );
					  control_requeridos = false;
					  return false;
					}
				});

				return control_requeridos;
			}

			function reset_campos_formulario()
			{
				$('#proveedor_id').val( '' );
				$('#proveedor_input').css( 'background-color','#FF8C8C' );
                $('#vendedor_id').val( '' );
                $('#inv_bodega_id').val( '' );
                $('#forma_pago').val( 'contado' );
				$('#fecha_vencimiento').val( '' );
                $('#lista_precios_id').val( '' );
                $('#lista_descuentos_id').val( '' );
                $('#liquida_impuestos').val( '' );
			}

			function reset_tabla_ingreso()
			{
                hay_productos = 0; $('#numero_lineas').text(0);
				$('.linea_registro').each(function( ){
					$(this).remove();
				});

				// reset totales
				$('#total_cantidad').text( '0' );

				// Subtotal (Sumatoria de base_impuestos por cantidad)
				$('#subtotal').text( '$ 0' );

				$('#descuento').text( '$ 0' );

				// Total impuestos (Sumatoria de valor_impuesto por cantidad)
				$('#total_impuestos').text( '$ 0' );

				// Total factura  (Sumatoria de precio_total)
				$('#total_factura').text( '$ 0' );


				reset_linea_ingreso_default()
			}


			function reset_linea_ingreso_default()
			{
				$('#linea_ingreso_default input[type="text"]').val('0');
				$('#linea_ingreso_default input[type="text"]').attr('style','background-color:#ECECE5;');
				$('#linea_ingreso_default input[type="text"]').attr('disabled','disabled');


				$('#inv_motivo_id').attr('style','background-color:#ECECE5;');
				$('#inv_motivo_id').attr('disabled','disabled');


				$('#precio_unitario').removeAttr('style');
				$('#precio_unitario').removeAttr('disabled');

				$('#tasa_descuento').removeAttr('style');
				$('#tasa_descuento').removeAttr('disabled');

				$('#valor_total_descuento').removeAttr('style');
				$('#valor_total_descuento').removeAttr('disabled');

				$('#valor_unitario_descuento').removeAttr('style');
				$('#valor_unitario_descuento').removeAttr('disabled');

				$('#inv_producto_id').val('');
				$('#inv_producto_id').removeAttr('style');
				$('#inv_producto_id').removeAttr('disabled');
				$('#inv_producto_id').select();
				$("[data-toggle='tooltip']").tooltip('show');

				producto_id = 0; inv_producto_id = 0; precio_total = 0; costo_total = 0; base_impuesto_total = 0; valor_impuesto_total = 0; tasa_impuesto = 0; tasa_descuento = 0; valor_total_descuento = 0; cantidad = 0; costo_unitario = 0; precio_unitario = 0; base_impuesto_unitario = 0; valor_impuesto_unitario = 0; valor_unitario_descuento = 0;
			}

			function calcular_precio_total()
			{
				precio_total = Math.round((precio_unitario - valor_unitario_descuento) * cantidad * 100) / 100;
				
				$('#precio_total').val(0);

				if( $.isNumeric( precio_total ) && precio_total >= 0 )
				{
					$('#precio_total').val( precio_total );
					return true;
				}else{
					precio_total = 0;
					return false;
				}
			}

			function calcular_totales()
			{	
				var cantidad = 0.0;
				var subtotal = 0.0;
				var valor_total_descuento = 0.0;
				var total_impuestos = 0.0;
				var total_factura = 0.0;
				$('.linea_registro').each(function()
				{
				    cantidad += parseFloat( $(this).find('.cantidad').text() );
				    subtotal += parseFloat( $(this).find('.base_impuesto').text() );
				    valor_total_descuento += parseFloat( $(this).find('.valor_total_descuento').text() );
				    total_impuestos += parseFloat( $(this).find('.valor_impuesto').text() );
				    total_factura += parseFloat( $(this).find('.precio_total').text() );

				});
				$('#total_cantidad').text( new Intl.NumberFormat("de-DE").format( cantidad ) );

				// Subtotal (Sumatoria de base_impuestos por cantidad)
				//var valor = ;
				$('#subtotal').text( '$ ' + new Intl.NumberFormat("de-DE").format( (subtotal + valor_total_descuento).toFixed(2) )  );

				$('#descuento').text( '$ ' + new Intl.NumberFormat("de-DE").format( valor_total_descuento.toFixed(2) )  );

				// Total impuestos (Sumatoria de valor_impuesto por cantidad)
				$('#total_impuestos').text( '$ ' + new Intl.NumberFormat("de-DE").format( total_impuestos.toFixed(2) ) );

				// Total factura  (Sumatoria de precio_total)
				$('#total_factura').text( '$ ' + new Intl.NumberFormat("de-DE").format( total_factura.toFixed(2) ) );
				
			}


			function setCookie(cname, cvalue, exdays) {
			  var d = new Date();
			  d.setTime(d.getTime() + (exdays * 24 * 60 * 60 * 1000));
			  var expires = "expires="+d.toUTCString();
			  document.cookie = cname + "=" + cvalue + ";" + expires + ";path=/";
			}

			function getCookie(cname) {
			  var name = cname + "=";
			  var ca = document.cookie.split(';');
			  for(var i = 0; i < ca.length; i++) {
			    var c = ca[i];
			    while (c.charAt(0) == ' ') {
			      c = c.substring(1);
			    }
			    if (c.indexOf(name) == 0) {
			      return c.substring(name.length, c.length);
			    }
			  }
			  return "";
			}

			function checkCookie() {
			  var modo_ingreso_codigo_de_barra = getCookie("modo_ingreso_codigo_de_barra");

			  if (modo_ingreso_codigo_de_barra == "true" || modo_ingreso_codigo_de_barra == "")
			  {
		        $('#modo_ingreso').attr('checked','checked');
		        $('#modo_ingreso').val( "true" );
			  }else{
			  	$('#modo_ingreso').removeAttr('checked');
		        $('#modo_ingreso').val( "false" );
			  }
			}

			function consultar_entradas_pendientes()
			{
				$('#div_entradas_pendientes').hide();
				url = '{{ url('compras_consultar_entradas_pendientes') }}';
				$.get( url, { core_tercero_id: $('#core_tercero_id').val() } )
					.done(function( data ) {
						if ( data != 'sin_registros')
						{
							$('#div_entradas_pendientes').show( 500 );
							$('#listado_entradas_pendientes').html( data );
							$('.td_boton').show();
		                	$('.btn_agregar_documento').show();
		                	$('#div_ingreso_registros').hide();
						}else{
							$('#div_ingreso_registros').show( 500 );
						}
						return false;
					});/**/
			}

			$("#btn_cerrar_alert").on('click', function(){
				$('#div_entradas_pendientes').hide();

				$('#listado_entradas_seleccionadas').hide();
				$('#tabla_registros_documento').find('tbody').append( '' );
				hay_productos = 0;

				$('#tipo_transaccion').val( 'factura_directa' );

				cambiar_action_form( 'compras' );
				
				$('#div_ingreso_registros').show( 500 );
				$('#doc_proveedor_consecutivo').focus();
			});


			$(document).on('click', '.btn_agregar_documento', function(event) 
			{
				event.preventDefault();

				$('#tipo_transaccion').val( 'factura_entrada_pendiente' );

				cambiar_action_form( 'factura_entrada_pendiente' );

				$('#listado_entradas_seleccionadas').show();
				$(this).hide();
				$('#tabla_registros_documento').find('tbody:last').append( $(this).closest("tr") );
				hay_productos = 1;
			});
			
			function cambiar_action_form( nueva_accion )
			{
				var accion = $('#form_create').attr('action');
				var n = accion.search('compras');

				if( n === -1 )
				{
					// No está la palabra compras
					n = accion.search('factura_entrada_pendiente');
					$('#form_create').attr('action', accion.substr(0,n) + nueva_accion );
				}else{
					$('#form_create').attr('action', accion.substr(0,n) + nueva_accion );
				}
			}


			// Para las notas crédito directas (salida de inventario)
			function calcular_nuevo_saldo_a_la_fecha()
			{
				// 0 es la cantidad_original
				var nuevo_saldo = parseFloat( $('#saldo_original').val() ) + 0 - parseFloat( $('#cantidad').val() );

				$('#existencia_actual').val( nuevo_saldo );
			}
            
            function validacion_saldo_movimientos_posteriores( )
            {

            	// Se escogen los campos de la fila ingresada
				var fila = $('#linea_ingreso_default');

                var url = '{{ url('inv_validacion_saldo_movimientos_posteriores') }}/' + $('#inv_bodega_id').val() + '/' + inv_producto_id + '/' + $('#fecha').val() + '/' + cantidad + '/' + $('#existencia_actual').val() + '/salida';

                $.get( url )
                    .done( function( data ) {
                        if ( data != 0 )
                        {
                            $('#popup_alerta_danger').show();
                            $('#popup_alerta_danger').text( data );
                        }else{
                            $('#popup_alerta_danger').hide();
                            agregar_la_linea();
                        }
                    });
            }
			

		});
	</script>
@endsection
