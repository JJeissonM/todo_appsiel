<?php 

namespace App\Nomina\Services;

use App\Contabilidad\ContabCuenta;
use App\Contabilidad\ContabMovimiento;
use App\Contabilidad\ContabDocEncabezado;
use App\Contabilidad\ContabDocRegistro;
use App\Core\Tercero;

use App\CxP\CxpMovimiento;
use App\CxP\CxpAbono;

use App\Nomina\ContabilizacionProceso;
use App\Nomina\PilaDatosEmpresa;
use App\Nomina\PlanillaGenerada;

use App\Nomina\ValueObjects\LapsoNomina;

use App\Nomina\Services\Pila\SaludService;
use App\Nomina\Services\Pila\PensionService;
use App\Nomina\Services\Pila\RiesgoLaboralService;
use App\Nomina\Services\Pila\ParafiscalService;

use App\Nomina\Services\LineaDocumentoService;
use Illuminate\Support\Facades\Auth;

class ContabilizacionPilaNomina
{
	public $fecha_final_promedios;
	public $encabezado_doc;
	public $valor_debito_total;
	public $valor_credito_total;
	public $movimiento_contabilizar;

	public $core_tipo_transaccion_id, $core_tipo_doc_app_id;
	public $consecutivo;

	public function __construct( $fecha_final_promedios, $core_tipo_doc_app_id )
	{
		$this->fecha_final_promedios = $fecha_final_promedios;
		$this->core_tipo_transaccion_id = 9;
		$this->core_tipo_doc_app_id = $core_tipo_doc_app_id;
	}

	// La contabilización se hará con base en la planilla generada en el mes a contabilizar
	public function set_movimiento_contabilizar()
	{
		$this->valor_debito_total = 0;
		$this->valor_credito_total = 0;
		$this->movimiento_contabilizar = collect([]);

		$planillas = PlanillaGenerada::where('fecha_final_mes', $this->fecha_final_promedios)->get();
		if ($planillas->isEmpty()) {
			$this->agregar_movimiento_grupo(PilaDatosEmpresa::find(1), []);
			return;
		}

		foreach ($planillas->groupBy('pila_datos_empresa_id') as $pila_datos_empresa_id => $grupo_planillas) {
			$this->agregar_movimiento_grupo(PilaDatosEmpresa::find($pila_datos_empresa_id), $grupo_planillas->pluck('id')->toArray());
		}
	}

