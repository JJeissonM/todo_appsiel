<?php 

namespace App\Nomina\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Core\TipoDocApp;
use App\Contabilidad\ContabDocRegistro;

use App\Contabilidad\ContabMovimiento;
use App\Contabilidad\ContabDocEncabezado;

use App\CxP\CxpMovimiento;
use App\CxP\CxpAbono;

use App\Nomina\ContabilizacionProceso;
use App\Nomina\ConsolidadoPrestacionesSociales;
use App\Nomina\ParametroLiquidacionPrestacionesSociales;

class ContabilizacionProvisionNomina
{
	public $fecha_final_promedios;
	public $encabezado_doc;
	public $valor_debito_total;
	public $valor_credito_total;
	public $movimiento_contabilizar;
	public $core_tipo_doc_app_id;

	public $core_tipo_transaccion_id;
	public $consecutivo;

	public function __construct( $fecha_final_promedios, $core_tipo_doc_app_id )
	{
		$this->fecha_final_promedios = $fecha_final_promedios ? PeriodoPrestaciones::cierre($fecha_final_promedios) : null;
		$this->core_tipo_transaccion_id = 9;
		$this->core_tipo_doc_app_id = $core_tipo_doc_app_id;
	}

	// La contabilización se hará con base en los Consolidados de prestaciones Sociales del mes a contabilizar
	public function set_movimiento_contabilizar()
	{

		$registros_consolidados = $this->registros_para_contabilizar();

		$this->valor_debito_total = 0;
		$this->valor_credito_total = 0;
		$this->movimiento_contabilizar = collect([]);

		// Por cada registro se generan dos movimientos contables
		foreach ( $registros_consolidados as $linea_registro )
		{
            if ($linea_registro->contrato->clase_contrato === 'labor_contratada') {
                throw new \RuntimeException('Contrato #' . $linea_registro->nom_contrato_id . ': Labor contratada no causa prestaciones sociales. Revise los consolidados existentes antes de contabilizar.');
            }
			$parametros_prestacion = ParametroLiquidacionPrestacionesSociales::where( [
					[ 'concepto_prestacion', '=', $linea_registro->tipo_prestacion ],
					[ 'grupo_empleado_id', '=', $linea_registro->contrato->grupo_empleado_id]
				] )->get()->first();
			
			if ( is_null( $parametros_prestacion) )
			{
				$parametros_prestacion = (object)[ 'id' => 0, 'cuenta_debito' => null, 'cuenta_credito' => null, 'cuenta_contable' => null, 'tipo_causacion' => null, 'tercero_movimiento' => null, 'tercero' => null, 'tipo_movimiento' => null, 'concepto' => null ];
			}

			$cuenta_contable_db = null;
			$cuenta_contable_cr = null;
			if ( !is_null( $parametros_prestacion->cuenta_debito ) )
			{
				$cuenta_contable_db = $parametros_prestacion->cuenta_debito;
			}

			if ( !is_null( $parametros_prestacion->cuenta_credito ) )
			{
				$cuenta_contable_cr = $parametros_prestacion->cuenta_credito;
			}

			// REG. DEBITO
			$valor_debito = abs(round($linea_registro->valor_consolidado_mes, 0));
            $reversion = (float)$linea_registro->valor_consolidado_mes < 0;
            if ($reversion && !$this->permite_reversion($linea_registro)) {
                throw new \RuntimeException('La provisión mensual del consolidado #' . $linea_registro->id . ' es negativa.');
            }
            if ($valor_debito == 0) { continue; }
			$registro_equivalencia_contable = (object)[
									'es_contrapartida' => 0,
									'error' => 0,
									'equivalencia_contable' => $parametros_prestacion,
									'concepto' => $linea_registro->get_descripcion_prestacion(),
									'core_tipo_transaccion_id' => $this->core_tipo_transaccion_id,
									'core_tipo_doc_app_id' => $this->core_tipo_doc_app_id,
									'consecutivo' => 0,
									'fecha' => $this->fecha_final_promedios,
									'core_empresa_id' =>  Auth::user()->empresa_id,
									'tercero' => $linea_registro->contrato->tercero,
									'cuenta_contable' => $cuenta_contable_db,
									'valor_debito' => $reversion ? 0 : $valor_debito,
									'valor_credito' => $reversion ? $valor_debito : 0,
									'tipo_transaccion' => 'causacion',
									'estado' => 'Activo',
									'detalle' => $linea_registro->tipo_prestacion,
									'creado_por' => Auth::user()->email,
									'fecha_vencimiento' => $this->fecha_final_promedios,
									'registro_consolidado_prestacion' => $linea_registro
								];

			$this->valor_debito_total += $valor_debito;
			$this->movimiento_contabilizar->push( $registro_equivalencia_contable );

			// REG. CREDITO
			$valor_credito = $valor_debito;
			$registro_equivalencia_contable = (object)[
									'es_contrapartida' => 0,
									'error' => 0,
									'equivalencia_contable' => $parametros_prestacion,
									'concepto' => $linea_registro->get_descripcion_prestacion(),
									'core_tipo_transaccion_id' => $this->core_tipo_transaccion_id,
									'core_tipo_doc_app_id' => $this->core_tipo_doc_app_id,
									'consecutivo' => 0,
									'fecha' => $this->fecha_final_promedios,
									'core_empresa_id' =>  Auth::user()->empresa_id,
									'tercero' => $linea_registro->contrato->tercero,
									'cuenta_contable' => $cuenta_contable_cr,
									'valor_debito' => $reversion ? $valor_credito : 0,
									'valor_credito' => $reversion ? 0 : $valor_credito,
									'tipo_transaccion' => $reversion ? 'causacion' : 'crear_cxp',
									'estado' => 'Activo',
									'detalle' => $linea_registro->tipo_prestacion,
									'creado_por' => Auth::user()->email,
									'fecha_vencimiento' => $this->fecha_final_promedios,
									'registro_consolidado_prestacion' => $linea_registro
								];

			$this->movimiento_contabilizar->push( $registro_equivalencia_contable );
			$this->valor_credito_total += $valor_credito;
		}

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

			$lineas_tabla[] = (object)[
										'error' => $observacion->error,
										'tipo_causacion' => $movimiento->tipo_transaccion,
										'cuenta_contable' => $cuenta_contable,
										'tercero_movimiento' => is_null($movimiento->tercero) ? 'Tercero inexistente' : $movimiento->tercero->numero_identificacion . ' ' . $movimiento->tercero->descripcion,
										'concepto' => $concepto,
										'valor_debito' => $movimiento->valor_debito,
										'valor_credito' => $movimiento->valor_credito,
										'observacion' => $observacion->descripcion,
									];
		}

