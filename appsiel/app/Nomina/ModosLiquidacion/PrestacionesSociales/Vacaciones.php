<?php

namespace App\Nomina\ModosLiquidacion\PrestacionesSociales;

use App\Nomina\ModosLiquidacion\LiquidacionPrestacionSocial;
use App\Nomina\ParametroLiquidacionPrestacionesSociales;

use Carbon\Carbon;

use App\Nomina\NomDocRegistro;
use App\Nomina\AgrupacionConcepto;
use App\Nomina\LibroVacacion;
use App\Nomina\ProgramacionVacacion;
use App\Nomina\PrestacionesLiquidadas;
use App\Nomina\ParametroLegal;

use App\Nomina\ModosLiquidacion\Estrategias\PrestacionSocial;
use Illuminate\Support\Facades\Auth;

class Vacaciones implements Estrategia
{
    const DIAS_BASE_LEGALES = 360;

    protected $historial_vacaciones;
    protected $tabla_resumen = [];
    protected $novedad_id;
    protected $fecha_final_promedios;
    protected $fecha_final_liquidacion;

    /*
        ** Hay vacaciones Compensadas y Disfrutadas
        ** Tener en cuenta días disfrutados (calendario) y días propios de las vacaciones
    */
    public function calcular(LiquidacionPrestacionSocial $liquidacion)
    {
        if (!$liquidacion['almacenar_registros']) { return $this->calcularInterno($liquidacion); }
        return \App\Nomina\Services\OperacionVacaciones::contrato($liquidacion['empleado']->id, function () use ($liquidacion) {
            return $this->calcularInterno($liquidacion);
        });
    }

