<?php

namespace App\Http\Controllers\Nomina;

use Illuminate\Http\Request;

use App\Http\Controllers\Sistema\ModeloController;
use App\Http\Controllers\Core\TransaccionController;


// Modelos
use App\Core\TipoDocApp;
use App\Sistema\Modelo;
use App\Core\Empresa;

use App\Nomina\NomConcepto;
use App\Nomina\NomDocEncabezado;
use App\Nomina\NomDocRegistro;
use App\Nomina\NomContrato;

use App\Nomina\ModosLiquidacion\LiquidacionConcepto;
use App\Nomina\Exceptions\RetiroPersonalizadoException;
use App\Nomina\Services\Cotizante51Service;
use App\Nomina\Services\LiquidacionPorTurnosService;
use App\Nomina\Services\ParametroLegalService;
use App\Nomina\Services\RetiroPersonalizadoNominaService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Input;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel as Excel;

class NominaController extends TransaccionController
{
    protected $total_devengos_empleado = 0;
    protected $total_deducciones_empleado = 0;
    protected $vec_totales = [];
    protected $pos = 0;
    protected $registros_procesados = 0;
    protected $vec_campos;
    public $encabezado_doc;

    /* 
        7: Tiempo NO Laborado
        1: tiempo laborado
        6: Aux. transporte
        3: cuotas
        4: prestamos
        10: Fondo de solidaridad pensional
        12: Salud Obligatoria
        13: Pensión Obligatoria
        11: ReteFuente
    */
        
    // Nota: el orden de líquidación para 7, 1, 6, 10 7 11 es muy importante
    protected $array_ids_modos_liquidacion_automaticos = [ 7, 1, 6, 3, 4, 10, 12, 13, 11 ];
    //protected $array_ids_modos_liquidacion_automaticos = [ 10 ];

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $miga_pan = [
                ['url'=>'NO','etiqueta'=>'Nómina']
            ];

        return view( 'nomina.index', compact( 'miga_pan' ) );
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $this->set_variables_globales();

