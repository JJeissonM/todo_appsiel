<?php

namespace App\Http\Controllers\Nomina;

use Illuminate\Http\Request;

use App\Http\Controllers\Core\TransaccionController;

// Modelos
use App\Sistema\Aplicacion;

use App\Nomina\NomConcepto;
use App\Nomina\NomDocRegistro;
use App\Nomina\NomContrato;

use App\Nomina\ParametroLiquidacionPrestacionesSociales;
use App\Nomina\ConsolidadoPrestacionesSociales;
use App\Nomina\PrestacionesLiquidadas;

use App\Nomina\ModosLiquidacion\Estrategias\PrestacionSocial;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Input;
use Illuminate\Support\Facades\View;
use App\Nomina\Services\PeriodoPrestaciones;
use App\Nomina\Services\CierreSemestralPrima;
use App\Nomina\Services\ContabilizacionProvisionNomina;

class ConsolidadoPrestacionesController extends TransaccionController
{
    const OBSERVACION_CIERRE_TERMINACION = 'CIERRE POR TERMINACION DE CONTRATO.';

    protected $valor_consolidado_mes_cesantias = 0;
    protected $contrato_complemento;
    protected $saldos_complemento;

    /*
        Por cada empleado con movimiento liquida los conceptos automáticos, las cuotas y préstamos
        Además actualiza el total de devengos y deducciones en el documento de nómina
    */
    public function consolidar_prestaciones(Request $request)
    {
        try {
            $lista_consolidados = $this->generar($request);
            return View::make('nomina.reportes.tabla_consolidados_prestaciones_sociales', compact('lista_consolidados'))->render();
        } catch (\RuntimeException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        } catch (\InvalidArgumentException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        }
    }

