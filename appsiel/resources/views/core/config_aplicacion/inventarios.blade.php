@extends('layouts.principal')

@section('content')
	{{ Form::bsMigaPan($miga_pan) }}
	<hr>

	@include('layouts.mensajes')

	<div class="container-fluid">
		<div class="marco_formulario">
		    {!! $parametros['titulo'] !!}
		    <hr>

		    {{ Form::open(['url'=>'guardar_config','id'=>'form_create','files' => true]) }}

		    	<!--
					// NOTA: La variable que no sea enviada en el request (a través de un input) será borrada del archivo de configuración
        			// Si se quiere agregar una nueva variable al archivo de configuración, hay que agregar también un campo nuevo a este formulario
		    	-->

				<?php 
					$arr_motivos = App\Inventarios\InvMotivo::opciones_campo_select();
				?>

				{{ Form::hidden('titulo', $parametros['titulo'] ) }}

				<h4> Parámetros Generales  </h4>
                <div class="row">
                    <div class="col-md-6">
                        {{ Form::bsSelect('kardex_fecha_posterior_al_final_dia', $parametros['kardex_fecha_posterior_al_final_dia'] ?? 0, 'Kardex: documentos registrados posteriormente al final del día', ['No', 'Sí'], ['class' => 'form-control']) }}
                        <p class="help-block">Si el documento se creó en un día posterior a la fecha del movimiento, se ordena al final de la fecha del movimiento. Solo afecta el orden del kardex; conserva la regla de los turnos operativos.</p>
                    </div>
                </div>
				<hr>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$mostrar_columna_referencia_en_reportes = 0;
								if( isset($parametros['mostrar_columna_referencia_en_reportes'] ) )
								{
									$mostrar_columna_referencia_en_reportes = $parametros['mostrar_columna_referencia_en_reportes'];
								}
							?>
							{{ Form::bsSelect('mostrar_columna_referencia_en_reportes', $mostrar_columna_referencia_en_reportes, 'Mostrar campo Referencia en Reportes', ['No','Si'], ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$codigo_principal_manejo_productos = 0;
								if( isset($parametros['codigo_principal_manejo_productos'] ) )
								{
									$codigo_principal_manejo_productos = $parametros['codigo_principal_manejo_productos'];
								}
							?>
							{{ Form::bsSelect('codigo_principal_manejo_productos', $codigo_principal_manejo_productos, 'Código principal manejo productos', ['item_id' => 'ID', 'referencia' => 'Referencia'], ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$tolerancia_stock_minimo = 0;
								if( isset($parametros['tolerancia_stock_minimo'] ) )
								{
									$tolerancia_stock_minimo = $parametros['tolerancia_stock_minimo'];
								}
							?>
							{{ Form::bsText('tolerancia_stock_minimo', $tolerancia_stock_minimo, 'Tolerancia stock mínimo (%)', ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$usar_inventario_fisico_por_horas = 0;
								if ( isset($parametros['usar_inventario_fisico_por_horas']) )
								{
									$usar_inventario_fisico_por_horas = $parametros['usar_inventario_fisico_por_horas'];
								}
							?>
							{{ Form::bsSelect('usar_inventario_fisico_por_horas', $usar_inventario_fisico_por_horas, 'Usar Inventario Físico por horas', ['0' => 'No, usar solo la fecha', '1' => 'Sí, usar apertura y cierre del turno'], ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">
					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$dias_sin_movimiento_producto_bodega = 0;
								if ( isset($parametros['dias_sin_movimiento_producto_bodega']) )
								{
									$dias_sin_movimiento_producto_bodega = $parametros['dias_sin_movimiento_producto_bodega'];
								}
							?>
							<div class="form-group">
								<label class="control-label col-sm-3 col-md-3" for="dias_sin_movimiento_producto_bodega">Días sin movimiento por producto y bodega:</label>
								<div class="col-sm-9 col-md-9">
									{{ Form::number('dias_sin_movimiento_producto_bodega', $dias_sin_movimiento_producto_bodega, ['class'=>'form-control', 'id'=>'dias_sin_movimiento_producto_bodega', 'min'=>'0', 'step'=>'1', 'required'=>'required']) }}
									<small class="help-block">Use 0 para desactivar. Al cumplir estos días sin movimientos, el producto se ocultará del resumen y de las existencias de esa bodega.</small>
								</div>
							</div>
						</div>
					</div>

					<div class="col-md-6">
						&nbsp;
					</div>
				</div>

				<h4> Parámetros por defecto creación de Productos  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$item_impuesto_id = 1;
								if( isset($parametros['item_impuesto_id'] ) )
								{
									$item_impuesto_id = $parametros['item_impuesto_id'];
								}
							?>
							{{ Form::bsSelect('item_impuesto_id', $item_impuesto_id, 'Impuesto', App\Contabilidad\Impuesto::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$item_lista_precios_id = 0;
								if( isset($parametros['item_lista_precios_id'] ) )
								{
									$item_lista_precios_id = $parametros['item_lista_precios_id'];
								}
							?>
							{{ Form::bsSelect('item_lista_precios_id', $item_lista_precios_id, 'Lista de precios de venta', App\Ventas\ListaPrecioEncabezado::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$item_bodega_principal_id = 0;
								if( isset($parametros['item_bodega_principal_id'] ) )
								{
									$item_bodega_principal_id = $parametros['item_bodega_principal_id'];
								}
							?>
							{{ Form::bsSelect('item_bodega_principal_id', $item_bodega_principal_id, 'Bodega principal', App\Inventarios\InvBodega::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							&nbsp;
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$mostrar_talla_en_descripcion_items = 0;
								if( isset($parametros['mostrar_talla_en_descripcion_items'] ) )
								{
									$mostrar_talla_en_descripcion_items = $parametros['mostrar_talla_en_descripcion_items'];
								}
							?>
							{{ Form::bsSelect('mostrar_talla_en_descripcion_items', $mostrar_talla_en_descripcion_items, 'Mostrar talla (unidad_medida2) en descripción ítems', ['No','Si'], ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$mostrar_referencia_en_descripcion_items = 0;
								if( isset($parametros['mostrar_referencia_en_descripcion_items'] ) )
								{
									$mostrar_referencia_en_descripcion_items = $parametros['mostrar_referencia_en_descripcion_items'];
								}
							?>
							{{ Form::bsSelect('mostrar_referencia_en_descripcion_items', $mostrar_referencia_en_descripcion_items, 'Mostrar referencia en descripción ítems', [ 'No', 'Si' ], ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$modelo_id_default_creacion_items = 22;
								if( isset($parametros['modelo_id_default_creacion_items'] ) )
								{
									$modelo_id_default_creacion_items = $parametros['modelo_id_default_creacion_items'];
								}
							?>
							{{ Form::bsSelect('modelo_id_default_creacion_items', $modelo_id_default_creacion_items, 'Catálogo por defecto para la creación de ítems', [ 22 => 'Ítems', 315 => 'Prendas', 220 => 'Servicios' ], ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							&nbsp;
						</div>
					</div>

				</div>

				<h4> Parámetros para costeo de productos  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$maneja_costo_promedio_por_bodegas = '';
								if( isset($parametros['maneja_costo_promedio_por_bodegas'] ) )
								{
									$maneja_costo_promedio_por_bodegas = $parametros['maneja_costo_promedio_por_bodegas'];
								}
							?>
							{{ Form::bsSelect('maneja_costo_promedio_por_bodegas', $maneja_costo_promedio_por_bodegas, 'Maneja costo promedio por bodegas', [''=>'', 'No','Si'], ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						&nbsp;
					</div>

				</div>

				<h4> Parámetros de Ensambles/Fabricaciones de Recetas/Kits</h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$core_tipo_transaccion_id = 4;
								if( isset($parametros['core_tipo_transaccion_id'] ) )
								{
									$core_tipo_transaccion_id = $parametros['core_tipo_transaccion_id'];
								}
							?>
							{{ Form::bsSelect('core_tipo_transaccion_id', $core_tipo_transaccion_id, 'Tipo de transacción Default', App\Sistema\TipoTransaccion::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$core_tipo_doc_app_id = 9;
								if( isset($parametros['core_tipo_doc_app_id'] ) )
								{
									$core_tipo_doc_app_id = $parametros['core_tipo_doc_app_id'];
								}
							?>
							{{ Form::bsSelect('core_tipo_doc_app_id', $core_tipo_doc_app_id, 'Tipo Doc. Default', App\Core\TipoDocApp::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$core_tercero_id = 0;
								if( isset($parametros['core_tercero_id'] ) )
								{
									$core_tercero_id = $parametros['core_tercero_id'];
								}
							?>
							{{ Form::bsSelect('core_tercero_id', $core_tercero_id, 'Tercero default', App\Core\Tercero::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							&nbsp;
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$motivo_salida_id = 0;
								if( isset($parametros['motivo_salida_id'] ) )
								{
									$motivo_salida_id = $parametros['motivo_salida_id'];
								}
							?>
							{{ Form::bsSelect('motivo_salida_id', $motivo_salida_id, 'Motivo salida default', $arr_motivos, ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$motivo_entrada_id = 0;
								if( isset($parametros['motivo_entrada_id'] ) )
								{
									$motivo_entrada_id = $parametros['motivo_entrada_id'];
								}
							?>
							{{ Form::bsSelect('motivo_entrada_id', $motivo_entrada_id, 'Motivo entrada default', $arr_motivos, ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$generare_ensamble_automatico_en_salidas_mercancias = '0';
								if( isset($parametros['generare_ensamble_automatico_en_salidas_mercancias'] ) )
								{
									$generare_ensamble_automatico_en_salidas_mercancias = $parametros['generare_ensamble_automatico_en_salidas_mercancias'];
								}
							?>
							{{ Form::bsSelect('generare_ensamble_automatico_en_salidas_mercancias', $generare_ensamble_automatico_en_salidas_mercancias, 'Generar Ensamble automático en salidas de mercancias', ['No','Si'], ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						&nbsp;
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$categoria_id_paquetes_con_materiales_ocultos = 0;
								if( isset($parametros['categoria_id_paquetes_con_materiales_ocultos'] ) )
								{
									$categoria_id_paquetes_con_materiales_ocultos = $parametros['categoria_id_paquetes_con_materiales_ocultos'];
								}
							?>
							{{ Form::bsSelect('categoria_id_paquetes_con_materiales_ocultos', $categoria_id_paquetes_con_materiales_ocultos, 'Grupo de Inventarios para paquetes con materiales ocultos', App\Inventarios\InvGrupo::opciones_campo_select(), []) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							&nbsp;
						</div>
					</div>

				</div>

				<h5> Manejo de Platillos con Contorno </h5>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$manejar_platillos_con_contorno = 0;
								if( isset($parametros['manejar_platillos_con_contorno'] ) )
								{
									$manejar_platillos_con_contorno = $parametros['manejar_platillos_con_contorno'];
								}
							?>
							{{ Form::bsSelect('manejar_platillos_con_contorno', $manejar_platillos_con_contorno, 'Permitir el manejo de platillos con Contorno', ['No','Si'], []) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							&nbsp;
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$categoria_id_platillos_con_contornos = '';
								if( isset($parametros['categoria_id_platillos_con_contornos'] ) )
								{
									$categoria_id_platillos_con_contornos = $parametros['categoria_id_platillos_con_contornos'];
								}

								$valores = '';
								if ( is_array($categoria_id_platillos_con_contornos) ) 
								{
									$es_el_primero = true;
									foreach( $categoria_id_platillos_con_contornos AS $key => $value )
									{
										global $valores;

										if ($es_el_primero) {
											$valores = $value;
											$es_el_primero = false;
										}else{
											$valores .=  ',' . $value;
										}
									    
									}
								}

								$opciones = App\Inventarios\InvGrupo::where('estado','Activo')->get();

						        $grupos_inventario = [];
						        foreach ($opciones as $opcion)
						        {
						            $grupos_inventario[$opcion->id] = $opcion->descripcion;
						        }
							?>
							{{ Form::bsCheckBox('categoria_id_platillos_con_contornos', $valores, 'Grupo de Inventarios para Platillos que manejan contornos', $grupos_inventario, ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$categoria_id_items_contorno = 0;
								if( isset($parametros['categoria_id_items_contorno'] ) )
								{
									$categoria_id_items_contorno = $parametros['categoria_id_items_contorno'];
								}
							?>
							{{ Form::bsSelect('categoria_id_items_contorno', $categoria_id_items_contorno, 'Grupo de Inventarios para Ítems Contorno', App\Inventarios\InvGrupo::opciones_campo_select(), []) }}
						</div>
					</div>

				</div>


				<h4> Parámetros por defecto creación Entradas de almacén  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
									$ea_tipo_transaccion_id = 4;
								if( isset($parametros['ea_tipo_transaccion_id'] ) )
								{
									$ea_tipo_transaccion_id = $parametros['ea_tipo_transaccion_id'];
								}
							?>
							{{ Form::bsSelect('ea_tipo_transaccion_id', $ea_tipo_transaccion_id, 'Tipo de transacción', App\Sistema\TipoTransaccion::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
									$ea_tipo_doc_app_id = 9;
								if( isset($parametros['ea_tipo_doc_app_id'] ) )
								{
									$ea_tipo_doc_app_id = $parametros['ea_tipo_doc_app_id'];
								}
							?>
							{{ Form::bsSelect('ea_tipo_doc_app_id', $ea_tipo_doc_app_id, 'Tipo Documento', App\Core\TipoDocApp::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
									$ea_tercero_id = 1;
								if( isset($parametros['ea_tercero_id'] ) )
								{
									$ea_tercero_id = $parametros['ea_tercero_id'];
								}
							?>
							{{ Form::bsSelect('ea_tercero_id', $ea_tercero_id, 'Tercero', App\Core\Tercero::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
									$ea_motivo_id = 1;
								if( isset($parametros['ea_motivo_id'] ) )
								{
									$ea_motivo_id = $parametros['ea_motivo_id'];
								}
							?>
							{{ Form::bsSelect('ea_motivo_id', $ea_motivo_id, 'Motivo entrada', $arr_motivos, ['class'=>'combobox']) }}
						</div>
					</div>

				</div>

				<h4> Parámetros por defecto creación Ajustes de Inventarios  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
									$ai_tipo_transaccion_id = 28;
								if( isset($parametros['ai_tipo_transaccion_id'] ) )
								{
									$ai_tipo_transaccion_id = $parametros['ai_tipo_transaccion_id'];
								}
							?>
							{{ Form::bsSelect('ai_tipo_transaccion_id', $ai_tipo_transaccion_id, 'Tipo de transacción', App\Sistema\TipoTransaccion::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
									$ai_tipo_doc_app_id = 33;
								if( isset($parametros['ai_tipo_doc_app_id'] ) )
								{
									$ai_tipo_doc_app_id = $parametros['ai_tipo_doc_app_id'];
								}
							?>
							{{ Form::bsSelect('ai_tipo_doc_app_id', $ai_tipo_doc_app_id, 'Tipo Documento', App\Core\TipoDocApp::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$ai_motivo_entrada_id = 13;
								if( isset($parametros['ai_motivo_entrada_id'] ) )
								{
									$ai_motivo_entrada_id = $parametros['ai_motivo_entrada_id'];
								}
							?>
							{{ Form::bsSelect('ai_motivo_entrada_id', $ai_motivo_entrada_id, 'Motivo entrada default', $arr_motivos, ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$ai_motivo_salida_id = 14;
								if( isset($parametros['ai_motivo_salida_id'] ) )
								{
									$ai_motivo_salida_id = $parametros['ai_motivo_salida_id'];
								}
							?>
							{{ Form::bsSelect('ai_motivo_salida_id', $ai_motivo_salida_id, 'Motivo salida default', $arr_motivos, ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
									$ai_tercero_id = 1;
								if( isset($parametros['ai_tercero_id'] ) )
								{
									$ai_tercero_id = $parametros['ai_tercero_id'];
								}
							?>
							{{ Form::bsSelect('ai_tercero_id', $ai_tercero_id, 'Tercero', App\Core\Tercero::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							&nbsp;
						</div>
					</div>

				</div>


				<h4> Parámetros por defecto para salidas de Órdenes de Trabajo  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$motivo_salida_id_ot = 5;
								if( isset($parametros['motivo_salida_id_ot'] ) )
								{
									$motivo_salida_id_ot = $parametros['motivo_salida_id_ot'];
								}
							?>
							{{ Form::bsSelect('motivo_salida_id_ot', $motivo_salida_id_ot, 'Motivo salida default en OT', $arr_motivos, ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							&nbsp;
						</div>
					</div>

				</div>

				<h4> Parámetros para Códigos de Barra  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$longitud_item = 5;
								if( isset($parametros['longitud_item'] ) )
								{
									$longitud_item = $parametros['longitud_item'];
								}
							?>
							{{ Form::bsText('longitud_item', $longitud_item, 'Longitud Item ID', ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$longitud_talla = 2;
								if( isset($parametros['longitud_talla'] ) )
								{
									$longitud_talla = $parametros['longitud_talla'];
								}
							?>
							{{ Form::bsText('longitud_talla', $longitud_talla, 'Longitud Talla', ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$longitud_color = 0;
								if( isset($parametros['longitud_color'] ) )
								{
									$longitud_color = $parametros['longitud_color'];
								}
							?>
							{{ Form::bsText('longitud_color', $longitud_color, 'Longitud Color', ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$caracter_relleno = 0;
								if( isset($parametros['caracter_relleno'] ) )
								{
									$caracter_relleno = $parametros['caracter_relleno'];
								}
							?>
							{{ Form::bsText('caracter_relleno', $caracter_relleno, 'Caracter de relleno', ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$ancho_hoja_impresion = 295;
								if( isset($parametros['ancho_hoja_impresion'] ) )
								{
									$ancho_hoja_impresion = $parametros['ancho_hoja_impresion'];
								}
							?>
							{{ Form::bsText('ancho_hoja_impresion', $ancho_hoja_impresion, 'Ancho hoja de impresión (px)', ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$alto_hoja_impresion = '';
								if( isset($parametros['alto_hoja_impresion'] ) )
								{
									$alto_hoja_impresion = $parametros['alto_hoja_impresion'];
								}
							?>
							{{ Form::bsText('alto_hoja_impresion', $alto_hoja_impresion, 'Alto hoja de impresión (px) (dejar vacío para cálculo automático)', ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$ip_printer = '192.168.20.100';
								if( isset($parametros['ip_printer'] ) )
								{
									$ip_printer = $parametros['ip_printer'];
								}
							?>
							{{ Form::bsText('ip_printer', $ip_printer, 'IP Impresora enviar Códigos de Barra', ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$connector_type = 'rawbt';
								if( isset($parametros['connector_type'] ) )
								{
									$connector_type = $parametros['connector_type'];
								}
							?>
							{{ Form::bsSelect('connector_type', $connector_type, 'Tipo de Conector para envío de impresión', ['rawbt' => 'WebSockect', 'network' => 'Impresora de Red'], ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$items_per_page = '25';
								if( isset($parametros['items_per_page'] ) )
								{
									$items_per_page = $parametros['items_per_page'];
								}
							?>
							{{ Form::bsText('items_per_page', $items_per_page, 'Cant. de ítems por página en impresión POS de Cód. de barras ', ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							&nbsp;
						</div>
					</div>

				</div>				

				<h4> Parámetros para manejo de ítems Mandatarios (Prendas)</h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$items_mandatarios_por_proveedor = '0';
								if( isset($parametros['items_mandatarios_por_proveedor'] ) )
								{
									$items_mandatarios_por_proveedor = $parametros['items_mandatarios_por_proveedor'];
								}
							?>
							{{ Form::bsSelect('items_mandatarios_por_proveedor', $items_mandatarios_por_proveedor, 'Manejo de Ítems mandatarios por Proveedor', ['No','Si'], ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$validar_prenda_con_caracteristicas_unicas = '1';
								if( isset($parametros['validar_prenda_con_caracteristicas_unicas'] ) )
								{
									$validar_prenda_con_caracteristicas_unicas = $parametros['validar_prenda_con_caracteristicas_unicas'];
								}
							?>
							{{ Form::bsSelect('validar_prenda_con_caracteristicas_unicas', $validar_prenda_con_caracteristicas_unicas, 'Validar creación de prendas con características únicas', ['No','Si'], ['class'=>'form-control']) }}
						</div>
					</div>

				</div>
				
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$agregar_ID_en_la_referencia = '0';
								if( isset($parametros['agregar_ID_en_la_referencia'] ) )
								{
									$agregar_ID_en_la_referencia = $parametros['agregar_ID_en_la_referencia'];
								}
							?>
							{{ Form::bsSelect('agregar_ID_en_la_referencia', $agregar_ID_en_la_referencia, 'Agregar ID de la prenda en la creación/edición', ['No','Si'], ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$etiqueta_prefijo_referencia = 'Unidad de negocio';
								if( isset($parametros['etiqueta_prefijo_referencia'] ) )
								{
									$etiqueta_prefijo_referencia = $parametros['etiqueta_prefijo_referencia'];
								}
							?>
							{{ Form::bsText('etiqueta_prefijo_referencia', $etiqueta_prefijo_referencia, 'Etiqueta a mostrar para el campo <Prefijo> de Prendas', ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<br><br>

				<div style="width: 100%; text-align: center;">
					<div class="row" style="margin: 5px;"> {{ Form::bsButtonsForm( url()->previous() ) }} </div>

					{{ Form::hidden('url_id',Input::get('id')) }}
					{{ Form::hidden('url_id_modelo',Input::get('id_modelo')) }}
				</div>

			{{ Form::close() }}
		</div>
	</div>
	<br/><br/>




	<div id="div_cargando">Cargando...</div>
@endsection

@section('scripts')

	<script type="text/javascript">
		$(document).ready(function(){

			$('#bs_boton_guardar').on('click',function(event){
				event.preventDefault();

				if ( !validar_requeridos() )
				{
					return false;
				}

				// Desactivar el click del botón
				$( this ).off( event );

				$('#form_create').submit();
			});

		});
	</script>
	
	@if( isset($archivo_js) )
		<script src="{{ asset( $archivo_js ) }}"></script>
	@endif
@endsection