	protected function agregar_movimiento_grupo($datos_empresa, array $planilla_ids)
	{
		if (is_null($datos_empresa)) {
			return;
		}

		$tercero_cxp_configurado = (int)$datos_empresa->operador_pila_core_tercero_id > 0;
		$tercero_cxp = $this->getTerceroCxpPila($datos_empresa);
		$registros_consolidados = [];
		$pila_service = new SaludService();
        $registros_consolidados = array_merge( $registros_consolidados, $pila_service->get_total_cotizacion_por_entidad( $this->fecha_final_promedios, $planilla_ids ) );

		$pila_service = new PensionService();
        $registros_consolidados = array_merge( $registros_consolidados, $pila_service->get_total_cotizacion_por_entidad( $this->fecha_final_promedios, $planilla_ids ) );

		$pila_service = new RiesgoLaboralService();
        $registros_consolidados = array_merge( $registros_consolidados, $pila_service->get_total_cotizacion_por_entidad( $this->fecha_final_promedios, $planilla_ids ) );

		$pila_service = new ParafiscalService();
        $registros_consolidados = array_merge( $registros_consolidados, $pila_service->get_total_cotizacion_por_entidad( $this->fecha_final_promedios, $planilla_ids ) );

		foreach ( $registros_consolidados as $linea_registro )
		{
			$valor_cotizacion = $linea_registro->total_cotizacion;
			$valor_pila = $linea_registro->total_cotizacion;
			$detalle_calculo_contable = '';

			if ($linea_registro->entidad == null) {
				continue;
			}

			switch ( $linea_registro->entidad->tipo_entidad )
			{
				case 'EPS':
					$cuenta_contable_db_id = $datos_empresa->contab_cuenta_db_eps_id;
					$cuenta_contable_cr_id = $datos_empresa->contab_cuenta_cr_eps_id;

					$linea_doc_service = new LineaDocumentoService();
					$modo_liquidacion_id = 12; // Salud obligatoria
					$valor_salud_nomina = $linea_doc_service->total_deducciones_modo_liquidacion_entidad_salud(
						new LapsoNomina($this->fecha_final_promedios),
						$modo_liquidacion_id,
						$linea_registro->entidad->id
					);

					// La PILA es la fuente final. Solo se descuenta lo que ya fue causado
					// como aporte del trabajador en los documentos de nomina del periodo.
					$valor_cotizacion = $this->calcularValorPilaPendiente(
						$linea_registro->total_cotizacion,
						$valor_salud_nomina
					);
					$detalle_calculo_contable = 'Total PILA de salud menos deducciones de nómina ya causadas: salud obligatoria $' . number_format($valor_salud_nomina, 0, ',', '.') . '.';
					break;
				
				case 'AFP':
					$cuenta_contable_db_id = $datos_empresa->contab_cuenta_db_afp_id;
					$cuenta_contable_cr_id = $datos_empresa->contab_cuenta_cr_afp_id;

					$linea_doc_service = new LineaDocumentoService();

					$modo_liquidacion_id = 13; // Pensión obligatoria
					$valor_pension_obligatoria = $linea_doc_service->total_deducciones_modo_liquidacion_entidad_pension( new LapsoNomina($this->fecha_final_promedios), $modo_liquidacion_id, $linea_registro->entidad->id );

					$modo_liquidacion_id = 10; // FondoSolidaridadPensional
					$valor_fondo_solidaridad = $linea_doc_service->total_deducciones_modo_liquidacion_entidad_pension( new LapsoNomina($this->fecha_final_promedios), $modo_liquidacion_id, $linea_registro->entidad->id );
					
					// A lo que ya está liquidado en la planilla se le resta lo que ya está descontado en los documentos de nómina; y que ya debería estar contabilizado.
					$valor_cotizacion = $this->calcularValorPilaPendiente(
						$linea_registro->total_cotizacion,
						$valor_pension_obligatoria + $valor_fondo_solidaridad
					);
					$detalle_calculo_contable = 'Total PILA menos deducciones de nómina ya causadas: pensión obligatoria $' . number_format($valor_pension_obligatoria, 0, ',', '.') . ' y FSP $' . number_format($valor_fondo_solidaridad, 0, ',', '.') . '.';

					if( $linea_registro->entidad->tercero->numero_identificacion == 900336004 )
					{
						//dd( $linea_registro, $valor_fondo_solidaridad, $valor_pension_obligatoria, $valor_cotizacion );
					}
					break;
				
				case 'ARL':
					$cuenta_contable_db_id = $datos_empresa->contab_cuenta_db_arl_id;
					$cuenta_contable_cr_id = $datos_empresa->contab_cuenta_cr_arl_id;
					break;
				
				case 'CCF':
					$cuenta_contable_db_id = $datos_empresa->contab_cuenta_db_caja_compensacion_id;
					$cuenta_contable_cr_id = $datos_empresa->contab_cuenta_cr_caja_compensacion_id;
					break;
				
				case 'PARAFISCALES':
					switch ( $linea_registro->entidad->codigo_nacional )
					{
						case 'PASENA':
							$cuenta_contable_db_id = $datos_empresa->contab_cuenta_db_sena_id;
							$cuenta_contable_cr_id = $datos_empresa->contab_cuenta_cr_sena_id;
							break;
						
						case 'PAICBF':
							$cuenta_contable_db_id = $datos_empresa->contab_cuenta_db_icbf_id;
							$cuenta_contable_cr_id = $datos_empresa->contab_cuenta_cr_icbf_id;
							break;
						
						default:
							// code...
							break;
					}
					break;
				
				default:
					// code...
					break;
			}

			// Algunas entidades no registran valor cotizado para contabilizar
			if ( $valor_cotizacion <= 0 )
			{
				continue;
			}

			$cuenta_contable_db = ContabCuenta::find( $cuenta_contable_db_id );
			$cuenta_contable_cr = ContabCuenta::find( $cuenta_contable_cr_id );
			$tercero_credito = $tercero_cxp_configurado ? $tercero_cxp : $linea_registro->entidad->tercero;
			$detalle_cxp_operador = $tercero_cxp_configurado ? ' La CxP se genera al operador PILA configurado.' : '';

			// REG. DEBITO
			$valor_debito = $valor_cotizacion;
			$registro_equivalencia_contable = (object)[
									'error' => 0,
									'concepto' => 'Aporte ' . $linea_registro->entidad->tipo_entidad,
									'core_tipo_transaccion_id' => $this->core_tipo_transaccion_id,
									'core_tipo_doc_app_id' => $this->core_tipo_doc_app_id,
									'consecutivo' => 0,
									'fecha' => $this->fecha_final_promedios,
									'core_empresa_id' =>  Auth::user()->empresa_id,
									'tercero' => $linea_registro->entidad->tercero,
									'cuenta_contable' => $cuenta_contable_db,
									'valor_pila' => $valor_pila,
									'valor_debito' => $valor_debito,
									'valor_credito' => 0,
									'detalle_calculo_contable' => $detalle_calculo_contable,
									'tipo_transaccion' => 'causacion',
									'estado' => 'Activo',
									'creado_por' => Auth::user()->email,
									'fecha_vencimiento' => $this->fecha_final_promedios,
									'registro_consolidado' => $linea_registro
								];

			$this->valor_debito_total += $valor_debito;
			$this->movimiento_contabilizar->push( $registro_equivalencia_contable );

			// REG. CREDITO
			$valor_credito = $valor_cotizacion;
			$registro_equivalencia_contable = (object)[
									'error' => 0,
									'concepto' => 'Aporte ' . $linea_registro->entidad->tipo_entidad,
									'core_tipo_transaccion_id' => $this->core_tipo_transaccion_id,
									'core_tipo_doc_app_id' => $this->core_tipo_doc_app_id,
									'consecutivo' => 0,
									'fecha' => $this->fecha_final_promedios,
									'core_empresa_id' =>  Auth::user()->empresa_id,
									'tercero' => $tercero_credito,
									'cuenta_contable' => $cuenta_contable_cr,
									'valor_pila' => $valor_pila,
									'valor_debito' => 0,
									'valor_credito' => $valor_credito,
									'detalle_calculo_contable' => $detalle_calculo_contable . $detalle_cxp_operador,
									'tipo_transaccion' => 'crear_cxp',
									'estado' => 'Activo',
									'creado_por' => Auth::user()->email,
									'fecha_vencimiento' => $this->fecha_final_promedios,
									'registro_consolidado' => $linea_registro
								];

			$this->movimiento_contabilizar->push( $registro_equivalencia_contable );
			$this->valor_credito_total += $valor_credito;
		}
	}