    protected function calcularInterno(LiquidacionPrestacionSocial $liquidacion)
	{

        $parametros_prestacion = ParametroLiquidacionPrestacionesSociales::where('concepto_prestacion',$liquidacion['prestacion'])
                                                                        ->where('grupo_empleado_id',$liquidacion['empleado']->grupo_empleado_id)
                                                                        ->get()->first();

        $this->tabla_resumen['mensaje_error'] = '';

        if( is_null( $parametros_prestacion ) )
        {
            $this->tabla_resumen['mensaje_error'] = 'No están configurados los parámetros de Vacaciones para el grupo de empleado ' . $liquidacion['empleado']->grupo_empleado->descripcion;
            return $this->respuesta_error();
        }

        $registro_concepto = NomDocRegistro::where(
                                                    ['nom_doc_encabezado_id' => $liquidacion['documento_nomina']->id ] + 
                                                    ['nom_contrato_id' => $liquidacion['empleado']->id ] + 
                                                    ['nom_concepto_id' => $parametros_prestacion->nom_concepto_id ]
                                                )
                                            ->get()->first();

        if ( !is_null($registro_concepto) )
        {
            $this->tabla_resumen['mensaje_error'] = '<br>Vacaciones. La prestación ya está liquidada en el documento.';
            return $this->respuesta_error();
        }

        $this->historial_vacaciones = \App\Nomina\Services\SaldoVacaciones::pagos($liquidacion['empleado']->id, $liquidacion['documento_nomina']->fecha)
                                                    ->orderBy('nom_libro_vacaciones.periodo_pagado_hasta', 'desc')
                                                    ->take(1)->get(['nom_libro_vacaciones.*']);

        $this->fecha_final_promedios = $liquidacion['fecha_final_promedios'];
        $this->fecha_final_liquidacion = $liquidacion['fecha_final_liquidacion'];

        $dias_pendientes = $this->get_dias_pendientes( $liquidacion['empleado'], $liquidacion['documento_nomina'], $parametros_prestacion );
        $this->tabla_resumen['dias_pendientes'] = $dias_pendientes;

        $valor_base_diaria =  $this->get_valor_base_diaria( $liquidacion['empleado'], $this->get_fecha_final_promedios( $liquidacion['documento_nomina'] ), $liquidacion['documento_nomina']->tipo_liquidacion, $parametros_prestacion );

        $this->tabla_resumen['valor_base_diaria'] = $valor_base_diaria;

        if ( $liquidacion['documento_nomina']->tipo_liquidacion == 'terminacion_contrato' )
        {
            // Un anticipo no autoriza un descuento automático al terminar el contrato.
            $this->tabla_resumen['dias_anticipados_no_descontados'] = max(0, -$dias_pendientes);
            $dias_pendientes = max(0, $dias_pendientes);
            $this->tabla_resumen['dias_pendientes'] = $dias_pendientes;
            $valor_base_diaria = $this->get_valor_base_diaria_compensacion($liquidacion['empleado'], $liquidacion['documento_nomina']->fecha);
            $this->tabla_resumen['valor_base_diaria'] = $valor_base_diaria;
            $this->tabla_resumen['valor_salario_x_dia'] = $valor_base_diaria;
            $this->tabla_resumen['valor_acumulado_salario'] = $valor_base_diaria * 30;
            $this->tabla_resumen['valor_agrupacion_x_dia'] = $this->tabla_resumen['valor_acumulado_agrupacion'] = 0;
            $valor_total_vacaciones = $dias_pendientes * $valor_base_diaria;
            $this->tabla_resumen['valor_total_vacaciones'] = $valor_total_vacaciones;

            $this->tabla_resumen['vlr_dias_habiles'] = $valor_total_vacaciones;
            $this->tabla_resumen['vlr_dias_no_habiles'] = 0;

            $this->novedad_id = 0;
            $this->tabla_resumen['fecha_inicial_disfrute'] = '0000-00-00';
            $this->tabla_resumen['fecha_final_disfrute'] = '0000-00-00';

            $this->set_periodo_causacion_vacaciones( $liquidacion['empleado'], $liquidacion['documento_nomina'] );

            if ($dias_pendientes > 0) {
                \App\Nomina\Services\ConciliacionLibroVacaciones::asegurarHistoria($liquidacion['empleado']->id, $liquidacion['documento_nomina']->fecha);
            }
            if ( $liquidacion['almacenar_registros'] && $dias_pendientes > 0 )
            {
                $this->actualizar_libro_vacaciones( $liquidacion['empleado'], $liquidacion['documento_nomina'], null );
            }

            $valores = get_valores_devengo_deduccion( 'devengo',  $valor_total_vacaciones );
            $cantidad_horas = $dias_pendientes * ParametroLegal::horas_dia_laboral_para_fecha($liquidacion['documento_nomina']->fecha);

            return [ 
                        [
                            'cantidad_horas' => $cantidad_horas, // Se pagan vacaciones pendientes
                            'valor_devengo' => $valores->devengo,
                            'valor_deduccion' => $valores->deduccion,
                            'tabla_resumen' => $this->tabla_resumen  
                        ]
                    ];
        }

        $programacion_vacaciones = ProgramacionVacacion::where( [
                                                                    [ 'nom_contrato_id', '=', $liquidacion['empleado']->id ],
                                                                    [ 'tipo_novedad_tnl', '=', 'vacaciones' ],
                                                                    [ 'cantidad_dias_amortizados', '=', 0 ]
                                                                ] )
                                                        ->where('estado', 'Activo')
                                                        ->where('fecha_inicial_tnl', '<=', $liquidacion['documento_nomina']->lapso()->fecha_final)
                                                        ->orderBy('fecha_inicial_tnl')->first();

        if ( is_null($programacion_vacaciones) )
        {
            $this->tabla_resumen['mensaje_error'] = '<br>Empleado ' . $liquidacion['empleado']->tercero->descripcion  . ' no tiene vacaciones programadas pendientes por liquidar.';
            return $this->respuesta_error();
        }

        $this->novedad_id = $programacion_vacaciones->id;
        
        // El registro en el libro de vacaciones se creó al crear la programación de la vacación 
        $libro_vacaciones = LibroVacacion::where( 'novedad_tnl_id', $programacion_vacaciones->id )->get()->first();

        if (!$libro_vacaciones || (int)$libro_vacaciones->nom_doc_encabezado_id > 0) {
            throw new \RuntimeException('La programación no tiene libro pendiente válido o sus vacaciones ya fueron pagadas.');
        }
        \App\Nomina\Services\SoportesVacaciones::validar($programacion_vacaciones->fecha_inicial_tnl,
            $libro_vacaciones->fecha_aviso, $libro_vacaciones->dias_compensados, $libro_vacaciones->soporte_compensacion);
        $calendario = (new \App\Nomina\Services\CalculoFechaVacaciones())->calcular($liquidacion['empleado']->grupo_empleado_id,
            $programacion_vacaciones->fecha_inicial_tnl, $libro_vacaciones->dias_pagados, $libro_vacaciones->dias_compensados);
        if ($calendario['fecha_fin'] !== $programacion_vacaciones->fecha_final_tnl
            || $calendario['dias_no_habiles'] != $libro_vacaciones->dias_no_habiles) {
            throw new \RuntimeException('El calendario de la programación está desactualizado. Edite y guarde la programación pendiente para recalcular festivos antes de liquidar.');
        }
        if ($dias_pendientes < $libro_vacaciones->dias_pagados && trim((string)$libro_vacaciones->soporte_anticipo) === '') {
            throw new \RuntimeException('Registre el soporte del acuerdo de vacaciones anticipadas antes de liquidar días aún no causados.');
        }
        $valor_base_diaria = $this->get_valor_base_diaria($liquidacion['empleado'], $programacion_vacaciones->fecha_inicial_tnl,
            $liquidacion['documento_nomina']->tipo_liquidacion, $parametros_prestacion);
        $this->tabla_resumen['valor_base_diaria'] = $valor_base_diaria;
        $this->tabla_resumen['fecha_inicial_disfrute'] = $programacion_vacaciones->fecha_inicial_tnl;
        $this->tabla_resumen['fecha_final_disfrute'] = $programacion_vacaciones->fecha_final_tnl;

        $valor_base_diaria_compensacion = $this->get_valor_base_diaria_compensacion(
            $liquidacion['empleado'],
            $liquidacion['documento_nomina']->fecha
        );
        $this->tabla_resumen = array_merge(
            $this->tabla_resumen,
            $this->calcular_valores_vacaciones_programadas(
                $libro_vacaciones,
                $valor_base_diaria,
                $valor_base_diaria_compensacion
            )
        );

        $this->set_periodo_causacion_vacaciones( $liquidacion['empleado'], $liquidacion['documento_nomina'] );
        $this->aplicar_periodo_causado_previsto($libro_vacaciones);
        $this->validarSolapamiento($liquidacion['empleado']->id, $libro_vacaciones->id);
        $this->actualizar_causacion_segun_programacion( $libro_vacaciones, $parametros_prestacion );

        $cantidad_dias_amortizar = $this->get_cantidad_dias_amortizar( $programacion_vacaciones, $liquidacion['documento_nomina'] );
        $cantidad_dias_amortizar = max( 0, min( $cantidad_dias_amortizar, $programacion_vacaciones->cantidad_dias_pendientes_amortizar ) );

        if ( $liquidacion['almacenar_registros'] )
        {    
            // Actualiza programación de vacaciones (TNL)
            $this->actualizar_dias_amortizados_programacion( $programacion_vacaciones, $cantidad_dias_amortizar );
            $programacion_vacaciones->save();

            // Almacenar registro para los días no hábiles
            $this->crear_registro_concepto_vacaciones_dias_no_habiles( $programacion_vacaciones->id, $liquidacion['documento_nomina'], $liquidacion['empleado'], $libro_vacaciones->dias_no_habiles * ParametroLegal::horas_dia_laboral_para_fecha($liquidacion['documento_nomina']->fecha) );

            $this->actualizar_libro_vacaciones( $liquidacion['empleado'], $liquidacion['documento_nomina'], $libro_vacaciones );
        }        

        $valores = get_valores_devengo_deduccion( 'devengo', $this->tabla_resumen['vlr_dias_habiles'] );

        return [
                    [
                        'cantidad_horas' => $cantidad_dias_amortizar * ParametroLegal::horas_dia_laboral_para_fecha($liquidacion['documento_nomina']->fecha), // Se almacenan solo los días a amortizar, el resto del tiempo de vacaciones se almacenan en el documento siguiente de nómina
                        'valor_devengo' => $valores->devengo,
                        'valor_deduccion' => $valores->deduccion,
                        'novedad_tnl_id' => $this->novedad_id,
                        'tabla_resumen' => $this->tabla_resumen
                    ]
                ];
	}