    public function generar(Request $request)
    {
        if ((string)$request->complemento === '1') {
            return \App\Nomina\Services\ComplementosProvision::generar($request->fecha_final_promedios,
                \App\Nomina\Services\ComplementosProvision::contratos($request->nom_contrato_ids),
                (int)$request->almacenar_registros === 1, $request->motivo_complemento);
        }
        if ($request->nom_contrato_ids) { throw new \InvalidArgumentException('Active el modo complemento para procesar contratos específicos.'); }
        $request = clone $request;
        $request->merge(['fecha_final_promedios' => PeriodoPrestaciones::cierre($request->fecha_final_promedios)]);
        $operation = function () use ($request) {
            if ($request->almacenar_registros &&
                (new ContabilizacionProvisionNomina($request->fecha_final_promedios, 0))->get_estado($request->fecha_final_promedios)) {
                throw new \RuntimeException('El mes ya está contabilizado. No se modificarán sus consolidados.');
            }
            if ($request->almacenar_registros && ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '>', PeriodoPrestaciones::limites($request->fecha_final_promedios)[1])->deEmpresa(PeriodoPrestaciones::empresa())->exists()) {
                throw new \RuntimeException('Existen consolidados posteriores; no se modificará la cadena histórica.');
            }
            if ($request->almacenar_registros && \Illuminate\Support\Facades\Schema::hasTable('nom_provisiones_complementos')
                && \App\Nomina\ComplementoProvision::where('core_empresa_id', PeriodoPrestaciones::empresa())
                    ->where('estado', 'Pendiente')->where('fecha_fin_mes', '<=', $request->fecha_final_promedios)->exists()) {
                throw new \RuntimeException('Hay complementos pendientes. Contabilícelos antes de regenerar el proceso general.');
            }
            $filas = $this->calcular_consolidados($request);
            foreach ($filas as $fila) {
                if (strpos($fila->estado, 'Error') === 0) {
                    throw new \RuntimeException($fila->estado);
                }
            }
            return $filas;
        };
        return $request->almacenar_registros ? PeriodoPrestaciones::ejecutar($operation) : $operation();
    }

    public function calcular_complemento($fecha, $contrato, $anteriores = null)
    {
        $this->contrato_complemento = (int)$contrato;
        $this->saldos_complemento = $anteriores;
        try {
            $filas = $this->calcular_consolidados(new Request(['fecha_final_promedios'=>$fecha, 'almacenar_registros'=>0]));
            foreach ($filas as $fila) { $fila->nom_contrato_id = $contrato; }
            return $filas;
        } finally {
            $this->contrato_complemento = null;
            $this->saldos_complemento = null;
        }
    }

    protected function calcular_consolidados(Request $request)
    {
        $vista = '';
        $usuario = Auth::user();
        $fecha_final_promedios = $request->fecha_final_promedios;
        $fecha_inicial_promedios = explode( '-', $fecha_final_promedios );

        $empleados_con_movimiento = NomDocRegistro::with(['contrato.tercero', 'tercero'])
            ->where('core_empresa_id', $usuario->empresa_id)
            ->whereBetween('fecha', [
                $fecha_inicial_promedios[0] . '-' . $fecha_inicial_promedios[1] . '-01',
                PeriodoPrestaciones::limites($fecha_final_promedios)[1]
            ])
            ->select('nom_contrato_id', 'core_tercero_id', 'core_empresa_id')
            ->distinct()
            ->get()
            ->unique('nom_contrato_id')
            ->values()
            ->all();

        $ids = array_map(function ($row) { return (int)$row->nom_contrato_id; }, $empleados_con_movimiento);
        $anteriores = ConsolidadoPrestacionesSociales::whereBetween('fecha_fin_mes', PeriodoPrestaciones::anterior($fecha_final_promedios))
            ->deEmpresa($usuario->empresa_id)->with('contrato.tercero')->get();
        foreach ($anteriores as $anterior) {
            if (in_array((int)$anterior->nom_contrato_id, $ids, true)) { continue; }
            $contrato = $anterior->contrato;
            $empleados_con_movimiento[] = (object)[
                'nom_contrato_id' => $contrato->id, 'core_tercero_id' => $contrato->core_tercero_id,
                'contrato' => $contrato, 'tercero' => $contrato->tercero, 'sin_movimiento' => true
            ];
            $ids[] = (int)$contrato->id;
        }

        if ($this->contrato_complemento) {
            $id = $this->contrato_complemento;
            $empleados_con_movimiento = array_values(array_filter($empleados_con_movimiento, function ($fila) use ($id) {
                return (int)$fila->nom_contrato_id === $id;
            }));
            if (!$empleados_con_movimiento) {
                $contrato = NomContrato::with('tercero')->findOrFail($id);
                $empleados_con_movimiento[] = (object)['nom_contrato_id'=>$id, 'core_tercero_id'=>$contrato->core_tercero_id,
                    'contrato'=>$contrato,'tercero'=>$contrato->tercero,'sin_movimiento'=>true];
            }
        }

        $array_prestaciones_liquidadas = (object)[];
        $lista_consolidados = [];

        foreach ($empleados_con_movimiento as $registro_empleado) {
            if (!is_null($registro_empleado->contrato)) {
                continue;
            }

            $tercero = $registro_empleado->tercero;
            $lista_consolidados[] = (object)[
                'tercero' => (object)[
                    'descripcion' => is_null($tercero)
                        ? 'Tercero #' . $registro_empleado->core_tercero_id
                        : $tercero->descripcion,
                    'numero_identificacion' => is_null($tercero)
                        ? $registro_empleado->core_tercero_id
                        : $tercero->numero_identificacion
                ],
                'tipo_prestacion' => 'contrato',
                'fecha_fin_mes' => $fecha_final_promedios,
                'valor_acumulado_mes_anterior' => 0,
                'valor_pagado_mes' => 0,
                'valor_consolidado_mes' => 0,
                'dias_consolidado_mes' => 0,
                'valor_acumulado' => 0,
                'dias_acumulados' => 0,
                'observacion' => 'Contrato #' . $registro_empleado->nom_contrato_id . ' inexistente.',
                'dias_totales_laborados' => 0,
                'estado' => 'Error. El contrato #' . $registro_empleado->nom_contrato_id . ' no existe. Corrija la integridad de los datos antes de consolidar.'
            ];
        }

        if (!empty($lista_consolidados)) {
            return $lista_consolidados;
        }

        foreach ($empleados_con_movimiento as $registro_empleado)
        {
            $fecha_final_promedios = $request->fecha_final_promedios;

            $empleado = $registro_empleado->contrato;
            // Esta clase de contrato no causa ninguna de las cuatro prestaciones.
            // Excluir antes de validar saldos, soportes y cierre semestral.
            if ($empleado->clase_contrato === 'labor_contratada') {
                continue;
            }
            $sin_movimiento = !empty($registro_empleado->sin_movimiento);
            $limites_mes = PeriodoPrestaciones::limites($fecha_final_promedios);
            if (!$empleado->tercero || (int)$empleado->tercero->core_empresa_id !== PeriodoPrestaciones::empresa()) {
                throw new \RuntimeException('Contrato con tercero inexistente o de otra empresa: ' . $empleado->id);
            }
            if (!$sin_movimiento && (empty($empleado->fecha_ingreso) || $empleado->fecha_ingreso > $limites_mes[1])) {
                throw new \RuntimeException($this->identificar_contrato($empleado) . ': la fecha de ingreso es posterior a la nómina del mes. Revise el soporte histórico.');
            }
            $soportes_migrados = $this->validar_soportes_terminacion_migrada($empleado, $limites_mes);
            $fecha_fin_trabajo = $fecha_final_promedios;
            if (!empty($empleado->contrato_hasta) && $empleado->contrato_hasta !== '0000-00-00') {
                $fecha_fin_trabajo = min($fecha_fin_trabajo, $empleado->contrato_hasta);
            }
            

            $prestaciones = [ 'vacaciones', 'prima_legal', 'cesantias', 'intereses_cesantias'];
            foreach( $prestaciones as $key => $prestacion )
            {
                $parametros_prestacion = ParametroLiquidacionPrestacionesSociales::where( 'concepto_prestacion', $prestacion )
                                                                        ->where( 'grupo_empleado_id', $empleado->grupo_empleado_id )
                                                                        ->get()->first();

                if( is_null( $parametros_prestacion ) )
                {
                    $lista_consolidados[] = (object)[
                                                        'tercero' => (object)[ 'descripcion' => $empleado->tercero->descripcion, 'numero_identificacion' => $empleado->tercero->numero_identificacion],
                                                        'tipo_prestacion'=> $prestacion,
                                                        'fecha_fin_mes' => $fecha_final_promedios,
                                                        'valor_acumulado_mes_anterior' => 0,
                                                        'valor_pagado_mes' => 0,
                                                        'valor_consolidado_mes' => 0,
                                                        'dias_consolidado_mes' => 0,
                                                        'valor_acumulado' => 0,
                                                        'dias_acumulados' => 0,
                                                        'observacion' => '',
                                                        'dias_totales_laborados' => 0,
                                                        'estado' => 'Error. No hay parametros de liquidación para el Grupo de empleados al que pertenece este empleado.'
                                                    ];
                    continue;
                }

                if( $parametros_prestacion->nom_concepto_id == 0 )
                {
                    $lista_consolidados[] = (object)[
                                                        'tercero' => (object)[ 'descripcion' => $empleado->tercero->descripcion, 'numero_identificacion' => $empleado->tercero->numero_identificacion],
                                                        'tipo_prestacion'=> $prestacion,
                                                        'fecha_fin_mes' => $fecha_final_promedios,
                                                        'valor_acumulado_mes_anterior' => 0,
                                                        'valor_pagado_mes' => 0,
                                                        'valor_consolidado_mes' => 0,
                                                        'dias_consolidado_mes' => 0,
                                                        'valor_acumulado' => 0,
                                                        'dias_acumulados' => 0,
                                                        'observacion' => '',
                                                        'dias_totales_laborados' => 0,
                                                        'estado' => 'Error. La prestación no tiene asociado un concepto para su liquidación.'
                                                    ];
                    continue;
                }

                if( $parametros_prestacion->nom_agrupacion_id == 0 )
                {
                    $lista_consolidados[] = (object)[
                                                        'tercero' => (object)[ 'descripcion' => $empleado->tercero->descripcion, 'numero_identificacion' => $empleado->tercero->numero_identificacion],
                                                        'tipo_prestacion'=> $prestacion,
                                                        'fecha_fin_mes' => $fecha_final_promedios,
                                                        'valor_acumulado_mes_anterior' => 0,
                                                        'valor_pagado_mes' => 0,
                                                        'valor_consolidado_mes' => 0,
                                                        'dias_consolidado_mes' => 0,
                                                        'valor_acumulado' => 0,
                                                        'dias_acumulados' => 0,
                                                        'observacion' => '',
                                                        'dias_totales_laborados' => 0,
                                                        'estado' => 'Error. La prestación no tiene asociada una agrupación de conceptos para su cálculo.'
                                                    ];
                    continue;
                }

                if( is_null( $parametros_prestacion->agrupacion_conceptos ) )
                {
                    $lista_consolidados[] = (object)[
                                                        'tercero' => (object)[ 'descripcion' => $empleado->tercero->descripcion, 'numero_identificacion' => $empleado->tercero->numero_identificacion],
                                                        'tipo_prestacion'=> $prestacion,
                                                        'fecha_fin_mes' => $fecha_final_promedios,
                                                        'valor_acumulado_mes_anterior' => 0,
                                                        'valor_pagado_mes' => 0,
                                                        'valor_consolidado_mes' => 0,
                                                        'dias_consolidado_mes' => 0,
                                                        'valor_acumulado' => 0,
                                                        'dias_acumulados' => 0,
                                                        'observacion' => '',
                                                        'dias_totales_laborados' => 0,
                                                        'estado' => 'Error. La prestación Tiene asociada una agrupación de conceptos ERRADA.'
                                                    ];
                    continue;
                }

                $fecha_inicial = PrestacionSocial::get_fecha_inicial_promedios_un_mes( $fecha_final_promedios, $empleado, 1 );

                $dias_totales_laborados = $sin_movimiento || $fecha_fin_trabajo < $fecha_inicial ? 0 :
                    PrestacionSocial::get_dias_reales_laborados($empleado, $fecha_inicial, $fecha_fin_trabajo);

                $dias_reales_del_mes = $dias_totales_laborados;
                if ( $prestacion == 'prima_legal' )
                {
                    $dias_totales_laborados += $empleado->dias_prima_adicionales_docentes(
                        $dias_totales_laborados
                    );
                }

                $dias_base_legales = 360;
                if ( $prestacion == 'prima_legal' )
                {
                    $dias_base_legales = 180;
                }

                $dias_totales_liquidacion = $dias_totales_laborados * $parametros_prestacion->dias_a_liquidar / $dias_base_legales;
                
                $valor_base_diaria = $dias_totales_laborados <= 0 ? 0 : $this->get_valor_base_diaria($empleado, $limites_mes[0], $limites_mes[1], $parametros_prestacion->nom_agrupacion_id, $parametros_prestacion->base_liquidacion, $dias_reales_del_mes, $fecha_fin_trabajo);

                $valor_consolidado_mes = $dias_totales_liquidacion * $valor_base_diaria;
                if ( $prestacion == 'cesantias' )
                {
                    $this->valor_consolidado_mes_cesantias = $valor_consolidado_mes;
                }

                if ( $prestacion == 'intereses_cesantias' )
                {
                    $valor_consolidado_mes = $this->valor_consolidado_mes_cesantias * 12 / 100;
                    if ( $fecha_fin_trabajo < $fecha_final_promedios )
                    {
                        $valor_consolidado_mes = $this->valor_consolidado_mes_cesantias * 12 / 100 * $dias_totales_laborados / $dias_base_legales;
                    }
                }

                $registro_consolidado_mes_anterior = $this->get_registro_consolidado_mes_anterior( $fecha_final_promedios, $prestacion, $empleado->id );
                $valor_acumulado_mes_anterior = 0;
                if ( !is_null( $registro_consolidado_mes_anterior ) )
                {
                    $valor_acumulado_mes_anterior = $registro_consolidado_mes_anterior->valor_acumulado;
                }

                if (is_null($registro_consolidado_mes_anterior) && substr($fecha_final_promedios, 5, 2) !== '01'
                    && $empleado->fecha_ingreso < $limites_mes[0]) {
                    throw new \RuntimeException($this->identificar_contrato($empleado) . ': falta el consolidado del mes anterior o un saldo inicial explícito para ' . $prestacion . '.');
                }

                $valor_pagado_mes = $this->get_valor_pagado_mes( $limites_mes[0], $limites_mes[1], $empleado->id, $parametros_prestacion->nom_concepto_id, $prestacion );
                $valor_pagado_real = $valor_pagado_mes;
                $cierre_semestral_prima = CierreSemestralPrima::corresponde($fecha_final_promedios, $prestacion);

                $valor_acumulado =  $valor_acumulado_mes_anterior - $valor_pagado_mes + $valor_consolidado_mes;
                $dias_acumulados = 0;
                $observacion = '';

                $prestacion_liquidada_por_terminacion = PrestacionesLiquidadas::existe_prestacion_terminacion_entre_fechas(
                    $empleado->id,
                    $prestacion,
                    $fecha_inicial_promedios[0] . '-' . $fecha_inicial_promedios[1] . '-01',
                    $limites_mes[1]
                );

                $prestacion_liquidada_por_terminacion = $prestacion_liquidada_por_terminacion || isset($soportes_migrados[$prestacion]);

                $valores_cierre = $this->aplicar_cierre_por_terminacion(
                    $valor_acumulado_mes_anterior,
                    $valor_pagado_mes,
                    $valor_consolidado_mes,
                    $prestacion_liquidada_por_terminacion
                );
                if ($cierre_semestral_prima) {
                    try {
                        $valores_cierre = CierreSemestralPrima::calcular($valor_acumulado_mes_anterior, $valor_pagado_real, $valor_consolidado_mes);
                    } catch (\RuntimeException $error) {
                        throw new \RuntimeException($this->identificar_contrato($empleado) . ': ' . $error->getMessage());
                    }
                    $valor_consolidado_mes = $valores_cierre['valor_consolidado_mes'];
                }
                $valor_pagado_mes = $valores_cierre['valor_pagado_mes'];
                $valor_acumulado = $valores_cierre['valor_acumulado'];
                $dias_acumulados = $valores_cierre['dias_acumulados'];
                $observacion = $valores_cierre['observacion'];
                if (isset($soportes_migrados[$prestacion])) {
                    $observacion .= ' Soporte: registros de nómina migrada; documentos #' . implode(', #', $soportes_migrados[$prestacion]) . '.';
                }

                if ($prestacion === 'vacaciones' && round($valor_acumulado, 0) < 0) {
                    $observacion .= ' Saldo negativo de vacaciones: revisar soporte de anticipos y compensación en meses posteriores.';
                }
                if ($request->almacenar_registros && $prestacion !== 'vacaciones' && round($valor_acumulado, 0) < 0) {
                    throw new \RuntimeException($this->identificar_contrato($empleado) . ', ' . $prestacion . ': el acumulado queda negativo (' . round($valor_acumulado, 0) . '). Revise pagos y saldo anterior antes de guardar.');
                }
                if ( $request->almacenar_registros )
                {
                    $consolidado_mes = ConsolidadoPrestacionesSociales::where([
                                                                        [ 'tipo_prestacion', '=', $prestacion ],
                                                                        [ 'nom_contrato_id', '=', $empleado->id ]
                                                                    ])->whereBetween('fecha_fin_mes', PeriodoPrestaciones::limites($fecha_final_promedios))->get()->first();

                    if ( !is_null( $consolidado_mes ) )
                    {
                        if ($consolidado_mes->estado !== 'Activo') {
                            throw new \RuntimeException('El consolidado #' . $consolidado_mes->id . ' está protegido (' . $consolidado_mes->estado . ').');
                        }
                        // Se permite actualizar el cierre por terminación o el cierre semestral de prima.
                        // Así una reliquidación es idempotente y, si se retira la
                        // prestación, el consolidado recupera el cálculo ordinario.
                        if ( $this->debe_actualizar_consolidado_existente(
                            $consolidado_mes,
                            $prestacion_liquidada_por_terminacion || $cierre_semestral_prima
                        ) )
                        {
                            $consolidado_mes->valor_acumulado_mes_anterior = round($valor_acumulado_mes_anterior, 0);
                            $consolidado_mes->valor_pagado_mes = round($valor_pagado_mes, 0);
                            $consolidado_mes->valor_consolidado_mes = round($valor_consolidado_mes, 0);
                            $consolidado_mes->dias_consolidado_mes = $dias_totales_liquidacion;
                            $consolidado_mes->valor_acumulado = round($valor_acumulado, 0);
                            $consolidado_mes->dias_acumulados = $dias_acumulados;
                            $consolidado_mes->observacion = $observacion;
                            $consolidado_mes->dias_totales_laborados = $dias_totales_laborados;
                            $consolidado_mes->estado = 'Activo';
                            $consolidado_mes->save();

                            $lista_consolidados[] = $consolidado_mes;
                            continue;
                        }

                        $lista_consolidados[] = $consolidado_mes;
                        continue;
                    }
                    
                    $lista_consolidados[] = ConsolidadoPrestacionesSociales::create(
                                                            [ 'nom_contrato_id' => $empleado->id ] + 
                                                            [ 'tipo_prestacion' => $prestacion ] + 
                                                            [ 'fecha_fin_mes' => $fecha_final_promedios ] + 
                                                            [ 'valor_acumulado_mes_anterior' => round( $valor_acumulado_mes_anterior, 0) ] + 
                                                            [ 'valor_pagado_mes' => round( $valor_pagado_mes, 0) ] + 
                                                            [ 'valor_consolidado_mes' => round( $valor_consolidado_mes, 0) ] + 
                                                            [ 'dias_consolidado_mes' => $dias_totales_liquidacion ] + 
                                                            [ 'valor_acumulado' => round( $valor_acumulado, 0) ] + 
                                                            [ 'dias_acumulados' => $dias_acumulados ] + 
                                                            [ 'observacion' => $observacion ] +
                                                            [ 'dias_totales_laborados' => $dias_totales_laborados ] + 
                                                            [ 'estado' => 'Activo' ]
                                                        );
                }else{
                    $lista_consolidados[] = (object)[
                                                        'tercero' => (object)[ 'descripcion' => $empleado->tercero->descripcion, 'numero_identificacion' => $empleado->tercero->numero_identificacion],
                                                        'tipo_prestacion'=> $prestacion,
                                                        'fecha_fin_mes' => $fecha_final_promedios,
                                                        'valor_acumulado_mes_anterior' => $valor_acumulado_mes_anterior,
                                                        'valor_pagado_mes' => $valor_pagado_mes,
                                                        'valor_consolidado_mes' => $valor_consolidado_mes,
                                                        'dias_consolidado_mes' => $dias_totales_liquidacion,
                                                        'valor_acumulado' => $valor_acumulado,
                                                        'dias_acumulados' => $dias_acumulados,
                                                        'observacion' => $observacion,
                                                        'dias_totales_laborados' => $dias_totales_laborados,
                                                        'estado' => 'Activo'
                                                    ];
                }
            }
        }

        return $lista_consolidados;
    }

    protected function identificar_contrato(NomContrato $empleado)
    {
        $nombre = $empleado->tercero ? trim((string)$empleado->tercero->descripcion) : '';
        return 'Contrato #' . $empleado->id . ($nombre !== '' ? ' (' . $nombre . ')' : '');
    }

    protected function validar_soportes_terminacion_migrada(NomContrato $empleado, array $limites)
    {
        $contratoId = $empleado->id;
        $cierres = [];
        $documentos = NomDocRegistro::join('nom_doc_encabezados', 'nom_doc_encabezados.id', '=', 'nom_doc_registros.nom_doc_encabezado_id')
            ->where('nom_doc_registros.core_empresa_id', PeriodoPrestaciones::empresa())
            ->where('nom_doc_registros.nom_contrato_id', $contratoId)
            ->whereBetween('nom_doc_registros.fecha', $limites)
            ->where('nom_doc_encabezados.tipo_liquidacion', 'liquidacion_contrato')
            ->where(function ($query) {
                $query->whereNull('nom_doc_encabezados.estado')
                    ->orWhereNotIn('nom_doc_encabezados.estado', ['Anulado', 'Anulada']);
            })
            ->select('nom_doc_registros.nom_doc_encabezado_id')->distinct()->get();
        foreach ($documentos as $documento) {
            $soportes = PrestacionesLiquidadas::where('nom_contrato_id', $contratoId)
                ->where('nom_doc_encabezado_id', $documento->nom_doc_encabezado_id)
                ->whereBetween('fecha_final_promedios', $limites)->get();
            $prestaciones = [];
            foreach ($soportes as $soporte) {
                foreach (PrestacionesLiquidadas::get_prestaciones_desde_json($soporte->prestaciones_liquidadas) as $prestacion) {
                    if (isset($prestacion->prestacion)) { $prestaciones[] = $prestacion->prestacion; }
                }
            }
            if (array_intersect($prestaciones, ['vacaciones', 'prima_legal', 'cesantias', 'intereses_cesantias'])) {
                continue; // El soporte estructurado es autoritativo; no inferir otras prestaciones.
            }
            $contexto = $this->identificar_contrato($empleado) . ', documento #' . $documento->nom_doc_encabezado_id;
            if ($soportes->count()) {
                throw new \RuntimeException($contexto . ': el soporte estructurado de prestaciones es inválido. Revíselo antes de consolidar.');
            }
            // biaBLE migró pagos a nom_doc_registros sin crear el JSON del
            // liquidador nativo. Identificar únicamente modos de prestaciones;
            // sueldo, transporte, deducciones y consignaciones anuales no prueban un cierre.
            $modos = [7 => 'vacaciones', 14 => 'prima_legal', 17 => 'cesantias', 16 => 'intereses_cesantias'];
            $pagos = NomDocRegistro::join('nom_conceptos', 'nom_conceptos.id', '=', 'nom_doc_registros.nom_concepto_id')
                ->where('nom_doc_registros.core_empresa_id', PeriodoPrestaciones::empresa())
                ->where('nom_doc_registros.nom_contrato_id', $contratoId)
                ->where('nom_doc_registros.nom_doc_encabezado_id', $documento->nom_doc_encabezado_id)
                ->whereBetween('nom_doc_registros.fecha', $limites)
                ->whereIn('nom_conceptos.modo_liquidacion_id', array_keys($modos))
                ->select('nom_conceptos.modo_liquidacion_id', 'nom_doc_registros.valor_devengo')->get();
            $totales = [];
            foreach ($pagos as $pago) {
                $tipo = $modos[(int)$pago->modo_liquidacion_id];
                $totales[$tipo] = (isset($totales[$tipo]) ? $totales[$tipo] : 0) + (float)$pago->valor_devengo;
            }
            $positivos = array_filter($totales, function ($valor) { return $valor > 0; });
            if (!$positivos) {
                throw new \RuntimeException($contexto . ': liquidación migrada sin soporte verificable de prestaciones. Revise los conceptos y sus pagos antes de consolidar.');
            }
            if (empty($empleado->contrato_hasta) || $empleado->contrato_hasta < $limites[0]
                || $empleado->contrato_hasta > $limites[1] || $empleado->fecha_ingreso > $empleado->contrato_hasta) {
                throw new \RuntimeException($contexto . ': hay pagos de prestaciones, pero la fecha de terminación del contrato no corresponde al mes. Revise el historial del contrato.');
            }
            PeriodoPrestaciones::limites($empleado->contrato_hasta);
            foreach ($positivos as $tipo => $valor) {
                $cierres[$tipo][] = $documento->nom_doc_encabezado_id;
            }
        }
        return $cierres;
    }

    protected function aplicar_cierre_por_terminacion(
        $valor_acumulado_mes_anterior,
        $valor_pagado_mes,
        $valor_consolidado_mes,
        $prestacion_liquidada_por_terminacion
    ) {
        $resultado = [
            'valor_pagado_mes' => $valor_pagado_mes,
            'valor_acumulado' => $valor_acumulado_mes_anterior - $valor_pagado_mes + $valor_consolidado_mes,
            'dias_acumulados' => 0,
            'observacion' => ''
        ];

        if ( !$prestacion_liquidada_por_terminacion )
        {
            return $resultado;
        }

        // El valor aplicado a la provisión debe cancelar exactamente el saldo
        // anterior más la provisión causada durante el último mes del contrato.
        $resultado['valor_pagado_mes'] = $valor_acumulado_mes_anterior + $valor_consolidado_mes;
        $resultado['valor_acumulado'] = 0;
        $resultado['dias_acumulados'] = 0;
        $resultado['observacion'] = self::OBSERVACION_CIERRE_TERMINACION
            . ' Valor liquidado en nomina: ' . round($valor_pagado_mes, 0)
            . '. Valor aplicado al consolidado: ' . round($resultado['valor_pagado_mes'], 0) . '.';

        return $resultado;
    }

    protected function debe_actualizar_consolidado_existente(
        ConsolidadoPrestacionesSociales $consolidado,
        $prestacion_liquidada_por_terminacion
    ) {
        if (in_array($consolidado->estado, ['Contabilizado', 'Saldo inicial'], true)) { return false; }
        if ( $prestacion_liquidada_por_terminacion )
        {
            return true;
        }

        return strpos(
            (string)$consolidado->observacion,
            self::OBSERVACION_CIERRE_TERMINACION
        ) === 0;
    }

    public function get_valor_pagado_mes($fecha_inicial, $fecha_final, $nom_contrato_id, $nom_concepto_id, $prestacion)
    {
        $modos = ['vacaciones' => [7], 'prima_legal' => [14], 'cesantias' => [15, 17], 'intereses_cesantias' => [16]];
        if (!isset($modos[$prestacion])) { throw new \InvalidArgumentException('Prestación desconocida.'); }
        $conceptos = NomConcepto::whereIn('modo_liquidacion_id', $modos[$prestacion])->get()->pluck('id')->all();
        $conceptos[] = (int)$nom_concepto_id;
        // Los conceptos manuales migrados no tienen un modo que identifique la
        // prestación. Solo se incluyen mediante una equivalencia explícita.
        $adicionales = config('nomina.conceptos_pago_adicionales_prestaciones', '{}');
        $adicionales = is_array($adicionales) ? $adicionales : json_decode($adicionales, true);
        if (!is_array($adicionales)) {
            throw new \RuntimeException('La configuración de conceptos adicionales de prestaciones debe ser un JSON válido.');
        }
        if (isset($adicionales[$prestacion])) {
            if (!is_array($adicionales[$prestacion])) {
                throw new \RuntimeException('Los conceptos adicionales deben ser una lista de identificadores.');
            }
            foreach ($adicionales[$prestacion] as $id) {
                if (!filter_var($id, FILTER_VALIDATE_INT) || (int)$id <= 0 || !NomConcepto::find((int)$id)) {
                    throw new \RuntimeException('Concepto adicional de prestación inexistente o inválido.');
                }
                $conceptos[] = (int)$id;
            }
        }
        return (float)NomDocRegistro::leftJoin('nom_doc_encabezados as pago_doc', 'pago_doc.id', '=', 'nom_doc_registros.nom_doc_encabezado_id')
            ->where('nom_doc_registros.core_empresa_id', PeriodoPrestaciones::empresa())
            ->where('nom_doc_registros.nom_contrato_id', $nom_contrato_id)->whereIn('nom_doc_registros.nom_concepto_id', array_unique($conceptos))
            ->where(function ($query) {
                $query->whereNull('pago_doc.estado')->orWhereNotIn('pago_doc.estado', ['Anulado', 'Anulada']);
            })->whereBetween('nom_doc_registros.fecha', [$fecha_inicial, $fecha_final])->sum('nom_doc_registros.valor_devengo');
    }

    public function get_registro_consolidado_mes_anterior( $fecha_final_promedios, $prestacion, $nom_contrato_id )
    {
        if ($this->contrato_complemento && isset($this->saldos_complemento[$prestacion])) {
            return new ConsolidadoPrestacionesSociales($this->saldos_complemento[$prestacion]);
        }
        $limites = PeriodoPrestaciones::anterior($fecha_final_promedios);
        return ConsolidadoPrestacionesSociales::where([
                                                        [ 'tipo_prestacion', '=', $prestacion ],
                                                        [ 'nom_contrato_id', '=', $nom_contrato_id ]
                                                    ])->whereBetween('fecha_fin_mes', $limites)->get()->first();
    }


    public function get_fecha_mes_anterior( $fecha_final_promedios )
    {
        $limites = PeriodoPrestaciones::anterior($fecha_final_promedios);
        return PeriodoPrestaciones::cierre($limites[1]);
    }

    public function formatear_numero_a_texto_dos_digitos( $numero )
    {
        if ( strlen($numero) == 1 )
        {
            return "0" . $numero;
        }

        return $numero;
    }


    public function get_valor_base_diaria($empleado, $fecha_inicial, $fecha_final, $nom_agrupacion_id, $base_liquidacion, $dias_trabajados = null, $fecha_salario = null)
    {
        $valor_base_diaria = 0;
        $valor_base_diaria_sueldo = 0;

        $cantidad_dias = is_null($dias_trabajados) ? PrestacionSocial::get_dias_reales_laborados($empleado, $fecha_inicial, $fecha_final) : $dias_trabajados;
        $fecha_salario = $fecha_salario ?: $fecha_final;

        switch ( $base_liquidacion )
        {
            case 'sueldo':
                
                $valor_base_diaria = ($empleado->salario_para_fecha($fecha_salario) / 30);

                break;
            
            case 'sueldo_mas_promedio_agrupacion':
                
                $valor_agrupacion_x_dia = 0;                

                $valor_acumulado_agrupacion = PrestacionSocial::get_valor_acumulado_agrupacion_entre_meses_conceptos_no_salario( $empleado, $nom_agrupacion_id, $fecha_inicial, $fecha_final );
                
                if ( $cantidad_dias != 0 )
                {
                    $valor_agrupacion_x_dia = $valor_acumulado_agrupacion / $cantidad_dias;
                }

                $valor_base_diaria = ($empleado->salario_para_fecha($fecha_salario) / 30) + $valor_agrupacion_x_dia;
                break;
            
            case 'promedio_agrupacion':

                $valor_acumulado_agrupacion = PrestacionSocial::get_valor_acumulado_agrupacion_entre_meses( $empleado, $nom_agrupacion_id, $fecha_inicial, $fecha_final );

                if ( $cantidad_dias != 0 )
                {
                    $valor_base_diaria = $valor_acumulado_agrupacion / $cantidad_dias;
                }

                break;
            
            default:
                # code...
                break;
        }

        return $valor_base_diaria;
    }


    public function retirar_consolidado_prestaciones($fecha_final_promedios)
    {
        try {
            PeriodoPrestaciones::cierre($fecha_final_promedios);
            return PeriodoPrestaciones::ejecutar(function () use ($fecha_final_promedios) {
                $limites = PeriodoPrestaciones::limites($fecha_final_promedios);
                $query = ConsolidadoPrestacionesSociales::where('fecha_fin_mes', '>=', $limites[0])->deEmpresa(PeriodoPrestaciones::empresa());
                if ((clone $query)->where('fecha_fin_mes', '>', $limites[1])->exists()) {
                    throw new \RuntimeException('Retire primero los consolidados de los meses posteriores.');
                }
                $mes = (clone $query)->whereBetween('fecha_fin_mes', $limites);
                if ((clone $mes)->where('estado', '<>', 'Activo')->exists()
                    || (new ContabilizacionProvisionNomina($fecha_final_promedios, 0))->get_estado($fecha_final_promedios)) {
                    throw new \RuntimeException('El mes tiene saldos iniciales o registros contabilizados; no se eliminará.');
                }
                $mes->delete();
                return '<h3><b>Registros retirados correctamente.</b></h3>';
            });
        } catch (\RuntimeException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        } catch (\InvalidArgumentException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        }
    }

    public function show( $contrato_id )
    {
        $aplicacion = Aplicacion::find( Input::get('id') );
        $contrato = NomContrato::find( $contrato_id );
        $miga_pan = [
                        [ 
                        'url' => $aplicacion->app.'?id='.$aplicacion->id,
                        'etiqueta' => $aplicacion->descripcion
                        ],
                        [ 
                        'url' => 'web?id='.$aplicacion->id.'&id_modelo=266',
                        'etiqueta' => 'Consolidados de prestaciones sociales'
                        ],
                        [ 
                        'url' => 'NO',
                        'etiqueta' => 'Empleado: ' . $contrato->tercero->descripcion
                        ]
                        ];
        
        $prestaciones_consolidadas = $contrato->prestaciones_consolidadas;
        $data = [
                    'vacaciones' => $prestaciones_consolidadas->where('tipo_prestacion', 'vacaciones')->sortBy('fecha_fin_mes')->all(),
                    'prima_legal' => $prestaciones_consolidadas->where('tipo_prestacion', 'prima_legal')->sortBy('fecha_fin_mes')->all(),
                    'cesantias' => $prestaciones_consolidadas->where('tipo_prestacion', 'cesantias')->sortBy('fecha_fin_mes')->all(),
                    'intereses_cesantias' => $prestaciones_consolidadas->where('tipo_prestacion', 'intereses_cesantias')->sortBy('fecha_fin_mes')->all()
                ];

        return View::make('nomina.prestaciones_sociales.show_prestaciones_consolidadas_empleado', compact('miga_pan','contrato','data'))->render();
    }
}