	/**
	 * Calcula el valor de PILA que aun no ha sido causado por nomina.
	 *
	 * Los valores vigentes de las tablas de liquidacion de PILA son la
	 * fuente final. Las deducciones de nomina se restan exclusivamente para
	 * evitar que el mismo aporte del trabajador se contabilice dos veces.
	 */
	protected function calcularValorPilaPendiente( $total_pila, $valor_causado_nomina )
	{
		return max(0, (float)$total_pila - (float)$valor_causado_nomina);
	}

	protected function getTerceroCxpPila($datos_empresa)
	{
		$tercero_id = (int)$datos_empresa->operador_pila_core_tercero_id;

		if ($tercero_id <= 0) {
			return null;
		}

		return Tercero::find($tercero_id);
	}


	public function get_lineas_html_movimiento_contable()
	{
		$this->set_movimiento_contabilizar();

		$lineas_tabla = [];
		foreach ( $this->movimiento_contabilizar as $movimiento )
		{
			$observacion = $this->get_observacion( $movimiento );

			$movimiento->error = $observacion->error;

			$concepto = $movimiento->concepto;

			$cuenta_contable = '';
			if ( !is_null( $movimiento->cuenta_contable ) )
			{
				$cuenta_contable = $movimiento->cuenta_contable->codigo . ' ' . $movimiento->cuenta_contable->descripcion;
			}

			$tercero_movimiento = '';
			if ( !is_null( $movimiento->tercero ) )
			{
				$tercero_movimiento = $movimiento->tercero->numero_identificacion . ' ' . $movimiento->tercero->descripcion;
			}

			$lineas_tabla[] = (object)[
										'error' => $observacion->error,
										'tipo_causacion' => $movimiento->tipo_transaccion,
										'cuenta_contable' => $cuenta_contable,
										'tercero_movimiento' => $tercero_movimiento,
										'concepto' => $concepto,
										'valor_pila' => $movimiento->valor_pila,
										'valor_debito' => $movimiento->valor_debito,
										'valor_credito' => $movimiento->valor_credito,
										'detalle_calculo_contable' => $movimiento->detalle_calculo_contable,
										'observacion' => $observacion->descripcion,
									];
		}

		return $lineas_tabla;
	}