    public function crear_registro_concepto_vacaciones_dias_no_habiles( $novedad_tnl_id, $documento_nomina, $empleado, $cantidad_horas_a_liquidar)
    {
        if ( $this->tabla_resumen['vlr_dias_no_habiles'] > 0 )
        {
            NomDocRegistro::create(
                                    [ 'nom_doc_encabezado_id' => $documento_nomina->id ] + 
                                    [ 'fecha' => $documento_nomina->fecha] + 
                                    [ 'core_empresa_id' => $documento_nomina->core_empresa_id] +  
                                    [ 'nom_concepto_id' => (int)config('nomina.concepto_vacaciones_dias_no_habiles') ] + 
                                    [ 'core_tercero_id' => $empleado->core_tercero_id ] + 
                                    [ 'nom_contrato_id' => $empleado->id ] +
                                    [ 'estado' => 'Activo' ] + 
                                    [ 'creado_por' => Auth::user()->email ] + 
                                    [ 'modificado_por' => '' ] +
                                    [ 'cantidad_horas' => $cantidad_horas_a_liquidar ] +
                                    [ 'valor_devengo' => round( $this->tabla_resumen['vlr_dias_no_habiles'], 0) ] +
                                    [ 'valor_deduccion' => 0 ] +
                                    [ 'novedad_tnl_id' => $novedad_tnl_id ]
                                );
        }
    }