		return $lineas_tabla;
	}


	public function get_observacion( $linea_movimiento_contab )
	{
		$error = 0;
		$descripcion = '';

		if ( !$linea_movimiento_contab->es_contrapartida )
		{
			if( $linea_movimiento_contab->equivalencia_contable->id== 0 )
			{
				$error = 1;
				$descripcion .= 'Concepto no tiene equivalencia contable asignada.'; 
			}
		}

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

        if ($linea_movimiento_contab->valor_debito < 0 || $linea_movimiento_contab->valor_credito < 0) {
            $error = 1;
            $descripcion .= '<br>La provisión mensual no puede ser negativa.';
        }
        if ($linea_movimiento_contab->cuenta_contable &&
            ((int)$linea_movimiento_contab->cuenta_contable->core_empresa_id !== PeriodoPrestaciones::empresa()
             || $linea_movimiento_contab->cuenta_contable->estado !== 'Activo')) {
            $error = 1;
            $descripcion .= '<br>La cuenta debe estar activa y pertenecer a la empresa.';
        }

		return (object)[ 'error' => $error, 'descripcion' => $descripcion ];
	}


    protected function registros_para_contabilizar()
    {
        return $this->consolidados_del_mes($this->fecha_final_promedios)->where('estado', 'Activo')->with('contrato.tercero')->get();
    }

    protected function permite_reversion($fila)
    {
        return CierreSemestralPrima::es_reversion_valida($fila);
    }

    protected function filas_originales($fecha)
    {
        $filas = $this->consolidados_del_mes($fecha)->get();
        if (!\Illuminate\Support\Facades\Schema::hasTable('nom_provisiones_complementos')) { return $filas; }
        $ajustes = \App\Nomina\ComplementoProvision::where('core_empresa_id', PeriodoPrestaciones::empresa())
            ->whereBetween('fecha_fin_mes', PeriodoPrestaciones::limites($fecha))->where('estado', 'Contabilizado')->orderBy('id')->get();
        $vistos = [];
        foreach ($ajustes as $ajuste) {
            if (isset($vistos[$ajuste->nom_contrato_id])) { continue; }
            $vistos[$ajuste->nom_contrato_id] = true;
            $filas = $filas->filter(function ($fila) use ($ajuste) { return (int)$fila->nom_contrato_id !== (int)$ajuste->nom_contrato_id; });
            foreach (json_decode($ajuste->datos_anteriores, true) as $anterior) {
                // Una fila Activa aún no formaba parte del comprobante original.
                if ($anterior['estado'] === 'Contabilizado') { $filas->push(new ConsolidadoPrestacionesSociales($anterior)); }
            }
        }
        return $filas;
    }

    protected function consolidados_del_mes($fecha)
    {
        return ConsolidadoPrestacionesSociales::whereBetween('fecha_fin_mes', PeriodoPrestaciones::limites($fecha))
            ->deEmpresa(PeriodoPrestaciones::empresa());
    }

    protected function validar_movimiento()
    {
        if (!$this->movimiento_contabilizar || !$this->movimiento_contabilizar->count()) {
            $filas = $this->consolidados_del_mes($this->fecha_final_promedios)->where('estado', 'Activo')->get();
            if (!$filas->count()) {
                throw new \RuntimeException('No existen provisiones activas para contabilizar.');
            }
            foreach ($filas as $fila) {
                if ((float)$fila->valor_consolidado_mes !== 0.0) {
                    throw new \RuntimeException('Faltan las partidas de una provisión con valor.');
                }
            }
            $this->valor_debito_total = 0;
            $this->valor_credito_total = 0;
            return;
        }
        $debito = 0; $credito = 0;
        foreach ($this->movimiento_contabilizar as $linea) {
            $observacion = $this->get_observacion($linea);
            if ($observacion->error || $linea->error) {
                throw new \RuntimeException('No se contabilizó: corrija todos los errores de la previsualización.');
            }
            $debito += $linea->valor_debito;
            $credito += $linea->valor_credito;
        }
        if ($debito <= 0 || abs($debito - $credito) > 0.001) {
            throw new \RuntimeException('El comprobante de provisiones no está balanceado.');
        }
        $this->valor_debito_total = $debito;
        $this->valor_credito_total = $credito;
    }

    protected function validar_periodo()
    {
        $filas = $this->consolidados_del_mes($this->fecha_final_promedios)->get();
        $contratos = [];
        foreach ($filas as $fila) {
            // Las vacaciones anticipadas pueden dejar acumulado negativo;
            // se contabiliza la causación del mes, no el acumulado.
            if ($fila->tipo_prestacion !== 'vacaciones' && round($fila->valor_acumulado, 0) < 0) {
                throw new \RuntimeException('Consolidado #' . $fila->id . ': el saldo acumulado es negativo. Recalcule o concilie antes de contabilizar.');
            }
            if ($fila->estado !== 'Activo') {
                throw new \RuntimeException('El mes contiene consolidados protegidos o parcialmente contabilizados.');
            }
            if ((float)$fila->valor_consolidado_mes < 0 && CierreSemestralPrima::es_reversion_valida($fila)) {
                $pendiente = CxpMovimiento::join('nom_contabilizaciones_procesos as origen', function ($join) {
                    $join->on('origen.core_empresa_id', '=', 'cxp_movimientos.core_empresa_id')
                        ->on('origen.core_tipo_transaccion_id', '=', 'cxp_movimientos.core_tipo_transaccion_id')
                        ->on('origen.core_tipo_doc_app_id', '=', 'cxp_movimientos.core_tipo_doc_app_id')
                        ->on('origen.consecutivo', '=', 'cxp_movimientos.consecutivo');
                })->where('origen.core_empresa_id', PeriodoPrestaciones::empresa())
                    ->where('origen.proceso_contabilizado', 'provision_prestaciones_sociales')
                    ->where('origen.fecha', '<', PeriodoPrestaciones::limites($this->fecha_final_promedios)[0])
                    ->where('cxp_movimientos.core_tercero_id', $fila->contrato->core_tercero_id)
                    ->where('cxp_movimientos.detalle', 'prima_legal')->where('cxp_movimientos.saldo_pendiente', '>', 0)->exists();
                if ($pendiente) {
                    throw new \RuntimeException('La reversión de prima tiene CxP de provisiones anteriores pendientes. Concilie ese auxiliar antes de contabilizar el cierre.');
                }
            }
            if (!isset($contratos[$fila->nom_contrato_id])) { $contratos[$fila->nom_contrato_id] = []; }
            $contratos[$fila->nom_contrato_id][] = $fila->tipo_prestacion;
        }
        $esperadas = ['cesantias', 'intereses_cesantias', 'prima_legal', 'vacaciones'];
        foreach ($contratos as $id => $prestaciones) {
            sort($prestaciones);
            if ($prestaciones !== $esperadas) {
                throw new \RuntimeException('Contrato #' . $id . ': el mes no tiene exactamente las cuatro prestaciones consolidadas.');
            }
        }
        $pendientes = ConsolidadoPrestacionesSociales::whereBetween('fecha_fin_mes', PeriodoPrestaciones::anterior($this->fecha_final_promedios))
            ->deEmpresa(PeriodoPrestaciones::empresa())
            ->where('estado', 'Activo')->exists();
        if ($pendientes) { throw new \RuntimeException('Contabilice primero las provisiones del mes anterior.'); }
    }

    public function validar_documento_existente($header)
    {
        $key = ['core_empresa_id' => PeriodoPrestaciones::empresa(),
            'core_tipo_transaccion_id' => $header->core_tipo_transaccion_id,
            'core_tipo_doc_app_id' => $header->core_tipo_doc_app_id, 'consecutivo' => $header->consecutivo];
        $movimientos = ContabMovimiento::where($key);
        $debito = (clone $movimientos)->sum('valor_debito');
        $credito = (clone $movimientos)->sum('valor_credito');
        $mes_sin_causacion = false;
        if ((float)$header->valor_total === 0.0 && !(clone $movimientos)->exists()
            && $header->documento_soporte === 'PROV-NOM-SISTEMA-' . substr($header->fecha, 0, 7)) {
            $filas = $this->filas_originales($header->fecha);
            $mes_sin_causacion = $filas->count() > 0;
            foreach ($filas as $fila) {
                if ((float)$fila->valor_consolidado_mes !== 0.0 || $fila->estado !== 'Contabilizado') {
                    $mes_sin_causacion = false;
                }
            }
        }
        if ($header->estado !== 'Activo' || ($debito <= 0 && !$mes_sin_causacion) || abs($debito + $credito) > 0.001
            || abs($debito - $header->valor_total) > 0.001) {
            throw new \RuntimeException('El comprobante existente está incompleto o descuadrado. Requiere revisión; no se duplicará.');
        }
        if ($header->documento_soporte === 'PROV-NOM-SISTEMA-' . substr($header->fecha, 0, 7)) {
            if (!$this->consolidados_del_mes($header->fecha)->exists()
                || $this->consolidados_del_mes($header->fecha)->where('estado', '<>', 'Contabilizado')->exists()) {
                throw new \RuntimeException('Los estados del consolidado y del comprobante no coinciden. Requiere revisión.');
            }
            $registros = ContabDocRegistro::where('contab_doc_encabezado_id', $header->id)->where('estado', 'Activo');
            $cxp = CxpMovimiento::where($key);
            $creditosCxp = (clone $movimientos)->where('tipo_transaccion', 'crear_cxp');
            if ((clone $registros)->count() !== (clone $movimientos)->count()
                || abs((clone $registros)->sum('valor_debito') - $debito) > 0.001
                || abs((clone $registros)->sum('valor_credito') + $credito) > 0.001
                || (clone $cxp)->count() !== (clone $creditosCxp)->count()
                || abs((clone $cxp)->sum('valor_documento') + (clone $creditosCxp)->sum('valor_credito')) > 0.001) {
                throw new \RuntimeException('El comprobante no coincide con sus líneas o CxP. Requiere revisión; no se duplicará.');
            }
        }
    }

    public function contabilizar()
    {
        return PeriodoPrestaciones::ejecutar(function () {
            if (\Illuminate\Support\Facades\Schema::hasTable('nom_provisiones_complementos')
                && \App\Nomina\ComplementoProvision::where('core_empresa_id', PeriodoPrestaciones::empresa())
                    ->where('estado', 'Pendiente')->where('fecha_fin_mes', '<=', $this->fecha_final_promedios)->exists()) {
                throw new \RuntimeException('Hay complementos pendientes. Use la contabilización por empleados para completarlos primero.');
            }
            $existente = $this->get_estado($this->fecha_final_promedios);
            if ($existente) {
                $header = $this->get_document_header($existente->core_tipo_transaccion_id,
                    $existente->core_tipo_doc_app_id, $existente->consecutivo);
                if (!$header || $header->estado !== 'Activo') {
                    throw new \RuntimeException('El período tiene una contabilización inconsistente. Requiere revisión.');
                }
                $this->validar_documento_existente($header);
                return $header;
            }
            $this->validar_periodo();
            $this->get_lineas_html_movimiento_contable();
            $this->validar_movimiento();
            $tipo = TipoDocApp::find($this->core_tipo_doc_app_id);
            if (!$tipo || $tipo->estado !== 'Activo') {
                throw new \RuntimeException('Tipo de documento inexistente o inactivo.');
            }
            $numero = TipoDocApp::reservar_consecutivo(PeriodoPrestaciones::empresa(), $this->core_tipo_doc_app_id);
            $header = $this->crear_encabezado_documento_contable($numero);
            $this->encabezado_doc = $header;
            $this->almacenar_movimiento_contable($numero);
            $this->validar_documento_existente($header);
            return $header;
        });
    }

    protected function exigir_transaccion()
    {
        if (DB::connection()->transactionLevel() < 1) {
            throw new \RuntimeException('Utilice contabilizar(): la provisión exige una transacción completa.');
        }
    }

    protected function nombre_proceso()
    {
        return 'provision_prestaciones_sociales';
    }

    protected function crear_encabezado_documento_contable($consecutivo)
    {
        $this->exigir_transaccion();
        $this->validar_movimiento();
        $tercero = (int)config('contabilidad.tercero_default_cierre_ejercicio');
        if (!DB::table('core_terceros')->where('id', $tercero)
            ->where('core_empresa_id', PeriodoPrestaciones::empresa())->exists()) {
            throw new \RuntimeException('Configure un tercero válido de la empresa para el encabezado.');
        }
        $datos = [
            'core_empresa_id' => PeriodoPrestaciones::empresa(),
            'core_tipo_transaccion_id' => $this->core_tipo_transaccion_id,
            'core_tipo_doc_app_id' => $this->core_tipo_doc_app_id,
            'consecutivo' => $consecutivo, 'fecha' => $this->fecha_final_promedios,
            'core_tercero_id' => $tercero,
            'descripcion' => 'Provisión de prestaciones sociales ' . substr($this->fecha_final_promedios, 0, 7),
            'documento_soporte' => 'PROV-NOM-SISTEMA-' . substr($this->fecha_final_promedios, 0, 7),
            'codigo_referencia_tercero' => '', 'valor_total' => $this->valor_debito_total,
            'estado' => 'Activo', 'creado_por' => Auth::user()->email, 'modificado_por' => ''
        ];
        ContabilizacionProceso::create($datos + ['proceso_contabilizado' => $this->nombre_proceso()]);
        return ContabDocEncabezado::create($datos);
    }

    protected function almacenar_movimiento_contable($consecutivo)
    {
        $this->exigir_transaccion();
        $this->validar_movimiento();
        $header = $this->get_document_header($this->core_tipo_transaccion_id, $this->core_tipo_doc_app_id, $consecutivo);
        if (!$header) { throw new \RuntimeException('Falta el encabezado de la provisión.'); }
        foreach ($this->movimiento_contabilizar as $linea) {
            $datos = [
                'core_tipo_transaccion_id' => $this->core_tipo_transaccion_id,
                'core_tipo_doc_app_id' => $this->core_tipo_doc_app_id, 'consecutivo' => $consecutivo,
                'core_empresa_id' => PeriodoPrestaciones::empresa(), 'core_tercero_id' => $linea->tercero->id,
                'fecha' => $this->fecha_final_promedios, 'fecha_vencimiento' => $this->fecha_final_promedios,
                'contab_cuenta_id' => $linea->cuenta_contable->id,
                'detalle_operacion' => 'Provisión ' . $linea->detalle . '; contrato ' . $linea->registro_consolidado_prestacion->nom_contrato_id,
                'tipo_transaccion' => $linea->tipo_transaccion,
                'valor_debito' => $linea->valor_debito, 'valor_credito' => -$linea->valor_credito,
                'valor_saldo' => $linea->valor_debito - $linea->valor_credito,
                'valor_operacion' => $linea->valor_debito + $linea->valor_credito,
                'codigo_referencia_tercero' => '',
                'documento_soporte' => $header->documento_soporte,
                'inv_producto_id' => 0, 'inv_bodega_id' => 0, 'impuesto_id' => null,
                'cantidad' => 0, 'tasa_impuesto' => 0, 'base_impuesto' => 0, 'valor_impuesto' => 0,
                'teso_caja_id' => null, 'teso_cuenta_bancaria_id' => null,
                'creado_por' => Auth::user()->email, 'modificado_por' => '', 'estado' => 'Activo'
            ];
            $registro = ContabDocRegistro::create([
                'contab_doc_encabezado_id' => $header->id,
                'contab_cuenta_id' => $datos['contab_cuenta_id'], 'core_tercero_id' => $datos['core_tercero_id'],
                'tipo_transaccion' => $datos['tipo_transaccion'], 'detalle_operacion' => $datos['detalle_operacion'],
                'valor_debito' => $linea->valor_debito, 'valor_credito' => $linea->valor_credito, 'estado' => 'Activo'
            ]);
            ContabMovimiento::create($datos + ['id_registro_doc_tipo_transaccion' => $registro->id]);
            if ($linea->tipo_transaccion === 'crear_cxp') {
                CxpMovimiento::create(array_merge($datos, [
                    'valor_documento' => $linea->valor_credito, 'valor_pagado' => 0,
                    'saldo_pendiente' => $linea->valor_credito, 'detalle' => $linea->detalle, 'estado' => 'Pendiente'
                ]));
            }
        }
        // Incluye las provisiones de valor cero: no requieren asientos, pero el
        // mes completo queda cerrado solamente cuando terminaron todas las partidas.
        $this->consolidados_del_mes($this->fecha_final_promedios)->where('estado', 'Activo')
            ->update(['estado' => 'Contabilizado']);
    }

    public function get_estado($fecha)
    {
        return ContabilizacionProceso::where('core_empresa_id', PeriodoPrestaciones::empresa())
            ->where('proceso_contabilizado', 'provision_prestaciones_sociales')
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
        PeriodoPrestaciones::cierre($fecha);
        return PeriodoPrestaciones::ejecutar(function () use ($fecha, $procesoId) {
            if (\Illuminate\Support\Facades\Schema::hasTable('nom_provisiones_complementos')
                && \App\Nomina\ComplementoProvision::where('core_empresa_id', PeriodoPrestaciones::empresa())
                    ->where('fecha_fin_mes', '>=', PeriodoPrestaciones::limites($fecha)[0])
                    ->whereIn('estado', ['Pendiente','Contabilizado'])->exists()) {
                return 'Resuelva o retire primero los complementos de este mes y de los posteriores.';
            }
            $proceso = $this->get_estado($fecha);
            if (!$proceso) { return 'NO hay registros de contabilización de provisiones.'; }
            if ($procesoId !== null && (int)$proceso->id !== (int)$procesoId) {
                throw new \RuntimeException('La contabilización seleccionada cambió. Actualice la página antes de retirar.');
            }
            $header = $this->get_document_header($proceso->core_tipo_transaccion_id,
                $proceso->core_tipo_doc_app_id, $proceso->consecutivo);
            if (!$header || $header->documento_soporte !== 'PROV-NOM-SISTEMA-' . substr($fecha, 0, 7)) {
                return 'El documento es migrado o de regularización. Su retiro requiere una revisión específica.';
            }
            $fin = PeriodoPrestaciones::limites($fecha)[1];
            if (ContabilizacionProceso::where('core_empresa_id', PeriodoPrestaciones::empresa())
                ->where('proceso_contabilizado', 'provision_prestaciones_sociales')->where('fecha', '>', $fin)->exists()) {
                return 'Retire primero la contabilización de los meses posteriores.';
            }
            $key = ['core_empresa_id' => PeriodoPrestaciones::empresa(),
                'core_tipo_transaccion_id' => $proceso->core_tipo_transaccion_id,
                'core_tipo_doc_app_id' => $proceso->core_tipo_doc_app_id, 'consecutivo' => $proceso->consecutivo];
            if (CxpAbono::where(['core_empresa_id' => PeriodoPrestaciones::empresa(),
                'doc_cxp_transacc_id' => $proceso->core_tipo_transaccion_id,
                'doc_cxp_tipo_doc_id' => $proceso->core_tipo_doc_app_id,
                'doc_cxp_consecutivo' => $proceso->consecutivo])->exists()
                || CxpMovimiento::where($key)->where('valor_pagado', '<>', 0)->exists()) {
                return 'Documento NO puede ser retirado. Algunos registros tienen abonos de CxP.';
            }
            CxpMovimiento::where($key)->delete();
            ContabMovimiento::where($key)->delete();
            ContabDocRegistro::where('contab_doc_encabezado_id', $header->id)->update(['estado' => 'Anulado']);
            $header->estado = 'Anulado';
            $header->modificado_por = Auth::user()->email;
            $header->save();
            $this->consolidados_del_mes($fecha)->where('estado', 'Contabilizado')->update(['estado' => 'Activo']);
            $proceso->delete();
            return 'ok';
        });
    }
}