	public function get_observacion( $linea_movimiento_contab )
	{
		$error = 0;
		$descripcion = '';

		if ( is_null( $linea_movimiento_contab->cuenta_contable ) )
		{
			$error = 1;
			$descripcion .= '<br>Concepto no registra una cuenta contable relacionada.'; 
		}

		if ( is_null($linea_movimiento_contab->tercero) )
		{
			$error = 1;
			$descripcion .= '<br>El registro no tiene un tercero relacionado.';
		}elseif ( $linea_movimiento_contab->tercero->id == 0 )
		{
			$error = 1;
			$descripcion .= '<br>El registro no tiene un tercero relacionado.'; 
		}

			

		if ( $linea_movimiento_contab->valor_debito + $linea_movimiento_contab->valor_credito == 0 )
		{
			$error = 1;
			$descripcion .= '<br>No hay registros de valores Débito o Crédito.'; 
		}

		return (object)[ 'error' => $error, 'descripcion' => $descripcion ];
	}

	public function crear_encabezado_documento_contable( $consecutivo )
	{
		$movimiento_contabilizar = $this->movimiento_contabilizar;

		$datos_encabezado_doc = clone $movimiento_contabilizar->first();
        $datos_encabezado_doc->valor_total = $this->valor_debito_total;
        $datos_encabezado_doc->codigo_referencia_tercero = '';
        $datos_encabezado_doc->documento_soporte = 'PILA-' . substr($this->fecha_final_promedios, 0, 7);
        $datos_encabezado_doc->modificado_por = '';

		$datos_encabezado_doc->core_tercero_id = (int)config('contabilidad.tercero_default_cierre_ejercicio');

		$datos_encabezado_doc->descripcion = 'Contabilización planilla integrada.';
		$datos_encabezado_doc->consecutivo = $consecutivo;

		$datos_encabezado_doc->proceso_contabilizado = 'planilla_integrada';

		$datos_encabezado_doc = json_decode( json_encode( $datos_encabezado_doc ) , true);

		// Se registra el proceso de contabilización
		ContabilizacionProceso::create( $datos_encabezado_doc );

		return ContabDocEncabezado::create( $datos_encabezado_doc );
	}

	public function almacenar_movimiento_contable( $consecutivo )
	{
		$movimiento_contabilizar = $this->movimiento_contabilizar;
		
		foreach ($movimiento_contabilizar as $movimiento )
		{
			if ( $movimiento->error )
			{
				continue;
			}

        	$datos['core_tipo_transaccion_id'] = $movimiento->core_tipo_transaccion_id;
        	$datos['core_tipo_doc_app_id'] = $movimiento->core_tipo_doc_app_id;
        	$datos['consecutivo'] = $consecutivo;
        	$datos['core_empresa_id'] = $movimiento->core_empresa_id;
        	$datos['core_tercero_id'] = $movimiento->tercero->id;
        	$datos['fecha'] = $movimiento->fecha;
        	$datos['fecha_vencimiento'] = $movimiento->fecha;

        	$datos['contab_cuenta_id'] = $movimiento->cuenta_contable->id;
        	$datos['detalle_operacion'] = 'Causación planilla integrada del mes.';
        	$datos['tipo_transaccion'] = $movimiento->tipo_transaccion;

        	$datos['valor_debito'] = $movimiento->valor_debito;
        	$datos['valor_credito'] = $movimiento->valor_credito * -1;
        	$datos['valor_saldo'] = $movimiento->valor_debito - $movimiento->valor_credito;

            $datos['creado_por'] = $movimiento->creado_por;
            $datos['estado'] = 'Activo';

			ContabMovimiento::create( $datos );

			// Generar CxP
            if ( $movimiento->tipo_transaccion == 'crear_cxp' )
            {
            	$datos['valor_documento'] = $movimiento->valor_credito;
                $datos['valor_pagado'] = 0;
                $datos['saldo_pendiente'] = $movimiento->valor_credito;
                $datos['estado'] = 'Pendiente';
                CxpMovimiento::create( $datos );
            }
		}
	}

