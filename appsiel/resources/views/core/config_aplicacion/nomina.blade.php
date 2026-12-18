@extends('layouts.principal')

@section('estilos_1')
	<style type="text/css">
		#div_cargando{
			display: none;/**/
			color: #FFFFFF;
			background: #3394FF;
			position: fixed; /*El div será ubicado con relación a la pantalla*/
			/*left:0px; A la derecha deje un espacio de 0px*/
			/*right:0px; A la izquierda deje un espacio de 0px*/
			bottom:0px; /*Abajo deje un espacio de 0px*/
			/*height:50px; alto del div*/
			z-index:999;
		}
	</style>
@endsection

@section('content')
	{{ Form::bsMigaPan($miga_pan) }}
	<hr>

	@include('layouts.mensajes')

	<div class="container-fluid">
		<div class="marco_formulario">
		    <h4>{!! $parametros['titulo'] !!}</h4>
		    <hr>

		    {{ Form::open(['url'=>'guardar_config','id'=>'form_create','files' => true]) }}

				{{ Form::hidden('titulo', $parametros['titulo']) }}

				<h4> Parámetros generales  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$calcular_valor_proyectado_fondo_solidaridad = 1; 
								if( isset($parametros['calcular_valor_proyectado_fondo_solidaridad'] ) )
								{
									$calcular_valor_proyectado_fondo_solidaridad = $parametros['calcular_valor_proyectado_fondo_solidaridad'];
								}
							?>
							{{ Form::bsSelect('calcular_valor_proyectado_fondo_solidaridad', $calcular_valor_proyectado_fondo_solidaridad, 'Calcula valor proyectado para fondo de solidaridad pensional', ['No','Si'], ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$entidad_excluyente_aportes_id = '';
								if ( isset($parametros['entidad_excluyente_aportes_id']) )
								{
									$entidad_excluyente_aportes_id = $parametros['entidad_excluyente_aportes_id'];
								}
							?>
							{{ Form::bsSelect('entidad_excluyente_aportes_id', $entidad_excluyente_aportes_id, 'Entidad excluyente de Salud y Pensión obligatoria', App\Nomina\NomEntidad::opciones_campo_select(), ['class'=>'combobox']) }}
							<small class="help-block">Si el contrato tiene esta entidad como Salud o Pensión, no se liquidará automáticamente el aporte obligatorio correspondiente.</small>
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
								$concepto_salario_integral = 2;
								if( isset($parametros['concepto_salario_integral'] ) )
								{
									$concepto_salario_integral = $parametros['concepto_salario_integral'];
								}
							?>
							{{ Form::bsSelect('concepto_salario_integral', $concepto_salario_integral, 'Concepto de salario integral', App\Nomina\NomConcepto::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$concepto_salud_obligatoria = 0;
								if( isset($parametros['concepto_salud_obligatoria'] ) )
								{
									$concepto_salud_obligatoria = $parametros['concepto_salud_obligatoria'];
								}
							?>
							{{ Form::bsSelect('concepto_salud_obligatoria', $concepto_salud_obligatoria, 'Concepto Salud Obligatoria', App\Nomina\NomConcepto::opciones_campo_select(), ['class'=>'form-control', 'required'=>'required']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$pago_salario_completo_en_incapacidades = 1; 
								if( isset($parametros['pago_salario_completo_en_incapacidades'] ) )
								{
									$pago_salario_completo_en_incapacidades = $parametros['pago_salario_completo_en_incapacidades'];
								}
							?>
							{{ Form::bsSelect('pago_salario_completo_en_incapacidades', $pago_salario_completo_en_incapacidades, 'Pago de salario completo en incapacidades', ['No','Si'], ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$id_concepto_pagar_empresa_en_incapacidades = 2;
								if( isset($parametros['id_concepto_pagar_empresa_en_incapacidades'] ) )
								{
									$id_concepto_pagar_empresa_en_incapacidades = $parametros['id_concepto_pagar_empresa_en_incapacidades'];
								}
							?>
							{{ Form::bsSelect('id_concepto_pagar_empresa_en_incapacidades', $id_concepto_pagar_empresa_en_incapacidades, 'Concepto incapacidad asumida por la empresa', App\Nomina\NomConcepto::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$formato_1_tamano_letra = 12; 
								if( isset($parametros['formato_1_tamano_letra'] ) )
								{
									$formato_1_tamano_letra = $parametros['formato_1_tamano_letra'];
								}
							?>
							{{ Form::bsText('formato_1_tamano_letra', $formato_1_tamano_letra, 'Tamaño de letra para formato de impresión estándar', ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							&nbsp;
						</div>
					</div>

				</div>

				

				<h4> Parámetros para liquidación de Turnos  </h4>
				<hr>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$turno_default_id = 1; 
								if( isset($parametros['turno_default_id'] ) )
								{
									$turno_default_id = $parametros['turno_default_id'];
								}
							?>
							{{ Form::bsSelect('turno_default_id', $turno_default_id, 'Turno por Defecto', App\Nomina\TipoTurno::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$concepto_pago_turnos = 1;
								if( isset($parametros['concepto_pago_turnos'] ) )
								{
									$concepto_pago_turnos = $parametros['concepto_pago_turnos'];
								}
							?>
							{{ Form::bsSelect('concepto_pago_turnos', $concepto_pago_turnos, 'Concepto para pago de turnos (Modo manual)', App\Nomina\ConceptoManual::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$tolerancia_minutos_turnos_importacion = 80; 
								if( isset($parametros['tolerancia_minutos_turnos_importacion'] ) )
								{
									$tolerancia_minutos_turnos_importacion = $parametros['tolerancia_minutos_turnos_importacion'];
								}
							?>
							{{ Form::bsText('tolerancia_minutos_turnos_importacion', $tolerancia_minutos_turnos_importacion, 'Tolerancia en minutos para asignar marcación de entrada/salida', ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							&nbsp;
						</div>
					</div>

				</div>

				<h4> Parámetros liquidación de prestaciones sociales  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$concepto_vacaciones_dias_no_habiles = 83;
								if( isset($parametros['concepto_vacaciones_dias_no_habiles'] ) )
								{
									$concepto_vacaciones_dias_no_habiles = $parametros['concepto_vacaciones_dias_no_habiles'];
								}
							?>
							{{ Form::bsSelect('concepto_vacaciones_dias_no_habiles', $concepto_vacaciones_dias_no_habiles, 'Concepto a pagar para días NO hábiles de vacaciones', App\Nomina\NomConcepto::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$dias_calendario_por_dia_vacacion_legal = 24.35; 
								if( isset($parametros['dias_calendario_por_dia_vacacion_legal'] ) )
								{
									$dias_calendario_por_dia_vacacion_legal = $parametros['dias_calendario_por_dia_vacacion_legal'];
								}
							?>
							{{ Form::bsText('dias_calendario_por_dia_vacacion_legal', $dias_calendario_por_dia_vacacion_legal, 'Días calendario por cada día de vacación legal', ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$docentes_prestaciones_contrato_parcial = 'tiempo_real';
								if ( isset($parametros['docentes_prestaciones_contrato_parcial']) )
								{
									$docentes_prestaciones_contrato_parcial = $parametros['docentes_prestaciones_contrato_parcial'];
								}
							?>
							{{ Form::bsSelect(
								'docentes_prestaciones_contrato_parcial',
								$docentes_prestaciones_contrato_parcial,
								'Prestaciones de docentes con contrato inferior al año escolar',
								[
									'tiempo_real' => 'Liquidar únicamente el tiempo realmente trabajado',
									'proporcional_anio_escolar' => 'Proyectar proporcionalmente: 12 meses por cada 10 trabajados'
								],
								['class'=>'form-control', 'required'=>'required']
							) }}
							<small class="help-block">
								Aplica a cesantías, intereses de cesantías y vacaciones de cotizantes tipo 22.
								La prima usa esta opción solamente cuando se activa el pago de prima completa.
							</small>
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$pagar_prima_completa_docentes = '0';
								if ( isset($parametros['pagar_prima_completa_docentes']) )
								{
									$pagar_prima_completa_docentes = $parametros['pagar_prima_completa_docentes'];
								}
							?>
							{{ Form::bsSelect(
								'pagar_prima_completa_docentes',
								$pagar_prima_completa_docentes,
								'Pagar prima completa en liquidación de docentes',
								['0' => 'No', '1' => 'Sí'],
								['class'=>'form-control', 'required'=>'required']
							) }}
							<small class="help-block">
								Sí: cada 10 meses de prima equivalen a 12 para cotizantes tipo 22.
								En contratos parciales respeta la opción configurada en el campo anterior.
							</small>
						</div>
					</div>

				</div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="row" style="padding:5px;">
                            {{ Form::bsSelect(
                                'validar_soportes_vacaciones',
                                isset($parametros['validar_soportes_vacaciones']) ? $parametros['validar_soportes_vacaciones'] : '1',
                                'Validar aviso y soportes de vacaciones',
                                ['1' => 'Sí', '0' => 'No'],
                                ['class'=>'form-control', 'required'=>'required']
                            ) }}
                            <small class="help-block">
                                Sí: exige aviso con 15 días de antelación y los soportes de compensación y vacaciones anticipadas cuando correspondan.
                                No: permite programar y liquidar sin exigir estos datos. Los soportes pueden registrarse de forma opcional.
                            </small>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="row" style="padding:5px;">
                            {{ Form::bsSelect(
                                'prima_vacaciones_por_disfrute',
                                isset($parametros['prima_vacaciones_por_disfrute']) ? $parametros['prima_vacaciones_por_disfrute'] : '1',
                                'Imputar vacaciones a la prima según su período de disfrute',
                                ['1' => 'Sí', '0' => 'No'],
                                ['class'=>'form-control', 'required'=>'required']
                            ) }}
                            <small class="help-block">
                                Sí: distribuye los pagos de vacaciones entre los períodos de disfrute, incluidos anticipos de meses anteriores,
                                y usa meses de 30 días para la base de la prima. Requiere el libro de vacaciones del pago.
                                No: conserva la acumulación por fecha del registro de nómina.
                            </small>
                        </div>
                    </div>
                </div>

				<h4> Parámetros generación Plaanilla integrada Autoliquidación de Aportes (PILA)  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$agrupacion_calculo_ibc_salud = 1;
								if( isset($parametros['agrupacion_calculo_ibc_salud'] ) )
								{
									$agrupacion_calculo_ibc_salud = $parametros['agrupacion_calculo_ibc_salud'];
								}
							?>
							{{ Form::bsSelect('agrupacion_calculo_ibc_salud', $agrupacion_calculo_ibc_salud, 'Agrupación para calcular IBC Salud, Pensión y Riesgos laborales', App\Nomina\AgrupacionConcepto::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$agrupacion_calculo_ibc_parafiscales = 7;
								if( isset($parametros['agrupacion_calculo_ibc_parafiscales'] ) )
								{
									$agrupacion_calculo_ibc_parafiscales = $parametros['agrupacion_calculo_ibc_parafiscales'];
								}
							?>
							{{ Form::bsSelect('agrupacion_calculo_ibc_parafiscales', $agrupacion_calculo_ibc_parafiscales, 'Agrupación para calcular IBC Parafiscales', App\Nomina\AgrupacionConcepto::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<h4> Parámetros liquidación de aprendices  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$concepto_a_pagar_pasante_sena = 75;
								if( isset($parametros['concepto_a_pagar_pasante_sena'] ) )
								{
									$concepto_a_pagar_pasante_sena = $parametros['concepto_a_pagar_pasante_sena'];
								}
							?>
							{{ Form::bsSelect('concepto_a_pagar_pasante_sena', $concepto_a_pagar_pasante_sena, 'Concepto a pagar', App\Nomina\NomConcepto::opciones_campo_select(), ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$porcentaje_liquidacon_pasante_sena = 75; 
								if( isset($parametros['porcentaje_liquidacon_pasante_sena'] ) )
								{
									$porcentaje_liquidacon_pasante_sena = $parametros['porcentaje_liquidacon_pasante_sena'];
								}
							?>
							{{ Form::bsText('porcentaje_liquidacon_pasante_sena', $porcentaje_liquidacon_pasante_sena, 'Porcentaje del sueldo básico a pagar', ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<h4> Parámetros de contabilización  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$cuenta_id_salarios_por_pagar = '';
								if( isset($parametros['cuenta_id_salarios_por_pagar'] ) )
								{
									$cuenta_id_salarios_por_pagar = $parametros['cuenta_id_salarios_por_pagar'];
								}
							?>
							{{ Form::bsSelect('cuenta_id_salarios_por_pagar', $cuenta_id_salarios_por_pagar, 'Cuenta por defecto de salarios por pagar', App\Contabilidad\ContabCuenta::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$tercero_id_salarios_por_pagar = '';
								if( isset($parametros['tercero_id_salarios_por_pagar'] ) )
								{
									$tercero_id_salarios_por_pagar = $parametros['tercero_id_salarios_por_pagar'];
								}
							?>
							{{ Form::bsSelect('tercero_id_salarios_por_pagar', $tercero_id_salarios_por_pagar, 'Tercero por defecto de salarios por pagar', App\Core\Tercero::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

				</div>

				<h4> Parámetros de Nómina Electrónica  </h4>
				<hr>
				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$proveedor_tecnologico_default = 'DATAICO';
								if( isset($parametros['proveedor_tecnologico_default'] ) )
								{
									$proveedor_tecnologico_default = $parametros['proveedor_tecnologico_default'];
								}
							?>
							{{ Form::bsSelect('proveedor_tecnologico_default', $proveedor_tecnologico_default, 'Proveedor tecnológico', ['DATAICO' => 'DATAICO', 'TFHKA' => 'The Fatory HKA', 'OSEI' => 'OSEI'], ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$nom_elec_ambiente = '';
								if( isset($parametros['nom_elec_ambiente'] ) )
								{
									$nom_elec_ambiente = $parametros['nom_elec_ambiente'];
								}
							?>
							{{ Form::bsSelect('nom_elec_ambiente', $nom_elec_ambiente, 'Ambiente', [ ''=>'', 'TESTING' => 'TESTING (solo OSEI, sin DIAN)', 'PRUEBAS' => 'PRUEBAS (DIAN_TEST)', 'PRODUCCION' => 'PRODUCCION (DIAN_PRODUCTION)'], ['class'=>'form-control', 'required'=>'required']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$pin_software = '';
								if( isset($parametros['pin_software'] ) )
								{
									$pin_software = $parametros['pin_software'];
								}
							?>
							{{ Form::bsText('pin_software', $pin_software, 'PIN del software del prov. tec.', ['class'=>'form-control', 'required'=>'required']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php 
								$nom_elect_tipo_doc_app_id = '';
								if( isset($parametros['nom_elect_tipo_doc_app_id'] ) )
								{
									$nom_elect_tipo_doc_app_id = $parametros['nom_elect_tipo_doc_app_id'];
								}
							?>
							{{ Form::bsSelect('nom_elect_tipo_doc_app_id', $nom_elect_tipo_doc_app_id, 'Tipo Doc. Default', App\Core\TipoDocApp::opciones_campo_select(), ['class'=>'combobox']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$enviar_email_empleados = 'true';
								if( isset($parametros['enviar_email_empleados'] ) )
								{
									$enviar_email_empleados = $parametros['enviar_email_empleados'];
								}
							?>
							{{ Form::bsSelect('enviar_email_empleados', $enviar_email_empleados, 'Enviar facturas por email al empleado', ['false' => 'No', 'true' => 'Si'], ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$email_copia_documento_soporte = '';
								if( isset($parametros['email_copia_documento_soporte'] ) )
								{
									$email_copia_documento_soporte = $parametros['email_copia_documento_soporte'];
								}
							?>
							{{ Form::bsText('email_copia_documento_soporte', $email_copia_documento_soporte, 'Enviar copia del doc. soporte nómina del empleado a este E-mail', ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$url_servicio_emision = '';
								if( isset($parametros['url_servicio_emision'] ) )
								{
									$url_servicio_emision = $parametros['url_servicio_emision'];
								}
							?>
							{{ Form::bsText('url_servicio_emision', $url_servicio_emision, 'URL Servicio Emisión documento nómina', ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$url_nota_ajuste_reemplazo = '';
								if( isset($parametros['url_nota_ajuste_reemplazo'] ) )
								{
									$url_nota_ajuste_reemplazo = $parametros['url_nota_ajuste_reemplazo'];
								}
							?>
							{{ Form::bsText('url_nota_ajuste_reemplazo', $url_nota_ajuste_reemplazo, 'URL Servicio Emisión Nota de Ajuste (Reemplazo) Nómina Electrónica', ['class'=>'form-control']) }}
						</div>
					</div>

				</div>


				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$url_nota_ajuste_eliminacion = '';
								if( isset($parametros['url_nota_ajuste_eliminacion'] ) )
								{
									$url_nota_ajuste_eliminacion = $parametros['url_nota_ajuste_eliminacion'];
								}
							?>
							{{ Form::bsText('url_nota_ajuste_eliminacion', $url_nota_ajuste_eliminacion, 'URL Servicio Emisión Nota de Ajuste (Eliminación) Nómina Electrónica', ['class'=>'form-control']) }}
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
								$tokenPassword = '';
								if( isset($parametros['tokenPassword'] ) )
								{
									$tokenPassword = $parametros['tokenPassword'];
								}
							?>
							{{ Form::bsText('tokenPassword', $tokenPassword, 'Token Password (Auth Token)', ['class'=>'form-control']) }}
						</div>
					</div>

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$tokenEmpresa = 'test-set-id';
								if( isset($parametros['tokenEmpresa'] ) )
								{
									$tokenEmpresa = $parametros['tokenEmpresa'];
								}
							?>
							{{ Form::bsText('tokenEmpresa', $tokenEmpresa, 'Token Empresa (test-set-id)', ['class'=>'form-control']) }}
						</div>
					</div>

				</div>

				<div class="row">

					<div class="col-md-6">
						<div class="row" style="padding:5px;">
							<?php
								$tokenDian = 'd0e88268-a4ab-447d-918c-19c1c248b5c3';
								if( isset($parametros['tokenDian'] ) )
								{
									$tokenDian = $parametros['tokenDian'];
								}
							?>
							{{ Form::bsText('tokenDian', $tokenDian, 'Token DIAN (dian-id)', ['class'=>'form-control']) }}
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
 								$modalidad_asignada = '2';
 								if( isset($parametros['modalidad_asignada'] ) )
 								{
 									$modalidad_asignada = $parametros['modalidad_asignada'];
 								}
 							?>
 							{{ Form::bsSelect('modalidad_asignada', $modalidad_asignada, 'Modalidad asignada', ['1' => 'Automática', '2' => 'Manual Con Prefijo', '3' => 'Manual Sin Prefijo', '4' => 'Manual Contingencia'], ['class'=>'form-control']) }}
 						</div>
 					</div>

 					<div class="col-md-6">
 						<div class="row" style="padding:5px;">
 							&nbsp;
 						</div>
 					</div>

 				</div>

 				<h4> Parámetros de Proxy (si aplica)  </h4>
 				<hr>
 				<div class="row">

 					<div class="col-md-6">
 						<div class="row" style="padding:5px;">
 							<?php
 								$proxy_url = '';
 								if( isset($parametros['proxy_url'] ) )
 								{
 									$proxy_url = $parametros['proxy_url'];
 								}
 							?>
 							{{ Form::bsText('proxy_url', $proxy_url, 'URL Proxy (ej: http://proxy.ejemplo.com:8080) - Solo si hay bloqueo de red', ['class'=>'form-control']) }}
 						</div>
 					</div>

 					<div class="col-md-6">
 						<div class="row" style="padding:5px;">
 							<span class="help-block" style="color: #856404; font-size: 12px;">
 								<strong>Nota:</strong> Si el servidor OSEI no responde por bloqueo de firewall, configure aquí la URL del proxy corporativo.
 							</span>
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
@endsection