        return $this->crear( $this->app, $this->modelo, $this->transaccion, 'layouts.create', '' );
    }

    /*
        Por cada empleado activo liquida los conceptos automáticos, las cuotas y préstamos
        Además actualiza el total de devengos y deducciones en el documento de nómina
    */
    public function liquidacion($id)
    {
        try {
            return \App\Nomina\Services\OperacionVacaciones::documento($id, function () use ($id) {
                return $this->liquidacionSinTransaccion($id);
            });
        } catch (\RuntimeException $e) {
            return '<div class="alert alert-danger">'.e($e->getMessage()).'</div>';
        }
    }

    protected function liquidacionSinTransaccion($id)
    {
        $this->registros_procesados = 0;

        $usuario = Auth::user();

        $documento = NomDocEncabezado::find($id);

        if ( !$documento->esta_activo_para_transacciones() ) {
            return redirect( 'nomina/'.$id.'?id='.Input::get('id').'&id_modelo='.Input::get('id_modelo').'&id_transaccion='.Input::get('id_transaccion') )->with( 'mensaje_error', 'El documento de nómina no puede modificarse porque no está en estado Activo.' );
        }

        (new ParametroLegalService())->aplicarParametrosEnConfig($documento->fecha);

        $cantidad_registros_antes = NomDocRegistro::where('nom_doc_encabezado_id', $documento->id)->count();

        // Se obtienen los Empleados del documento
        $empleados_documento = $documento->empleados;

        // Guardar los valores para cada empleado 
        foreach ( $empleados_documento as $empleado ) 
        {
            if ( $empleado->clase_contrato == 'por_turnos') {
                if( (new LiquidacionPorTurnosService())->almacenar_registro_empleado( $empleado, $documento, $usuario ))
                {
                    $this->registros_procesados++;
                }

                continue;
            }

            $cant = count( $this->array_ids_modos_liquidacion_automaticos );

            for ( $i=0; $i < $cant; $i++ ) 
            {
                $this->liquidar_automaticos_empleado( $this->array_ids_modos_liquidacion_automaticos[$i], $empleado, $documento, $usuario);
            }
        }

        $this->actualizar_totales_documento($id);

        $cantidad_registros_despues = NomDocRegistro::where('nom_doc_encabezado_id', $documento->id)->count();
        $message = $this->get_message(max(0, $cantidad_registros_despues - $cantidad_registros_antes));

        return redirect( 'nomina/'.$id.'?id='.Input::get('id').'&id_modelo='.Input::get('id_modelo').'&id_transaccion='.Input::get('id_transaccion') )->with( 'flash_message', $message );
    }

    public function get_message( $registros_procesados )
    {
        if ( $registros_procesados > 0 )
        {
            return 'Liquidación automática finalizada correctamente. Se generaron '.$registros_procesados.' registros en una sola ejecución.';
        }

        return 'Liquidación automática finalizada correctamente. No se encontraron registros nuevos por generar.';
        
    }
    

    /*
        Recibe doc. de nómina, al empleado y el modo de liquidación para calcular el valor de devengo o deducción de cada concepto
    */
    public function liquidar_automaticos_empleado( $modo_liquidacion_id, $empleado, $documento_nomina, $usuario )
    {
        if ($empleado->excluye_aporte_obligatorio($modo_liquidacion_id)) {
            return;
        }

        $cotizante51Service = new Cotizante51Service();
        if ( $cotizante51Service->esCotizante51($empleado) && in_array($modo_liquidacion_id, [10, 12]) )
        {
            return;
        }

        $conceptos_automaticos = NomConcepto::where('estado','Activo')->where('modo_liquidacion_id', $modo_liquidacion_id)->get();

        foreach ( $conceptos_automaticos as $concepto )
        {
            $cant = 0;
            if ( $modo_liquidacion_id != 7 ) // Si no es TNL. Pueden haber varios registros de estos conceptos en el mismo Doc.
            {
                // Se valida si ya hay una liquidación previa del concepto en ese documento
                $registros_previos = NomDocRegistro::where('nom_doc_encabezado_id', $documento_nomina->id)
                                                    ->where('nom_contrato_id', $empleado->id);

                // En datos migrados puede existir un concepto manual diferente
                // para el mismo Fondo de Solidaridad. El código DIAN evita que
                // la reliquidación automática duplique ese descuento.
                if ($modo_liquidacion_id == 10 && (int)$concepto->cpto_dian_id > 0)
                {
                    $registros_previos->join('nom_conceptos AS concepto_previo', 'concepto_previo.id', '=', 'nom_doc_registros.nom_concepto_id')
                                      ->where('concepto_previo.cpto_dian_id', $concepto->cpto_dian_id);
                }else{
                    $registros_previos->where('nom_concepto_id', $concepto->id);
                }

                $cant = $registros_previos->count();
            }
                

            if ( $cant != 0 ) 
            {
                continue;
            }

            // Se llama al subsistema de liquidación
            $liquidacion = new LiquidacionConcepto( $concepto->id, $empleado, $documento_nomina);

            $valores = $liquidacion->calcular( $concepto->modo_liquidacion_id );

            foreach( $valores as $registro )
            {
                $registro = $this->normalizar_valores_registro_liquidacion($registro);

                if( ( $registro['valor_devengo'] + $registro['valor_deduccion']  + $registro['cantidad_horas'] ) != 0 )
                {
                    $registro['valor_devengo'] = round( $registro['valor_devengo'], 0);
                    $registro['valor_deduccion'] = round( $registro['valor_deduccion'], 0);
                    $this->almacenar_linea_registro_documento( $documento_nomina, $empleado, $concepto, $registro, $usuario);

                    $this->registros_procesados++;
                }
            }            
        } // Fin Por cada concepto
    }

    
    public function liquidacion_sp($id)
    {
        $this->registros_procesados = 0;

        $usuario = Auth::user();

        $core_empresa_id = $usuario->empresa_id;

        $documento = NomDocEncabezado::find($id);

        $cantidad_registros_antes = NomDocRegistro::where('nom_doc_encabezado_id', $documento->id)->count();

        // Se obtienen los Empleados del documento
        $empleados_documento = $documento->empleados;

        /**
         * 10: Fondo de solidaridad pensional
         * 12: Salud Obligatoria
         * 13: Pensión Obligatoria
         */
        $array_ids_modos_liquidacion_automaticos = [ 10, 12, 13];
        
        // Guardar los valores para cada empleado 
        foreach ( $empleados_documento as $empleado ) 
        {
            $cant = count( $array_ids_modos_liquidacion_automaticos );

            for ( $i=0; $i < $cant; $i++ ) 
            {                
                $this->liquidar_automaticos_empleado( $array_ids_modos_liquidacion_automaticos[$i], $empleado, $documento, $usuario);
            }
        }

        $this->actualizar_totales_documento($id);

        $cantidad_registros_despues = NomDocRegistro::where('nom_doc_encabezado_id', $documento->id)->count();
        $message = $this->get_message(max(0, $cantidad_registros_despues - $cantidad_registros_antes));

        return redirect( 'nomina/'.$id.'?id='.Input::get('id').'&id_modelo='.Input::get('id_modelo').'&id_transaccion='.Input::get('id_transaccion') )->with( 'flash_message', $message );
    }

    public function almacenar_linea_registro_documento($documento_nomina, $empleado, $concepto, $registro, $usuario)
    {
        // Algunas liquidaciones (por ejemplo, seguridad social en una liquidación
        // de contrato) no tienen una cantidad de horas asociada. La columna es
        // obligatoria en la base de datos, por lo que esos valores deben
        // persistirse como cero y no como NULL.
        $registro = $this->normalizar_valores_registro_liquidacion($registro);

        NomDocRegistro::create(
                                    ['nom_doc_encabezado_id' => $documento_nomina->id ] + 
                                    ['fecha' => $documento_nomina->fecha] + 
                                    ['core_empresa_id' => $documento_nomina->core_empresa_id] +  
                                    ['nom_concepto_id' => $concepto->id ] + 
                                    ['core_tercero_id' => $empleado->core_tercero_id ] + 
                                    ['nom_contrato_id' => $empleado->id ] + 
                                    ['estado' => 'Activo'] + 
                                    ['creado_por' => $usuario->email] + 
                                    ['modificado_por' => '']+ 
                                    $registro
                                );
    }

    protected function normalizar_valores_registro_liquidacion(array $registro)
    {
        foreach (['cantidad_horas', 'valor_devengo', 'valor_deduccion'] as $campo) {
            if (!isset($registro[$campo]) || $registro[$campo] === '') {
                $registro[$campo] = 0;
            }
        }

        return $registro;
    }

    /**
     * Muestra un documento de liquidación con sus registros
     */
    public function show($encabezado_doc_id)
    {
        $modelo = Modelo::find(Input::get('id_modelo'));

        $reg_anterior = NomDocEncabezado::where('id', '<', $encabezado_doc_id)->max('id');
        $reg_siguiente = NomDocEncabezado::where('id', '>', $encabezado_doc_id)->min('id');
        
        $encabezado_doc =  NomDocEncabezado::get_un_registro( $encabezado_doc_id );
        $lapso_documento = $encabezado_doc->lapso();

        $empleados = $encabezado_doc->empleados_ordenados_para_presentacion();

        $conceptos = $encabezado_doc->conceptos_liquidados();

        $totales = $this->construir_totales_documento($encabezado_doc_id);
        $totales_por_empleado_concepto = $totales['totales_por_empleado_concepto'];
        $totales_por_empleado = $totales['totales_por_empleado'];
        $totales_por_concepto = $totales['totales_por_concepto'];

        $miga_pan = [
                  ['url'=>'nomina?id='.Input::get('id'),'etiqueta'=>'Nómina'],
                  ['url'=>'web?id='.Input::get('id').'&id_modelo='.Input::get('id_modelo'),'etiqueta' => $modelo->descripcion ],
                  ['url'=>'NO','etiqueta' => 'Consulta' ]
              ];

        // Para el modelo relacionado: Empleados
        $modelo_crud = new ModeloController;
        $respuesta = $modelo_crud->get_tabla_relacionada($modelo, $encabezado_doc);

        $tabla = $respuesta['tabla'];
        $opciones = $respuesta['opciones'];
        $registro_modelo_padre_id = $respuesta['registro_modelo_padre_id'];
        $titulo_tab = $respuesta['titulo_tab'];

        $empresa = Empresa::find( $encabezado_doc->core_empresa_id);
        $ciudad = $empresa->ciudad->descripcion;

        $descripcion_transaccion = $encabezado_doc->tipo_documento_app->descripcion;

        $registros_contabilidad = $encabezado_doc->get_movimiento_contable();

        $opciones_retiro_personalizado = $encabezado_doc->esta_activo_para_transacciones()
            ? (new RetiroPersonalizadoNominaService())->opciones($encabezado_doc)
            : [];

        return view( 'nomina.show', compact( 'reg_anterior', 'reg_siguiente', 'miga_pan', 'empleados', 'conceptos', 'encabezado_doc', 'encabezado_doc_id', 'lapso_documento', 'tabla', 'opciones', 'registro_modelo_padre_id', 'titulo_tab', 'empresa', 'ciudad', 'descripcion_transaccion', 'registros_contabilidad', 'totales_por_empleado_concepto', 'totales_por_empleado', 'totales_por_concepto', 'opciones_retiro_personalizado' ) );

    }


    public function nomina_print($id)
    {
      ini_set('memory_limit', '512M');
      set_time_limit(120);

      $view_pdf = $this->vista_preliminar($id,'imprimir');

      $tam_hoja = 'folio';
      $orientacion='landscape';
      $pdf = App::make('dompdf.wrapper');
      $pdf->getDomPDF()->getOptions()->setLogOutputFile(storage_path('app/dompdf_log.htm'));
      $pdf->loadHTML(($view_pdf))->setPaper($tam_hoja,$orientacion);
      return $pdf->stream('nomina'.$this->encabezado_doc->documento_app.'.pdf');
    }


    // Generar vista para SHOW o IMPRIMIR
    public function vista_preliminar( $encabezado_doc_id, $vista )
    {
        $this->encabezado_doc =  NomDocEncabezado::get_un_registro($encabezado_doc_id);

        $empleados = $this->encabezado_doc->empleados_ordenados_para_presentacion();

        $conceptos = $this->encabezado_doc->conceptos_liquidados();

        $totales = $this->construir_totales_documento($encabezado_doc_id);
        $totales_por_empleado_concepto = $totales['totales_por_empleado_concepto'];
        $totales_por_empleado = $totales['totales_por_empleado'];
        $totales_por_concepto = $totales['totales_por_concepto'];

        $es_impresion = ($vista === 'imprimir');
        $tamano_letra_formato_1 = (float) config('nomina.formato_1_tamano_letra', env('NOMINA_FORMATO_1_TAMANO_LETRA', 12));
        if ($tamano_letra_formato_1 <= 0) {
            $tamano_letra_formato_1 = 12;
        }

        $tamano_letra_encabezado = round($tamano_letra_formato_1, 2);
        $tamano_letra_titulo = round($tamano_letra_formato_1 * 1.35, 2);
        $tamano_letra_tabla = round($tamano_letra_formato_1 * 0.82, 2);
        $alto_logo_formato_1 = round($tamano_letra_formato_1 * 5.5, 2);
        $ancho_logo_formato_1 = round($tamano_letra_formato_1 * 13.5, 2);

        $tabla = View::make( 'nomina.incluir.tabla_registros_documento', compact( 'empleados', 'conceptos', 'encabezado_doc_id', 'totales_por_empleado_concepto', 'totales_por_empleado', 'totales_por_concepto', 'es_impresion', 'tamano_letra_tabla' ) )->render();

        // DATOS ADICIONALES
        $tipo_doc_app = TipoDocApp::find($this->encabezado_doc->core_tipo_doc_app_id);
        $descripcion_transaccion = $tipo_doc_app->descripcion;

        $elaboro = $this->encabezado_doc->creado_por;
        $empresa = Empresa::find($this->encabezado_doc->core_empresa_id);
        $ciudad = DB::table('core_ciudades')
              ->where('id','=',$empresa->codigo_ciudad)
              ->value('descripcion');

        $encabezado_doc = $this->encabezado_doc;

        $firmas = '';
        if(Input::get('formato_impresion_id') == 2)
        {
            $tabla = View::make( 'nomina.incluir.tabla_registros_documento', compact( 'empleados', 'conceptos', 'encabezado_doc_id', 'totales_por_empleado_concepto', 'totales_por_empleado', 'totales_por_concepto', 'es_impresion' ) )->render();
            $view_1 = View::make('nomina.incluir.encabezado_transaccion2',compact('encabezado_doc','descripcion_transaccion','empresa','vista','ciudad') )->render();

            $view_pdf = $view_1.$tabla.$firmas.'<div class="page-break"></div>';
        }else{
            $view_1 = View::make('nomina.incluir.encabezado_transaccion',compact('encabezado_doc','descripcion_transaccion','empresa','vista','ciudad','tamano_letra_encabezado','tamano_letra_titulo','alto_logo_formato_1','ancho_logo_formato_1') )->render();

            $view_pdf = $view_1.$tabla.$firmas.'<div class="page-break"></div>';
        }
        
        
        return $view_pdf;
    }

    // Retiro de conceptos con modo liquidacion automatica
    public function retirar_liquidacion($id)
    {
        try {
            return \App\Nomina\Services\OperacionVacaciones::documento($id, function () use ($id) {
                return $this->retirar_liquidacionSinTransaccion($id);
            });
        } catch (\RuntimeException $e) {
            return '<div class="alert alert-danger">'.e($e->getMessage()).'</div>';
        }
    }

    protected function retirar_liquidacionSinTransaccion($id)
    {
        $documento_nomina = NomDocEncabezado::find( $id );

        if ( !$documento_nomina->esta_activo_para_transacciones() ) {
            return redirect( 'nomina/'.$id.'?id='.Input::get('id').'&id_modelo='.Input::get('id_modelo').'&id_transaccion='.Input::get('id_transaccion') )->with( 'mensaje_error', 'El documento de nómina no puede modificarse porque no está en estado Activo.' );
        }

        (new ParametroLegalService())->aplicarParametrosEnConfig($documento_nomina->fecha);

        $registros_documento = $documento_nomina->registros_liquidacion;

        $liquidacion_turnos_service = new LiquidacionPorTurnosService();
        $concepto_pago_turnos_id = (int)config('nomina.concepto_pago_turnos');

        foreach ( $registros_documento as $registro )
        {
            if ( $registro->contrato == null )
            {
                continue;
            }

            if ( $registro->contrato->clase_contrato == 'por_turnos' )
            {
                // Los contratos por turnos también pueden tener conceptos ingresados
                // manualmente. Al retirar la liquidación automática solamente se debe
                // reversar el registro que fue generado por los turnos.
                if ( $liquidacion_turnos_service->es_registro_automatico_turnos($registro) )
                {
                    $liquidacion_turnos_service->retirar_registro_empleado( $registro->contrato, $documento_nomina, $registro );
                }
                continue;
            }

            if ( (int)$registro->nom_concepto_id == $concepto_pago_turnos_id )
            {
                $liquidacion_turnos_service->retirar_registro_empleado( $registro->contrato, $documento_nomina );
                continue;
            }

            // El apoyo de sostenimiento de los pasantes se crea desde la estrategia
            // TiempoLaborado (modo 1), aunque el concepto configurado sea manual.
            // Por eso debe retirarse como un registro automático de tiempo laborado.
            if (
                $registro->concepto != null &&
                $registro->contrato->es_pasante_sena &&
                (int)$registro->nom_concepto_id === (int)config('nomina.concepto_a_pagar_pasante_sena')
            ) {
                $liquidacion = new LiquidacionConcepto($registro->concepto->id, $registro->contrato, $documento_nomina);
                $liquidacion->retirar(1, $registro);
                continue;
            }

            if ( $registro->concepto != null )
            {
                if ( in_array( $registro->concepto->modo_liquidacion_id, $this->array_ids_modos_liquidacion_automaticos) )
                {
                    // Se llama al subsistema de liquidación
                    $liquidacion = new LiquidacionConcepto( $registro->concepto->id, $registro->contrato, $documento_nomina);
                    $liquidacion->retirar( $registro->concepto->modo_liquidacion_id, $registro );
                }
            }   
        }

        $this->actualizar_totales_documento($id);

        return redirect( 'nomina/'.$id.'?id='.Input::get('id').'&id_modelo='.Input::get('id_modelo').'&id_transaccion='.Input::get('id_transaccion') )->with( 'flash_message','Registros automáticos retirados correctamente.' );
    }

    public function retirar_personalizado(Request $request, $nom_doc_encabezado_id)
    {
        $reglas = [
            'cantidad_esperada' => 'required|integer|min:1',
            'confirmar_retiro' => 'required|accepted',
        ];

        if ($request->grupo_empleado_id !== null && $request->grupo_empleado_id !== '') {
            $reglas['grupo_empleado_id'] = 'integer|min:0';
        }
        if ($request->nom_contrato_id !== null && $request->nom_contrato_id !== '') {
            $reglas['nom_contrato_id'] = 'integer|min:1';
        }
        if ($request->nom_concepto_id !== null && $request->nom_concepto_id !== '') {
            $reglas['nom_concepto_id'] = 'integer|min:1';
        }

        $validator = Validator::make($request->all(), $reglas, [
            'confirmar_retiro.accepted' => 'Debe confirmar el retiro.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'mensaje_error' => $validator->errors()->first(),
            ], 422);
        }

        if (
            ($request->grupo_empleado_id === null || $request->grupo_empleado_id === '') &&
            ($request->nom_contrato_id === null || $request->nom_contrato_id === '') &&
            ($request->nom_concepto_id === null || $request->nom_concepto_id === '')
        ) {
            return response()->json([
                'ok' => false,
                'mensaje_error' => 'Debe seleccionar al menos un grupo, empleado o concepto.',
            ], 422);
        }

        $documento = NomDocEncabezado::find((int) $nom_doc_encabezado_id);
        if (is_null($documento)) {
            return response()->json(['ok' => false, 'mensaje_error' => 'El documento de nómina no existe.'], 404);
        }

        if (Auth::check() && (int) $documento->core_empresa_id !== (int) Auth::user()->empresa_id) {
            return response()->json(['ok' => false, 'mensaje_error' => 'No está autorizado para modificar este documento.'], 403);
        }

        if (!$documento->esta_activo_para_transacciones()) {
            return response()->json([
                'ok' => false,
                'mensaje_error' => 'El documento de nómina no puede modificarse porque no está en estado Activo.',
            ], 422);
        }

        (new ParametroLegalService())->aplicarParametrosEnConfig($documento->fecha);

        try {
            $resultado = (new RetiroPersonalizadoNominaService())->retirar(
                $documento,
                $request->grupo_empleado_id,
                $request->nom_contrato_id,
                $request->nom_concepto_id,
                $request->cantidad_esperada
            );

            return response()->json(['ok' => true] + $resultado + [
                'mensaje' => $resultado['cantidad_retirada'] . ' registro(s) retirado(s) correctamente.',
            ]);
        } catch (RetiroPersonalizadoException $e) {
            return response()->json(['ok' => false, 'mensaje_error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Nómina: error en retiro personalizado.', [
                'documento_id' => $documento->id,
                'grupo_empleado_id' => $request->grupo_empleado_id,
                'nom_contrato_id' => $request->nom_contrato_id,
                'nom_concepto_id' => $request->nom_concepto_id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'mensaje_error' => 'No fue posible completar el retiro. No se modificó ningún registro.',
            ], 500);
        }
    }

    function actualizar_totales_documento($nom_doc_encabezado_id)
    {
        $documento = NomDocEncabezado::find($nom_doc_encabezado_id);
        $documento->total_devengos = NomDocRegistro::where('nom_doc_encabezado_id',$nom_doc_encabezado_id)->sum('valor_devengo');
        $documento->total_deducciones = NomDocRegistro::where('nom_doc_encabezado_id',$nom_doc_encabezado_id)->sum('valor_deduccion');
        $documento->save();
    }

    protected function construir_totales_documento($encabezado_doc_id)
    {
        $totales_agrupados = NomDocRegistro::select(
                                    'nom_contrato_id',
                                    'nom_concepto_id',
                                    DB::raw('SUM(valor_devengo) as sum_devengos'),
                                    DB::raw('SUM(valor_deduccion) as sum_deducciones')
                                )
                                ->where('nom_doc_encabezado_id', $encabezado_doc_id)
                                ->groupBy('nom_contrato_id', 'nom_concepto_id')
                                ->get();

        $totales_por_empleado_concepto = [];
        $totales_por_empleado = [];
        $totales_por_concepto = [];

        if ($totales_agrupados->isEmpty()) {
            $registros = NomDocRegistro::where('nom_doc_encabezado_id', $encabezado_doc_id)
                            ->get(['nom_contrato_id', 'nom_concepto_id', 'valor_devengo', 'valor_deduccion']);

            foreach ($registros as $registro) {
                $nom_contrato_id = $registro->nom_contrato_id;
                $nom_concepto_id = $registro->nom_concepto_id;
                $sum_dev = (float)$registro->valor_devengo;
                $sum_ded = (float)$registro->valor_deduccion;

                if (!isset($totales_por_empleado_concepto[$nom_contrato_id])) {
                    $totales_por_empleado_concepto[$nom_contrato_id] = [];
                }

                if (!isset($totales_por_empleado_concepto[$nom_contrato_id][$nom_concepto_id])) {
                    $totales_por_empleado_concepto[$nom_contrato_id][$nom_concepto_id] = [ 'dev' => 0, 'ded' => 0 ];
                }

                $totales_por_empleado_concepto[$nom_contrato_id][$nom_concepto_id]['dev'] += $sum_dev;
                $totales_por_empleado_concepto[$nom_contrato_id][$nom_concepto_id]['ded'] += $sum_ded;

                if (!isset($totales_por_empleado[$nom_contrato_id])) {
                    $totales_por_empleado[$nom_contrato_id] = [ 'dev' => 0, 'ded' => 0 ];
                }

                $totales_por_empleado[$nom_contrato_id]['dev'] += $sum_dev;
                $totales_por_empleado[$nom_contrato_id]['ded'] += $sum_ded;

                if (!isset($totales_por_concepto[$nom_concepto_id])) {
                    $totales_por_concepto[$nom_concepto_id] = 0;
                }

                $totales_por_concepto[$nom_concepto_id] += ($sum_dev + $sum_ded);
            }
        } else {
            foreach ($totales_agrupados as $fila)
            {
                if (!isset($totales_por_empleado_concepto[$fila->nom_contrato_id])) {
                    $totales_por_empleado_concepto[$fila->nom_contrato_id] = [];
                }

                $totales_por_empleado_concepto[$fila->nom_contrato_id][$fila->nom_concepto_id] = [
                    'dev' => (float)$fila->sum_devengos,
                    'ded' => (float)$fila->sum_deducciones
                ];

                if (!isset($totales_por_empleado[$fila->nom_contrato_id])) {
                    $totales_por_empleado[$fila->nom_contrato_id] = [ 'dev' => 0, 'ded' => 0 ];
                }

                $totales_por_empleado[$fila->nom_contrato_id]['dev'] += (float)$fila->sum_devengos;
                $totales_por_empleado[$fila->nom_contrato_id]['ded'] += (float)$fila->sum_deducciones;

                if (!isset($totales_por_concepto[$fila->nom_concepto_id])) {
                    $totales_por_concepto[$fila->nom_concepto_id] = 0;
                }

                $totales_por_concepto[$fila->nom_concepto_id] += ((float)$fila->sum_devengos + (float)$fila->sum_deducciones);
            }
        }

        return compact('totales_por_empleado_concepto', 'totales_por_empleado', 'totales_por_concepto');
    }

    public function get_datos_contrato( $contrato_id )
    {
        return NomContrato::find( $contrato_id );
    }

    public function duplicar_contrato_retirado( $contrato_id )
    {
        $id_app = Input::get('id');
        $id_modelo = Input::get('id_modelo');

        $contrato = NomContrato::find( (int)$contrato_id );

        if ( is_null( $contrato ) )
        {
            return redirect('web?id=' . $id_app . '&id_modelo=' . $id_modelo)->with('mensaje_error', 'No se encontro el contrato.');
        }

        if ( $contrato->estado != 'Retirado' )
        {
            return redirect('web?id=' . $id_app . '&id_modelo=' . $id_modelo)->with('mensaje_error', 'Solo se pueden duplicar contratos en estado Retirado.');
        }

        $nuevo_contrato = $contrato->replicate();
        $nuevo_contrato->estado = 'Activo';
        $nuevo_contrato->save();

        if ( method_exists( $nuevo_contrato, 'store_adicional' ) )
        {
            $nuevo_contrato->store_adicional( [], $nuevo_contrato );
        }

        return redirect('web/' . $nuevo_contrato->id . '/edit?id=' . $id_app . '&id_modelo=' . $id_modelo)->with('flash_message', 'Contrato DUPLICADO correctamente.');
    }

    // ASIGNACIÓN DE EMPLEADO A UN DOCUMENTO DE LIQUIDACION
    public function guardar_asignacion(Request $request)
    {
        if ($request->accion_masiva === 'agregar_empleados') {
            return $this->agregar_empleados_documento($request, $request->nom_doc_encabezado_id);
        }

        if ($request->accion_masiva === 'retirar_empleados') {
            return $this->retirar_empleados_documento($request, $request->nom_doc_encabezado_id);
        }

        // Se obtiene el modelo "Padre"
        $modelo = Modelo::find($request->url_id_modelo);

        $datos = app($modelo->name_space)->get_datos_asignacion();

        $documento_nomina = NomDocEncabezado::find( (int)$request->registro_modelo_padre_id );
        if (is_null($documento_nomina)) {
            return response()->json([
                'ok' => false,
                'mensaje_error' => 'El documento de nómina no existe.'
            ], 404);
        }

        if ( !$documento_nomina->esta_activo_para_transacciones() ) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'ok' => false,
                    'mensaje_error' => 'El documento de nómina no puede modificarse porque no está en estado Activo.'
                ], 422);
            }

            return redirect( 'nomina/' . $request->registro_modelo_padre_id . '?id=' . $request->url_id . '&id_modelo=' . $request->url_id_modelo . '&id_transaccion=' . $request->url_id_transaccion )
                ->with('mensaje_error', 'El documento de nómina no puede modificarse porque no está en estado Activo.');
        }

        $this->validate($request, ['registro_modelo_hijo_id' => 'required']);

        $ya_asignado = DB::table($datos['nombre_tabla'])
                        ->where($datos['registro_modelo_padre_id'], $request->registro_modelo_padre_id)
                        ->where($datos['registro_modelo_hijo_id'], $request->registro_modelo_hijo_id)
                        ->exists();
        if ($ya_asignado) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'ok' => false,
                    'mensaje_error' => 'El empleado ya está asignado a este documento.'
                ], 422);
            }

            return redirect( 'nomina/' . $request->registro_modelo_padre_id . '?id=' . $request->url_id . '&id_modelo=' . $request->url_id_modelo . '&id_transaccion=' . $request->url_id_transaccion )
                ->with('mensaje_error', 'El empleado ya está asignado a este documento.');
        }

        $contrato = $documento_nomina->query_contratos_disponibles_para_asignar()
            ->where('nom_contratos.id', (int)$request->registro_modelo_hijo_id)
            ->first();

        if (is_null($contrato)) {
            $mensaje = 'El contrato no se puede agregar. Verifique que esté activo, pertenezca a la empresa y que sus fechas coincidan con el lapso del documento.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['ok' => false, 'mensaje_error' => $mensaje], 422);
            }

            return redirect( 'nomina/' . $request->registro_modelo_padre_id . '?id=' . $request->url_id . '&id_modelo=' . $request->url_id_modelo . '&id_transaccion=' . $request->url_id_transaccion )
                ->with('mensaje_error', $mensaje);
        }

        $orden = $request->nombre_columna1;
        if ($orden === null || $orden === '') {
            $orden = DB::table($datos['nombre_tabla'])
                    ->where($datos['registro_modelo_padre_id'], $request->registro_modelo_padre_id)
                    ->max($datos['nombre_columna1']);
            $orden = is_null($orden) ? 1 : ((int)$orden + 1);
        }

        DB::table($datos['nombre_tabla'])
            ->insert([
                $datos['nombre_columna1'] => $orden,
                $datos['registro_modelo_padre_id'] => $request->registro_modelo_padre_id,
                $datos['registro_modelo_hijo_id'] => $request->registro_modelo_hijo_id
            ]);

        if ( $documento_nomina->tipo_liquidacion == 'terminacion_contrato' )
        {
            $empleado = NomContrato::find( (int)$request->registro_modelo_hijo_id );
            $empleado->estado = 'Retirado';
            $empleado->contrato_hasta = $documento_nomina->fecha;
            $empleado->save();
        }            

        if ($request->ajax() || $request->wantsJson()) {
            return $this->respuesta_tabla_empleados(
                $request->registro_modelo_padre_id,
                $request->url_id_modelo,
                $request->url_id,
                $request->url_id_transaccion,
                'Empleado AGREGADO correctamente al documento.'
            );
        }

        return redirect( 'nomina/' . $request->registro_modelo_padre_id . '?id=' . $request->url_id . '&id_modelo=' . $request->url_id_modelo . '&id_transaccion=' . $request->url_id_transaccion )->with('flash_message', 'Empleado AGREGADO correctamente al documento.');
    }

    /**
     * Agrega en bloque todos los contratos vigentes que aun no pertenecen al documento.
     */
    public function agregar_empleados_documento(Request $request, $nom_doc_encabezado_id)
    {
        $documento = NomDocEncabezado::find((int)$nom_doc_encabezado_id);
        $error = $this->validar_documento_para_gestion_empleados($documento);
        if (!is_null($error)) {
            return $error;
        }

        $contratos = $documento->query_contratos_disponibles_para_asignar()
            ->with('tercero')
            ->orderBy('core_terceros.descripcion')
            ->get();

        if ($contratos->isEmpty()) {
            return $this->respuesta_tabla_empleados(
                $documento->id,
                $request->url_id_modelo,
                $request->url_id,
                $request->url_id_transaccion,
                'No hay contratos pendientes que cumplan las fechas del documento.',
                ['contratos_agregados' => [], 'cantidad_agregados' => 0]
            );
        }

        $contratos_agregados = [];
        DB::transaction(function () use ($documento, $contratos, &$contratos_agregados) {
            $ultimo_orden = DB::table('nom_empleados_del_documento')
                ->where('nom_doc_encabezado_id', $documento->id)
                ->max('orden');
            $orden = is_null($ultimo_orden) ? 1 : ((int)$ultimo_orden + 1);

            $filas = [];
            $ids = [];
            foreach ($contratos as $contrato) {
                $filas[] = [
                    'orden' => $orden++,
                    'nom_doc_encabezado_id' => $documento->id,
                    'nom_contrato_id' => $contrato->id
                ];
                $ids[] = $contrato->id;
                $contratos_agregados[] = [
                    'id' => $contrato->id,
                    'identificacion' => $contrato->tercero->numero_identificacion,
                    'nombre' => $contrato->tercero->descripcion
                ];
            }

            DB::table('nom_empleados_del_documento')->insert($filas);

            if ($documento->tipo_liquidacion == 'terminacion_contrato') {
                NomContrato::whereIn('id', $ids)->update([
                    'estado' => 'Retirado',
                    'contrato_hasta' => $documento->fecha
                ]);
            }
        });

        return $this->respuesta_tabla_empleados(
            $documento->id,
            $request->url_id_modelo,
            $request->url_id,
            $request->url_id_transaccion,
            count($contratos_agregados) . ' empleado(s) agregado(s) correctamente.',
            [
                'contratos_agregados' => $contratos_agregados,
                'cantidad_agregados' => count($contratos_agregados)
            ]
        );
    }

    /**
     * Retira en bloque solo empleados que no tengan conceptos liquidados.
     */
    public function retirar_empleados_documento(Request $request, $nom_doc_encabezado_id)
    {
        $documento = NomDocEncabezado::find((int)$nom_doc_encabezado_id);
        $error = $this->validar_documento_para_gestion_empleados($documento);
        if (!is_null($error)) {
            return $error;
        }

        $asignados = DB::table('nom_empleados_del_documento')
            ->where('nom_doc_encabezado_id', $documento->id)
            ->pluck('nom_contrato_id');
        $asignados = $asignados instanceof \Illuminate\Support\Collection ? $asignados->toArray() : (array)$asignados;

        $protegidos = [];
        if (!empty($asignados)) {
            $protegidos = NomDocRegistro::where('nom_doc_encabezado_id', $documento->id)
                ->whereIn('nom_contrato_id', $asignados)
                ->distinct()
                ->pluck('nom_contrato_id');
            $protegidos = $protegidos instanceof \Illuminate\Support\Collection ? $protegidos->toArray() : (array)$protegidos;
        }

        $removibles = array_values(array_diff($asignados, $protegidos));

        DB::transaction(function () use ($documento, $removibles) {
            if (empty($removibles)) {
                return;
            }

            DB::table('nom_empleados_del_documento')
                ->where('nom_doc_encabezado_id', $documento->id)
                ->whereIn('nom_contrato_id', $removibles)
                ->delete();

            if ($documento->tipo_liquidacion == 'terminacion_contrato') {
                NomContrato::whereIn('id', $removibles)->update(['estado' => 'Activo']);
            }
        });

        $mensaje = count($removibles) . ' empleado(s) retirado(s).';
        if (!empty($protegidos)) {
            $mensaje .= ' ' . count($protegidos) . ' empleado(s) se conservaron porque tienen conceptos liquidados.';
        }
        if (empty($asignados)) {
            $mensaje = 'El documento no tiene empleados asignados.';
        }

        return $this->respuesta_tabla_empleados(
            $documento->id,
            $request->url_id_modelo,
            $request->url_id,
            $request->url_id_transaccion,
            $mensaje,
            [
                'contratos_retirados' => $removibles,
                'cantidad_retirados' => count($removibles),
                'cantidad_protegidos' => count($protegidos),
                'tipo_mensaje' => empty($protegidos) ? 'success' : 'warning'
            ]
        );
    }

    protected function validar_documento_para_gestion_empleados($documento)
    {
        if (is_null($documento)) {
            return response()->json(['ok' => false, 'mensaje_error' => 'El documento de nómina no existe.'], 404);
        }

        if (Auth::check() && (int)$documento->core_empresa_id !== (int)Auth::user()->empresa_id) {
            return response()->json(['ok' => false, 'mensaje_error' => 'No está autorizado para modificar este documento.'], 403);
        }

        if (!$documento->esta_activo_para_transacciones()) {
            return response()->json([
                'ok' => false,
                'mensaje_error' => 'El documento de nómina no puede modificarse porque no está en estado Activo.'
            ], 422);
        }

        return null;
    }

    // ELIMINACIÓN DE EMPLEADO DE UN DOCUMENTO DE LIQUIDACION
    public function eliminar_asignacion($nom_contrato_id, $nom_doc_encabezado_id, $id_app, $id_modelo_padre)
    {
        $documento_nomina = NomDocEncabezado::find( (int)$nom_doc_encabezado_id );

        if ( !$documento_nomina->esta_activo_para_transacciones() ) {
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'ok' => false,
                    'mensaje_error' => 'El documento de nómina no puede modificarse porque no está en estado Activo.'
                ], 422);
            }

            return redirect( 'nomina/' . $nom_doc_encabezado_id . '?id=' . $id_app . '&id_modelo=' . $id_modelo_padre)->with('mensaje_error', 'El documento de nómina no puede modificarse porque no está en estado Activo.');
        }

        if( !empty( $documento_nomina->registros_liquidacion->where('nom_contrato_id',(int)$nom_contrato_id)->all() ) )
        {
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'ok' => false,
                    'mensaje_error' => 'El empleado no puede ser RETIRADO del documento. Ya tiene registros de conceptos.'
                ], 422);
            }

            return redirect( 'nomina/' . $nom_doc_encabezado_id . '?id=' . $id_app . '&id_modelo=' . $id_modelo_padre)->with('mensaje_error', 'El empleado no puede ser RETIRADO del documento. Ya tiene registros de conceptos.');
        }

        if ( $documento_nomina->tipo_liquidacion == 'terminacion_contrato' )
        {
            $empleado = NomContrato::find( (int)$nom_contrato_id );
            $empleado->estado = 'Activo';
            $empleado->save();
        }

        // Se obtiene el modelo "Padre"
        $modelo = Modelo::find($id_modelo_padre);
        $datos = app($modelo->name_space)->get_datos_asignacion();

        DB::table($datos['nombre_tabla'])->where($datos['registro_modelo_hijo_id'], '=', $nom_contrato_id)
            ->where($datos['registro_modelo_padre_id'], '=', $nom_doc_encabezado_id)
            ->delete();

        if (request()->ajax() || request()->wantsJson()) {
            return $this->respuesta_tabla_empleados(
                $nom_doc_encabezado_id,
                $id_modelo_padre,
                $id_app,
                request()->get('id_transaccion'),
                'Empleado RETIRADO correctamente del documento.'
            );
        }

        return redirect( 'nomina/' . $nom_doc_encabezado_id . '?id=' . $id_app . '&id_modelo=' . $id_modelo_padre)->with('flash_message', 'Empleado RETIRADO correctamente del documento.');
    }

    protected function respuesta_tabla_empleados($nom_doc_encabezado_id, $id_modelo_padre, $id_app, $id_transaccion, $mensaje, array $datos_adicionales = [])
    {
        request()->merge([
            'id' => $id_app,
            'id_modelo' => $id_modelo_padre,
            'id_transaccion' => $id_transaccion
        ]);

        $modelo = Modelo::find($id_modelo_padre);
        $documento_nomina = NomDocEncabezado::find((int)$nom_doc_encabezado_id);

        $modelo_crud = new ModeloController;
        $respuesta = $modelo_crud->get_tabla_relacionada($modelo, $documento_nomina);

        return response()->json(array_merge([
            'ok' => true,
            'mensaje' => $mensaje,
            'tabla' => $respuesta['tabla'],
            'opciones' => $respuesta['opciones']
        ], $datos_adicionales));
    }

    public function export_registros_xlsx($encabezado_doc_id)
    {
        $encabezado_doc = NomDocEncabezado::find($encabezado_doc_id);
        if (is_null($encabezado_doc)) {
            return redirect('nomina')->with('mensaje_error', 'Documento no encontrado.');
        }

        $empleados = $encabezado_doc->empleados()->with('tercero')->get();
        $conceptos = $encabezado_doc->conceptos_liquidados();

        $totales = $this->construir_totales_documento($encabezado_doc_id);
        $totales_por_empleado_concepto = $totales['totales_por_empleado_concepto'];
        $totales_por_empleado = $totales['totales_por_empleado'];
        $totales_por_concepto = $totales['totales_por_concepto'];

        $cabeceras = ['No.', 'EMPLEADO', 'C.C.'];
        foreach ($conceptos as $concepto) {
            $cabeceras[] = $concepto->abreviatura;
        }
        $cabeceras[] = 'T. DEVEN.';
        $cabeceras[] = 'T. DEDUCC.';
        $cabeceras[] = 'T. A PAGAR';

        $filas = [];
        $i = 1;
        $total_dev_doc = 0;
        $total_ded_doc = 0;

        foreach ($empleados as $empleado) {
            $fila = [
                $i,
                $empleado->tercero->descripcion,
                $empleado->tercero->numero_identificacion
            ];

            foreach ($conceptos as $concepto) {
                $cell = $totales_por_empleado_concepto[$empleado->id][$concepto->id] ?? ['dev' => 0, 'ded' => 0];
                $fila[] = $cell['dev'] + $cell['ded'];
            }

            $total_dev = $totales_por_empleado[$empleado->id]['dev'] ?? 0;
            $total_ded = $totales_por_empleado[$empleado->id]['ded'] ?? 0;

            $fila[] = $total_dev;
            $fila[] = $total_ded;
            $fila[] = $total_dev - $total_ded;

            $total_dev_doc += $total_dev;
            $total_ded_doc += $total_ded;

            $filas[] = $fila;
            $i++;
        }

        $fila_totales = ['', '', ''];
        foreach ($conceptos as $concepto) {
            $fila_totales[] = $totales_por_concepto[$concepto->id] ?? 0;
        }
        $fila_totales[] = $total_dev_doc;
        $fila_totales[] = $total_ded_doc;
        $fila_totales[] = $total_dev_doc - $total_ded_doc;
        $filas[] = $fila_totales;

        $nombre_archivo = 'registros_liquidacion_' . $encabezado_doc->get_label_documento();
        $nombre_archivo = preg_replace('/[^A-Za-z0-9_\-]/', '_', $nombre_archivo);

        if (ob_get_length()) {
            ob_end_clean();
        }

        return Excel::create($nombre_archivo, function ($excel) use ($cabeceras, $filas) {
            $excel->setTitle('Registros de Liquidacion');
            $excel->sheet('Registros', function ($sheet) use ($cabeceras, $filas) {
                $sheet->setAutoSize(true);
                $sheet->row(1, $cabeceras);
                $sheet->rows($filas);
            });
        })->download('xlsx');
    }
    
}