    public function get_valor_base_diaria( $empleado, $fecha_final, $tipo_liquidacion, $parametros_prestacion )
    {
        if( is_null( $parametros_prestacion ) )
        {
            return 0;
        }

        $salarioFecha = method_exists($empleado, 'salario_para_fecha') ? $empleado->salario_para_fecha($fecha_final) : $empleado->sueldo;
        $valor_base_diaria = 0;
        $valor_base_diaria_sueldo = 0;

        $fecha_inicial = $parametros_prestacion->get_fecha_inicial_promedios( $fecha_final, $empleado );

        $this->tabla_resumen['fecha_inicial_promedios'] = $fecha_inicial;
        $this->tabla_resumen['fecha_final_promedios'] = $fecha_final;

        $nom_agrupacion_id = $parametros_prestacion->nom_agrupacion_id;
        if ( $tipo_liquidacion == 'terminacion_contrato' )
        {
            $nom_agrupacion_id = $parametros_prestacion->nom_agrupacion2_id;
        }

        $cantidad_dias = PrestacionSocial::get_dias_reales_laborados( $empleado, $fecha_inicial, $fecha_final );
        $this->tabla_resumen['cantidad_dias'] = $cantidad_dias;

        $this->tabla_resumen['base_liquidacion'] = $parametros_prestacion->base_liquidacion;

        $this->tabla_resumen['cantidad_dias_salario'] = ParametroLegal::horas_laborales_para_fecha($fecha_final) / ParametroLegal::horas_dia_laboral_para_fecha($fecha_final);

        switch ( $parametros_prestacion->base_liquidacion )
        {
            case 'sueldo':
                
                $valor_base_diaria = ($salarioFecha / 30);

                $this->tabla_resumen['descripcion_agrupacion'] = '';
                $this->tabla_resumen['valor_acumulado_salario'] = $salarioFecha;
                $this->tabla_resumen['valor_acumulado_agrupacion'] = 0;
                $this->tabla_resumen['valor_salario_x_dia'] = ($salarioFecha / 30);
                $this->tabla_resumen['valor_agrupacion_x_dia'] = 0;

                break;
            
            case 'sueldo_mas_promedio_agrupacion':
                
                $valor_agrupacion_x_dia = 0;                

                $valor_acumulado_agrupacion = PrestacionSocial::get_valor_acumulado_agrupacion_entre_meses_conceptos_no_salario( $empleado, $parametros_prestacion->nom_agrupacion_id, $fecha_inicial, $fecha_final );
                
                if ( $cantidad_dias != 0 )
                {
                    $valor_agrupacion_x_dia = $valor_acumulado_agrupacion / $cantidad_dias;
                }

                $this->tabla_resumen['descripcion_agrupacion'] = PrestacionSocial::get_agrupacion_validada($nom_agrupacion_id)->descripcion;
                $this->tabla_resumen['valor_acumulado_salario'] = $salarioFecha;
                $this->tabla_resumen['valor_acumulado_agrupacion'] = $valor_acumulado_agrupacion;
                $this->tabla_resumen['valor_salario_x_dia'] = ($salarioFecha / 30);
                $this->tabla_resumen['valor_agrupacion_x_dia'] = $valor_agrupacion_x_dia;

                if ( $valor_acumulado_agrupacion == 0 )
                {
                    $this->tabla_resumen['cantidad_dias'] = 0;
                }

                $valor_base_diaria = ($salarioFecha / 30) + $valor_agrupacion_x_dia;
                break;
            
            case 'promedio_agrupacion':

                $valor_acumulado_agrupacion = PrestacionSocial::get_valor_acumulado_agrupacion_entre_meses( $empleado, $parametros_prestacion->nom_agrupacion_id, $fecha_inicial, $fecha_final );

                if ( $cantidad_dias != 0 )
                {
                    $valor_base_diaria = $valor_acumulado_agrupacion / $cantidad_dias;
                }

                $this->tabla_resumen['descripcion_agrupacion'] = PrestacionSocial::get_agrupacion_validada($nom_agrupacion_id)->descripcion;
                $this->tabla_resumen['valor_acumulado_salario'] = 0;
                $this->tabla_resumen['valor_acumulado_agrupacion'] = $valor_acumulado_agrupacion;
                $this->tabla_resumen['valor_salario_x_dia'] = 0;
                $this->tabla_resumen['valor_agrupacion_x_dia'] = $valor_base_diaria;
                $this->tabla_resumen['cantidad_dias_salario'] = 0;

                if ( $valor_acumulado_agrupacion == 0 )
                {
                    $this->tabla_resumen['cantidad_dias'] = 0;
                }

                break;
            
            default:
                # code...
                break;
        }

        return $valor_base_diaria;
    }