	public function get_estado($fecha)
    {
        return ContabilizacionProceso::where('core_empresa_id', PeriodoPrestaciones::empresa())
            ->where('proceso_contabilizado', 'planilla_integrada')
            ->whereBetween('fecha', PeriodoPrestaciones::limites($fecha))->first();
    }

	public function get_document_header( $core_tipo_transaccion_id, $core_tipo_doc_app_id, $consecutivo  )
	{
		$array_wheres = [ 'core_empresa_id'=> Auth::user()->empresa_id, 
            'core_tipo_transaccion_id' => $core_tipo_transaccion_id,
            'core_tipo_doc_app_id' => $core_tipo_doc_app_id,
            'consecutivo' => $consecutivo];
		return ContabDocEncabezado::where( $array_wheres )
										->get()
										->first();
	}

	public function retirar_contabilizacion($fecha, $procesoId = null)
    {
        $query = ContabilizacionProceso::where('core_empresa_id', PeriodoPrestaciones::empresa())
            ->where('proceso_contabilizado', 'planilla_integrada')->where('fecha', $fecha);
        if ($procesoId !== null) { $query->where('id', $procesoId); }
        $encabezado_doc = $query->first();

		if( is_null( $encabezado_doc ) )
        {
            return 'NO hay registros de contabilización de la planilla en el mes seleccionado.';
        }
        
        $array_wheres2 = [ 'core_empresa_id'=> Auth::user()->empresa_id, 
            'core_tipo_transaccion_id' => $encabezado_doc->core_tipo_transaccion_id,
            'core_tipo_doc_app_id' => $encabezado_doc->core_tipo_doc_app_id,
            'consecutivo' => $encabezado_doc->consecutivo];

        // VALIDACION DE ABONOS DE CXP
        $array_where = ['core_empresa_id'=> Auth::user()->empresa_id, 
            'doc_cxp_transacc_id' => $encabezado_doc->core_tipo_transaccion_id,
            'doc_cxp_tipo_doc_id' => $encabezado_doc->core_tipo_doc_app_id,
            'doc_cxp_consecutivo' => $encabezado_doc->consecutivo];
        $cantidad = CxpAbono::where( $array_where )
                                ->count();

        if( $cantidad != 0 )
        {
            return 'Documento NO puede ser retirado. Algunos registros tienen abonos de CxP.';
        }

        if (CxpMovimiento::where($array_wheres2)->where('valor_pagado', '<>', 0)->exists()) {
            return 'Documento NO puede ser retirado. Algunos registros tienen abonos de CxP.';
        }
        $documentoContable = $this->get_document_header($encabezado_doc->core_tipo_transaccion_id,
            $encabezado_doc->core_tipo_doc_app_id, $encabezado_doc->consecutivo);
        if (!$documentoContable || $documentoContable->estado !== 'Activo') {
            throw new \RuntimeException('El comprobante contable seleccionado no está activo.');
        }
        CxpMovimiento::where( $array_wheres2 )->delete();
        ContabDocRegistro::where('contab_doc_encabezado_id', $documentoContable->id)->update(['estado' => 'Anulado']);
        $documentoContable->estado = 'Anulado';
        $documentoContable->modificado_por = Auth::user()->email;
        $documentoContable->save();

        // RETIRO DEL MOVIMIENTO CONTABLE

        $encabezado_doc->estado = 'Anulado';
        $encabezado_doc->save();
        
		ContabMovimiento::where( $array_wheres2 )->delete();

		$encabezado_doc->delete();

		return 'ok';
	}
}