    /**
     * El artículo 189 del C.S.T. ordena usar el último salario devengado para
     * la compensación en dinero. El sueldo vigente del contrato representa
     * esa base y se lleva a valor diario sobre 30 días de nómina.
     */
    public function get_valor_base_diaria_compensacion($empleado, $fecha = null)
    {
        $salario = (float)$empleado->sueldo;
        if (!empty($fecha) && method_exists($empleado, 'salario_para_fecha')) {
            $salario = $empleado->salario_para_fecha($fecha);
        }

        return $salario / 30;
    }

    public function calcular_valores_vacaciones_programadas($libro_vacaciones, $valor_base_diaria, $valor_base_diaria_compensacion)
    {
        $dias_disfrutados = (float)$libro_vacaciones->dias_disfrutados;
        $dias_compensados = (float)$libro_vacaciones->dias_compensados;
        if (($dias_disfrutados + $dias_compensados) <= 0 && (float)$libro_vacaciones->dias_pagados > 0)
        {
            $dias_disfrutados = (float)$libro_vacaciones->dias_pagados;
        }

        $dias_no_habiles = (float)$libro_vacaciones->dias_no_habiles;
        $valor_dias_disfrutados = $valor_base_diaria * $dias_disfrutados;
        $valor_dias_compensados = $valor_base_diaria_compensacion * $dias_compensados;
        $valor_dias_no_habiles = $valor_base_diaria * $dias_no_habiles;

        return [
            'dias_habiles' => $dias_disfrutados,
            'dias_disfrutados' => $dias_disfrutados,
            'dias_compensados' => $dias_compensados,
            'dias_no_habiles' => $dias_no_habiles,
            'valor_base_diaria_compensacion' => $valor_base_diaria_compensacion,
            'vlr_dias_disfrutados' => $valor_dias_disfrutados,
            'vlr_dias_compensados' => $valor_dias_compensados,
            'vlr_dias_habiles' => $valor_dias_disfrutados + $valor_dias_compensados,
            'vlr_dias_no_habiles' => $valor_dias_no_habiles,
            'valor_total_vacaciones' => $valor_dias_disfrutados
                                        + $valor_dias_compensados
                                        + $valor_dias_no_habiles,
        ];
    }


    public function get_cantidad_dias_amortizar( $programacion_vacaciones, $documento_nomina )
    {
        $fecha_final = $documento_nomina->lapso()->fecha_final;

        if ( $fecha_final > $programacion_vacaciones->fecha_final_tnl )
        {
            $fecha_final = $programacion_vacaciones->fecha_final_tnl;
        }

        return $this->diferencia_en_dias_entre_fechas( $programacion_vacaciones->fecha_inicial_tnl, $fecha_final ) + 1;
    }

    public function actualizar_dias_amortizados_programacion( &$programacion_vacaciones, $cantidad_dias )
    {
        $programacion_vacaciones->cantidad_dias_amortizados += $cantidad_dias;

        if ( $programacion_vacaciones->cantidad_dias_amortizados < 0 )
        {
            $programacion_vacaciones->cantidad_dias_amortizados = 0;
        }

        if ( $programacion_vacaciones->cantidad_dias_amortizados > $programacion_vacaciones->cantidad_dias_tnl )
        {
            $programacion_vacaciones->cantidad_dias_amortizados = $programacion_vacaciones->cantidad_dias_tnl;
        }

        $programacion_vacaciones->cantidad_dias_amortizados = round( $programacion_vacaciones->cantidad_dias_amortizados, 6 );
        $programacion_vacaciones->cantidad_dias_pendientes_amortizar = round( $programacion_vacaciones->cantidad_dias_tnl - $programacion_vacaciones->cantidad_dias_amortizados, 6 );
    }

    public function formatear_numero_a_texto_dos_digitos( $numero )
    {
        if ( strlen($numero) == 1 )
        {
            return "0" . $numero;
        }

        return $numero;
    }

    public function get_dias_pendientes( $empleado, $documento_nomina, $parametros_prestacion )
    {

        if( is_null( $parametros_prestacion ) )
        {
            return 0;
        }

        $fecha_final_causacion = $this->get_fecha_final_causacion($documento_nomina);
        $dias_pagados_vacaciones = \App\Nomina\Services\SaldoVacaciones::diasPagados($empleado->id, $fecha_final_causacion);
        $dias_totales_laborados = \App\Nomina\Services\SaldoVacaciones::causacion($empleado, $fecha_final_causacion);
        $dias_calendario_laborados = PrestacionSocial::calcular_dias_laborados_calendario_30_dias($empleado->fecha_ingreso, $fecha_final_causacion);
        $dias_totales_no_laborados = $dias_calendario_laborados - $dias_totales_laborados;
        
        /*
            Falta calcular los días no laborados
        */

        $dias_totales_vacaciones = $dias_totales_laborados * $parametros_prestacion->dias_a_liquidar / self::DIAS_BASE_LEGALES;

        $dias_pendientes = $dias_totales_vacaciones - $dias_pagados_vacaciones;

        $this->tabla_resumen['fecha_ingreso'] = $empleado->fecha_ingreso;
        $this->tabla_resumen['fecha_liquidacion'] = $fecha_final_causacion;
        $this->tabla_resumen['dias_totales_laborados'] = $dias_totales_laborados;
        $this->tabla_resumen['dias_totales_no_laborados'] = $dias_totales_no_laborados;
        $this->tabla_resumen['dias_totales_vacaciones'] = $dias_totales_vacaciones;
        $this->tabla_resumen['dias_pagados_vacaciones'] = $dias_pagados_vacaciones;
        $this->tabla_resumen['dias_pendientes'] = $dias_pendientes;

        $this->tabla_resumen['fecha_inicial_disfrute'] = $fecha_final_causacion;
        $this->tabla_resumen['fecha_final_disfrute'] = $fecha_final_causacion;

        $this->tabla_resumen['dias_habiles'] = $dias_pendientes;
        $this->tabla_resumen['dias_no_habiles'] = 0;

        return $dias_pendientes;
    }

    protected function aplicar_periodo_causado_previsto($libro)
    {
        $desde = $libro->periodo_causado_previsto_desde;
        $hasta = $libro->periodo_causado_previsto_hasta;
        if (empty($desde) && empty($hasta)) { return; }
        foreach ([$desde, $hasta] as $fecha) {
            $valor = \DateTime::createFromFormat('!Y-m-d', (string)$fecha);
            if (!$valor || $valor->format('Y-m-d') !== $fecha) {
                throw new \InvalidArgumentException('El período causado previsto de vacaciones requiere dos fechas válidas.');
            }
        }
        if ($desde > $hasta) {
            throw new \InvalidArgumentException('El período causado previsto de vacaciones está invertido.');
        }
        $this->tabla_resumen['periodo_pagado_desde'] = $desde;
        $this->tabla_resumen['periodo_pagado_hasta'] = $hasta;
    }

    protected function actualizar_causacion_segun_programacion( $libro_vacaciones, $parametros_prestacion )
    {
        $dias_vacaciones_programados = (float)$libro_vacaciones->dias_pagados;

        if ( $dias_vacaciones_programados <= 0 || (float)$parametros_prestacion->dias_a_liquidar <= 0 )
        {
            return;
        }

        $this->tabla_resumen['dias_totales_laborados'] = $dias_vacaciones_programados * self::DIAS_BASE_LEGALES / (float)$parametros_prestacion->dias_a_liquidar;
        $this->tabla_resumen['dias_totales_no_laborados'] = 0;
        $this->tabla_resumen['dias_totales_vacaciones'] = $this->tabla_resumen['dias_pagados_vacaciones'] + $dias_vacaciones_programados;
        $this->tabla_resumen['dias_pendientes'] = $dias_vacaciones_programados;
    }

    public function set_periodo_causacion_vacaciones( $empleado, $documento_nomina )
    {            
        $periodo_pagado_desde = $empleado->fecha_ingreso;
        if ( !empty( $this->historial_vacaciones->toArray() ) )
        {
            if ( $this->historial_vacaciones->last()->periodo_pagado_hasta != '0000-00-00' )
            {
                // Se agrega un día a la fecha del "Úlltimo día pagado en el libro de vacaciones"
                $periodo_pagado_desde = $this->sumar_dias_calendario_a_fecha( $this->historial_vacaciones->last()->periodo_pagado_hasta, 1 );
            }                
        }

        if ( $documento_nomina->tipo_liquidacion == 'terminacion_contrato' )
        {
            $periodo_pagado_hasta = $this->get_fecha_final_causacion( $documento_nomina );
        }else{
            $diasReconocidos = $this->tabla_resumen['dias_habiles']
                + (isset($this->tabla_resumen['dias_compensados']) ? $this->tabla_resumen['dias_compensados'] : 0);
            $periodo_pagado_hasta = (new \App\Nomina\Services\PeriodoCausadoVacaciones())->fin($periodo_pagado_desde, $diasReconocidos);

        }

        $fecha_final_contrato = $this->get_fecha_final_contrato( $empleado );
        if ( !is_null( $fecha_final_contrato ) && $periodo_pagado_hasta > $fecha_final_contrato )
        {
            $periodo_pagado_hasta = $fecha_final_contrato;
        }

        $this->tabla_resumen['periodo_pagado_desde'] = $periodo_pagado_desde;
        $this->tabla_resumen['periodo_pagado_hasta'] = $periodo_pagado_hasta;
    }

    protected function get_fecha_final_contrato( $empleado )
    {
        if ( !empty( $empleado->contrato_hasta ) && $empleado->contrato_hasta != '0000-00-00' )
        {
            return $empleado->contrato_hasta;
        }

        return $empleado->fecha_liquidacion_contrato();
    }

    protected function get_fecha_final_promedios( $documento_nomina )
    {
        if ( $documento_nomina->tipo_liquidacion == 'terminacion_contrato' && !empty($this->fecha_final_promedios) )
        {
            return $this->fecha_final_promedios;
        }

        return $documento_nomina->fecha;
    }

    protected function get_fecha_final_causacion( $documento_nomina )
    {
        if ( $documento_nomina->tipo_liquidacion == 'terminacion_contrato' && !empty($this->fecha_final_liquidacion) )
        {
            return $this->fecha_final_liquidacion;
        }

        return $documento_nomina->fecha;
    }

    public function actualizar_libro_vacaciones( $empleado, $documento_nomina, $libro_vacaciones )
    {
        if ( $documento_nomina->tipo_liquidacion == 'terminacion_contrato' )
        {
            // Se crea un registro en el Libro de vacaciones
            LibroVacacion::create(
                                    [ 'nom_contrato_id' => $empleado->id ] +
                                    [ 'nom_doc_encabezado_id' => $documento_nomina->id ] +
                                    [ 'novedad_tnl_id' => null ] +
                                    [ 'periodo_pagado_desde' => $this->tabla_resumen['periodo_pagado_desde'] ] +
                                    [ 'periodo_pagado_hasta' => $this->tabla_resumen['periodo_pagado_hasta'] ] +
                                    [ 'periodo_disfrute_vacacion_desde' => '0000-00-00' ] +
                                    [ 'periodo_disfrute_vacacion_hasta' => '0000-00-00' ] +
                                    [ 'dias_pagados' => $this->tabla_resumen['dias_pendientes'] ] +
                                    [ 'dias_compensados' => $this->tabla_resumen['dias_pendientes'] ] +
                                    [ 'dias_disfrutados' => 0 ] +
                                    [ 'dias_no_habiles' => 0 ] +
                                    [ 'valor_vacaciones' => $this->tabla_resumen['valor_total_vacaciones'] ]
                                );
        }else{
            // Ya el registro en el libro de vacaciones se creó al programar la Vacación.
            $libro_vacaciones->nom_doc_encabezado_id = $documento_nomina->id;
            $libro_vacaciones->periodo_pagado_desde = $this->tabla_resumen['periodo_pagado_desde'];
            $libro_vacaciones->periodo_pagado_hasta = $this->tabla_resumen['periodo_pagado_hasta'];
            $libro_vacaciones->valor_vacaciones = $this->tabla_resumen['valor_total_vacaciones'];
            $libro_vacaciones->save();
        }
    }
    private function respuesta_error()
    {
        return [
                    [
                        'cantidad_horas' => 0,
                        'valor_devengo' => 0,
                        'valor_deduccion' => 0,
                        'tabla_resumen' => $this->tabla_resumen
                    ]
                ];
    }

    public function get_valor_acumulado_provision()
    {
        return 0;
    }

    public function diferencia_en_dias_entre_fechas( string $fecha_inicial, string $fecha_final )
    {
        $fecha_ini = Carbon::createFromFormat('Y-m-d', $fecha_inicial);
        $fecha_fin = Carbon::createFromFormat('Y-m-d', $fecha_final );

        return abs( $fecha_ini->diffInDays($fecha_fin) );
    }

    public function sumar_dias_calendario_a_fecha( string $fecha, int $cantidad_dias )
    {
        $fecha_aux = Carbon::createFromFormat('Y-m-d', $fecha );

        return $fecha_aux->addDays( $cantidad_dias )->format('Y-m-d');
    }

    /*
        Este método se ejecuta por cada registro del documento de nómina.
        Pueden haber liquidaciones de conceptos distintos a vacaciones 
    */
    public function retirar(NomDocRegistro $registro)
    {
        return \App\Nomina\Services\OperacionVacaciones::contrato($registro->nom_contrato_id, function () use ($registro) {
            return $this->retirarInterno($registro);
        });
    }

    protected function retirarInterno(NomDocRegistro $registro)
    {
        if ( $registro->encabezado_documento->tipo_liquidacion == 'terminacion_contrato' )
        {

            if( is_null( $registro->contrato ) || is_null( $registro->concepto ) )
            {
                return 0;
            }

            $parametros_prestacion = ParametroLiquidacionPrestacionesSociales::where('concepto_prestacion','vacaciones')
                                                                        ->where('grupo_empleado_id',$registro->contrato->grupo_empleado_id)
                                                                        ->get()
                                                                        ->first();

            if( is_null( $parametros_prestacion ) )
            {
                return 0;
            }

            if ( $registro->nom_concepto_id != $parametros_prestacion->nom_concepto_id )
            {
                return 0;
            }
            
            // Borrar registro prestaciones liquidadas
            PrestacionesLiquidadas::retirar_prestacion( $registro->nom_doc_encabezado_id, $registro->nom_contrato_id, 'vacaciones' );
            
            // Borrar registro libro de vacaciones
            LibroVacacion::where(
                                    ['nom_doc_encabezado_id' => $registro->nom_doc_encabezado_id ] + 
                                    ['nom_contrato_id' => $registro->nom_contrato_id ]
                                )
                            ->get()->each(function ($libro) { $libro->delete(); });

            $registro->delete();

            return 0;
        }
        
        $novedad = $registro->novedad_tnl;
        
        if( is_null( $novedad ) )
        {
            return 0;
        }

        if( is_null( $registro->contrato ) )
        {
            return 0;
        }

        $parametros_prestacion = ParametroLiquidacionPrestacionesSociales::where('concepto_prestacion','vacaciones')
                                                                        ->where('grupo_empleado_id',$registro->contrato->grupo_empleado_id)
                                                                        ->get()
                                                                        ->first();
        
        if( is_null( $parametros_prestacion ) )
        {
            return 0;
        }

        if ( $registro->nom_concepto_id == $parametros_prestacion->nom_concepto_id )
        {
            $libroPago = LibroVacacion::where('novedad_tnl_id', $novedad->id)->first();
            if (!$libroPago || (int)$libroPago->nom_doc_encabezado_id !== (int)$registro->nom_doc_encabezado_id) {
                throw new \RuntimeException('Este registro solo amortiza tiempo. Retírelo desde la liquidación de nómina, sin retirar el pago de vacaciones.');
            }
            if (NomDocRegistro::where('novedad_tnl_id', $novedad->id)
                ->where('nom_doc_encabezado_id', '<>', $registro->nom_doc_encabezado_id)->exists()) {
                throw new \RuntimeException('Retire primero las amortizaciones de los otros documentos antes de retirar el pago inicial de vacaciones.');
            }
            // 1. Actualiza programación de vacaciones (TNL)
            $programacion_vacaciones = ProgramacionVacacion::find( $novedad->id );
            $cantidad_dias_amortizar = $registro->cantidad_horas / ParametroLegal::horas_dia_laboral_para_fecha($registro->fecha);

            $this->actualizar_dias_amortizados_programacion( $programacion_vacaciones, -1 * $cantidad_dias_amortizar );
            $programacion_vacaciones->save();
            
            // 2.
            PrestacionesLiquidadas::retirar_prestacion( $registro->nom_doc_encabezado_id, $registro->nom_contrato_id, 'vacaciones' );
            
            // 3.
            $libro_vacaciones = LibroVacacion::where( 'novedad_tnl_id', $programacion_vacaciones->id )->get()->first();
            $libro_vacaciones->nom_doc_encabezado_id = 0;
            $libro_vacaciones->periodo_pagado_desde = '0000-00-00';
            $libro_vacaciones->periodo_pagado_hasta = '0000-00-00';
            $libro_vacaciones->valor_vacaciones = 0;
            $libro_vacaciones->save();

            $registro->delete();
        }

        if ( $registro->nom_concepto_id == (int)config('nomina.concepto_vacaciones_dias_no_habiles') )
        {
            $registro->delete();
        }
    }
    protected function validarSolapamiento($contrato, $libro)
    {
        if (LibroVacacion::where('nom_contrato_id', $contrato)->where('id', '<>', $libro)
            ->where('nom_doc_encabezado_id', '>', 0)
            ->where('periodo_pagado_desde', '<=', $this->tabla_resumen['periodo_pagado_hasta'])
            ->where('periodo_pagado_hasta', '>=', $this->tabla_resumen['periodo_pagado_desde'])->exists()) {
            throw new \RuntimeException('El período causado se solapa con vacaciones ya registradas. Concilie el libro antes de liquidar.');
        }
    }

}
