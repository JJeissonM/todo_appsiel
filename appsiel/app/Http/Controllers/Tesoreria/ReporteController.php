<?php

namespace App\Http\Controllers\Tesoreria;

use Illuminate\Http\Request;

use App\Core\Acl;

use App\Http\Controllers\Core\ConfiguracionController;
use App\Matriculas\Matricula;
use App\Matriculas\Curso;
use App\Matriculas\PeriodoLectivo;

use App\Core\Colegio;
use App\Core\TipoDocApp;
use App\Core\Tercero;
use App\Core\TurnoOperativo;
use App\Sistema\Aplicacion;
use App\Tesoreria\Services\ReportsServices;
use App\Tesoreria\TesoLibretasPago;
use App\Tesoreria\TesoRecaudosLibreta;
use App\Tesoreria\TesoPlanPagosEstudiante;
use App\Tesoreria\TesoCuentaBancaria;
use App\Tesoreria\TesoCaja;
use App\Tesoreria\ControlCheque;
use App\Tesoreria\TesoEntidadFinanciera;
use App\Tesoreria\TesoMotivo;
use App\Tesoreria\TesoMedioRecaudo;
use App\Tesoreria\TesoMovimiento;
use App\Inventarios\InvProducto;
use App\VentasPos\Pdv;
use App\VentasPos\Services\CashRegisterShiftService;
use App\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Input;
use Illuminate\Support\Facades\View;
use Khill\Lavacharts\Laravel\LavachartsFacade;

class ReporteController extends TesoreriaController
{

    /**
     * Listado de cheques emitidos/recibidos durante un periodo.
     *
     * teso_control_cheques no tiene core_empresa_id. El tercero es, por tanto,
     * el límite de empresa que impide exponer cheques de otra compañía.
     */
    public function teso_listado_cheques(Request $request)
    {
        $fecha_desde = trim((string)$request->teso_cheques_fecha_desde);
        $fecha_hasta = trim((string)$request->teso_cheques_fecha_hasta);
        $tercero_id = (int)$request->teso_cheques_tercero_id;

        if (!$this->fechaReporteValida($fecha_desde) || !$this->fechaReporteValida($fecha_hasta)) {
            return '<div class="alert alert-danger">Debe ingresar un rango de fechas válido.</div>';
        }

        if ($fecha_desde > $fecha_hasta) {
            return '<div class="alert alert-danger">La Fecha desde no puede ser posterior a la Fecha hasta.</div>';
        }

        $tercero = null;
        if ($tercero_id > 0) {
            $tercero = Tercero::where('id', $tercero_id)
                ->where('core_empresa_id', (int)Auth::user()->empresa_id)
                ->first();

            if (is_null($tercero)) {
                return '<div class="alert alert-danger">El tercero seleccionado no pertenece a la empresa actual.</div>';
            }
        }

        $query = ControlCheque::query()
            ->join('core_terceros', 'core_terceros.id', '=', 'teso_control_cheques.tercero_id')
            ->leftJoin('core_tipos_docs_apps AS tipo_doc_origen', 'tipo_doc_origen.id', '=', 'teso_control_cheques.core_tipo_doc_app_id_origen')
            ->leftJoin('sys_tipos_transacciones AS transaccion_origen', 'transaccion_origen.id', '=', 'teso_control_cheques.core_tipo_transaccion_id_origen')
            ->where('core_terceros.core_empresa_id', (int)Auth::user()->empresa_id)
            ->where('teso_control_cheques.fecha_emision', '>=', $fecha_desde)
            ->where('teso_control_cheques.fecha_emision', '<=', $fecha_hasta);

        if ($tercero_id > 0) {
            $query->where('teso_control_cheques.tercero_id', $tercero_id);
        }

        $cheques = $query->select(
                'teso_control_cheques.id',
                'teso_control_cheques.fecha_emision',
                'teso_control_cheques.numero_cheque',
                'teso_control_cheques.valor',
                'teso_control_cheques.estado',
                'teso_control_cheques.core_tipo_transaccion_id_origen',
                'teso_control_cheques.core_tipo_doc_app_id_origen',
                'teso_control_cheques.consecutivo',
                'core_terceros.descripcion AS tercero',
                'core_terceros.numero_identificacion AS tercero_identificacion',
                'transaccion_origen.core_app_id AS origen_app_id',
                DB::raw('CONCAT(COALESCE(tipo_doc_origen.prefijo, ""), IF(tipo_doc_origen.prefijo IS NULL OR tipo_doc_origen.prefijo = "", "", " "), teso_control_cheques.consecutivo) AS documento_origen')
            )
            ->orderByRaw('CAST(teso_control_cheques.numero_cheque AS UNSIGNED) ASC')
            ->orderBy('teso_control_cheques.numero_cheque')
            ->orderBy('teso_control_cheques.fecha_emision')
            ->orderBy('teso_control_cheques.id')
            ->get();

        $empresa = Auth::user()->empresa;
        $total = $cheques->sum('valor');

        $vista = View::make('tesoreria.reportes.listado_cheques', compact(
            'fecha_desde',
            'fecha_hasta',
            'tercero',
            'empresa',
            'cheques',
            'total'
        ))->render();

        $reporte = json_decode($request->reporte_instancia);
        if (is_object($reporte) && isset($reporte->id)) {
            Cache::forever('pdf_reporte_' . $reporte->id, $vista);
        }

        return $vista;
    }

    protected function fechaReporteValida($fecha)
    {
        $fecha_objeto = \DateTime::createFromFormat('Y-m-d', $fecha);

        return $fecha_objeto !== false && $fecha_objeto->format('Y-m-d') === $fecha;
    }

    public static function grafica_movimientos_diarios($fecha_desde, $fecha_hasta)
    {
        $registros_entradas = TesoMovimiento::leftJoin('teso_motivos', 'teso_motivos.id', '=', 'teso_movimientos.teso_motivo_id')
                                        ->whereBetween('fecha', [$fecha_desde, $fecha_hasta])
                                        ->where('teso_motivos.movimiento', '=', 'entrada')
                                        ->where('teso_motivos.teso_tipo_motivo', '<>', 'traslado-efectivo')
                                        ->select(DB::raw('sum(teso_movimientos.valor_movimiento) AS valor_movimiento'), 'teso_movimientos.fecha')
                                        ->groupBy('fecha')
                                        ->orderBy('fecha')
                                        ->get();

        $registros_salidas = TesoMovimiento::leftJoin('teso_motivos', 'teso_motivos.id', '=', 'teso_movimientos.teso_motivo_id')
                                        ->whereBetween('fecha', [$fecha_desde, $fecha_hasta])
                                        ->where('teso_motivos.movimiento', '=', 'salida')
                                        ->where('teso_motivos.teso_tipo_motivo', '<>', 'traslado-efectivo')
                                        ->select(DB::raw('sum(teso_movimientos.valor_movimiento) AS valor_movimiento'), 'teso_movimientos.fecha')
                                        ->groupBy('fecha')
                                        ->orderBy('fecha')
                                        ->get();


        // Crear array temporal para luego llenar el array de la grÃƒÂ¡fica
        $registros = [];
        $begin = new \DateTime($fecha_desde);
        $end   = new \DateTime($fecha_hasta);
        $k = 0;
        for ($i = $begin; $i <= $end; $i->modify('+1 day')) {
            $registros[$k]['fecha'] = $i->format("Y-m-d");

            // Para los movimientos de entradas de efectivo
            $consulta_aux = $registros_entradas->where('fecha', $i->format("Y-m-d"))->first();
            $valor_movimiento = 0;
            if (!is_null($consulta_aux)) {
                $valor_movimiento = $consulta_aux->valor_movimiento;
            }
            $registros[$k]['entradas'] = $valor_movimiento;


            // Para los movimientos de salidas de efectivo
            $consulta_aux = $registros_salidas->where('fecha', $i->format("Y-m-d"))->first();
            $valor_movimiento = 0;
            if (!is_null($consulta_aux)) {
                $valor_movimiento = $consulta_aux->valor_movimiento;
            }
            $registros[$k]['salidas'] = $valor_movimiento;

            $k++;
        }


        $stocksTable1 = LavachartsFacade::DataTable();
        $stocksTable1->addDateColumn('Fecha')
            ->addNumberColumn('Recaudos')
            ->addNumberColumn('Pagos');

        //dd( $registros );
        $i = 0;
        $tabla = [];
        foreach ($registros as $linea) {
            $stocksTable1->addRow([$linea['fecha'], $linea['entradas'], $linea['salidas'] * -1]);

            $tabla[$i]['fecha'] = $linea['fecha'];
            $tabla[$i]['valor_entradas'] = $linea['entradas'];
            $tabla[$i]['valor_salidas'] = $linea['salidas'] * -1;
            $i++;
        }

        // Se almacena la grÃƒÂ¡fica en movimiento_tesoreria, luego se llama en la vista [ como mÃƒÂ¡gia :) ]
        LavachartsFacade::BarChart('movimiento_tesoreria', $stocksTable1, [
            'is3D' => True,
            'orientation' => 'horizontal',
        ]);

        return $tabla;
    }

    public function actualizar_estado_cartera()
    {
        // 1ro. PROCESO QUE ACTUALIZA LAS CARTERAS, asignando EL ESTADO Vencida
        // Actualizar las cartera con fechas inferior a hoy y con estado distinto a Pagada
        TesoPlanPagosEstudiante::where('fecha_vencimiento', '<', date('Y-m-d'))
                                ->where('estado', '<>', 'Pagada')
                                ->update(['estado' => 'Vencida']);
    }

    public function cartera_vencida_estudiantes()
    {
        $this->actualizar_estado_cartera();

        $colegio = Colegio::where('empresa_id', Auth::user()->empresa_id)->first();
        if (is_null($colegio)) {
            return redirect()->back()->with('mensaje_error', 'La empresa no tiene un colegio configurado.');
        }

        $curso_id = trim((string)Input::get('curso_id', ''));
        $periodo_lectivo_id = trim((string)Input::get('periodo_lectivo_id', ''));

        $cursos = ['' => 'Todos'];
        foreach (Curso::where('id_colegio', $colegio->id)->where('estado', 'Activo')->orderBy('descripcion')->get() as $opcion) {
            $cursos[$opcion->id] = $opcion->descripcion;
        }
        if ($curso_id !== '' && !array_key_exists($curso_id, $cursos)) {
            $curso_id = '';
        }

        $periodos_lectivos = ['' => 'Todos'];
        foreach (PeriodoLectivo::where('id_colegio', $colegio->id)->orderBy('fecha_desde', 'DESC')->get() as $opcion) {
            $periodos_lectivos[$opcion->id] = $opcion->descripcion;
        }
        if ($periodo_lectivo_id !== '' && !array_key_exists($periodo_lectivo_id, $periodos_lectivos)) {
            $periodo_lectivo_id = '';
        }


        // CreaciÃƒÂ³n de grÃƒÂ¡fico de Torta MATRICULAS
        $stocksTable1 = LavachartsFacade::DataTable();

        $stocksTable1->addStringColumn('Meses')
            ->addNumberColumn('Valor');

        // Obtención de datos. La consulta se hace una sola vez por concepto y
        // usa la libreta exacta para no duplicar cartera de estudiantes que
        // tienen matrículas en más de un año lectivo.
        $concepto = config('matriculas.inv_producto_id_default_matricula');
        $cartera_matriculas = $this->carteraVencidaPorMes($colegio->id, $curso_id, $periodo_lectivo_id, $concepto);
        foreach ($cartera_matriculas as $num_mes => $valor) {
            $stocksTable1->addRow([ConfiguracionController::nombre_mes($num_mes), (float)$valor]);
        }

        $chart1 = LavachartsFacade::PieChart('torta_matriculas', $stocksTable1, [
            'is3D'                  => True,
            'pieSliceText'          => 'value'
        ]);


        // CreaciÃƒÂ³n de grÃƒÂ¡fico de Torta PENSIONES
        $stocksTable = LavachartsFacade::DataTable();

        $stocksTable->addStringColumn('Meses')
            ->addNumberColumn('Valor');

        // ObtenciÃƒÂ³n de datos
        $concepto = config('matriculas.inv_producto_id_default_pension');
        $cartera_pensiones = $this->carteraVencidaPorMes($colegio->id, $curso_id, $periodo_lectivo_id, $concepto);
        foreach ($cartera_pensiones as $num_mes => $valor) {
            $stocksTable->addRow([ConfiguracionController::nombre_mes($num_mes), (float)$valor]);
        }

        $chart = LavachartsFacade::PieChart('torta_pensiones', $stocksTable, [
            'is3D'                  => True,
            'pieSliceText'          => 'value'
        ]);



        $miga_pan = [
            ['url' => 'NO', 'etiqueta' => 'Tesoreria']
        ];

        $total_matriculas = array_sum($cartera_matriculas);
        $total_pensiones = array_sum($cartera_pensiones);
        $total_general = $total_matriculas + $total_pensiones;

        return view('tesoreria.cartera_vencida_estudiantes', compact(
            'cartera_pensiones',
            'cartera_matriculas',
            'total_matriculas',
            'total_pensiones',
            'total_general',
            'miga_pan',
            'cursos',
            'curso_id',
            'periodos_lectivos',
            'periodo_lectivo_id'
        ));
    }

    protected function carteraVencidaPorMes($colegio_id, $curso_id, $periodo_lectivo_id, $concepto)
    {
        $expresion_mes = "DATE_FORMAT(teso_cartera_estudiantes.fecha_vencimiento, '%m')";
        $consulta = TesoPlanPagosEstudiante::join('teso_libretas_pagos', 'teso_libretas_pagos.id', '=', 'teso_cartera_estudiantes.id_libreta')
            ->join('sga_matriculas', 'sga_matriculas.id', '=', 'teso_libretas_pagos.matricula_id')
            ->where('sga_matriculas.id_colegio', (int)$colegio_id)
            ->where('teso_cartera_estudiantes.inv_producto_id', '=', $concepto)
            ->where('teso_cartera_estudiantes.estado', '=', 'Vencida')
            ->where('teso_cartera_estudiantes.saldo_pendiente', '>', 0);

        if ($curso_id !== '') {
            $consulta->where('sga_matriculas.curso_id', '=', (int)$curso_id);
        }
        if ($periodo_lectivo_id !== '') {
            $consulta->where('sga_matriculas.periodo_lectivo_id', '=', (int)$periodo_lectivo_id);
        }

        $registros = $consulta
            ->select(DB::raw($expresion_mes . ' AS mes'), DB::raw('SUM(teso_cartera_estudiantes.saldo_pendiente) AS total'))
            ->groupBy(DB::raw($expresion_mes))
            ->get();

        $totales = [];
        for ($mes = 1; $mes <= 12; $mes++) {
            $totales[str_pad($mes, 2, '0', STR_PAD_LEFT)] = 0;
        }
        foreach ($registros as $registro) {
            $totales[$registro->mes] = (float)$registro->total;
        }

        return $totales;
    }

    /*
        flujo_de_efectivo
    */
    public function flujo_de_efectivo()
    {
        //$cajas = $this->get_cajas( Auth::user()->empresa_id );
        //$cuentas_bancarias = $this->get_cuentas_bancarias( Auth::user()->empresa_id );

        $registros2 = Tercero::where('core_empresa_id', '=', Auth::user()->empresa_id)->orderBy('descripcion')->get();
        $terceros[''] = '';
        foreach ($registros2 as $fila) {
            $terceros[$fila->numero_identificacion] = $fila->numero_identificacion . " " . $fila->descripcion;
        }

        $miga_pan = [
            ['url' => 'tesoreria?id=' . Input::get('id'), 'etiqueta' => 'TesorerÃƒÂ­a'],
            ['url' => 'NO', 'etiqueta' => 'Informes y listados'],
            ['url' => 'NO', 'etiqueta' => 'Flujo de efectivo']
        ];

        return view('tesoreria.flujo_de_efectivo', compact('miga_pan', 'terceros'));
    }

    /**
     * 
     */
    public function ajax_flujo_de_efectivo(Request $request)
    {
        $fecha_desde = $request->fecha_desde;
        $fecha_hasta = $request->fecha_hasta;

        $flujo_efectivo_tipo_reporte = $request->flujo_efectivo_tipo_reporte;

        if ( $flujo_efectivo_tipo_reporte == 'columnario')
        {
            $data_array = (new ReportsServices())->build_array( $request->all() );

            $rows = count( $data_array );

            $columns = count( $data_array[0] );

            $vista = View::make('tesoreria.reportes.flujo_efectivo_columnario', compact( 'data_array', 'rows', 'columns') )->render();

            Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

            return $vista;            
        }

        //dd('stop');

        $saldo_inicial = 0;

        if( $request->incluir_saldo_anterior )
        {
            $saldo_inicial = TesoMovimiento::get_suma_movimientos_menor_a_la_fecha($fecha_desde);
        }

        $movimiento_entradas = TesoMovimiento::movimiento_por_tipo_motivo('entrada', $fecha_desde, $fecha_hasta)->toArray();
        
        $movimiento_salidas = TesoMovimiento::movimiento_por_tipo_motivo('salida', $fecha_desde, $fecha_hasta)->toArray();

        // 
        $valor_movimiento = 0;
        $this->j = 0;
        $i = 0;

        /*
            Se debe cambiar la $tabla2 por una vista que ya estÃƒÂ¡ creada, solo falta terminarla
            View::make('tesoreria.incluir.flujo_efectivo_tabla', compact( variables requeridas por la vista))
        */
        $tabla2 = '<h3> Flujo de efectivo </h3><hr><table class="table table-striped tabla_registros" style="margin-top: -4px;">
                        <thead>
                            <tr>
                                <th>
                                   &nbsp;
                                </th>
                                <th>
                                   Motivo
                                </th>
                                <th>
                                   Valor Movimiento
                                </th>
                                <th>
                                   Saldo
                                </th>
                            </tr>
                        </thead>
                        <tbody>';

        $tabla2 .= '<tr  class="fila-' . $this->j . '" >
                            <td>
                            </td>
                            <td>
                            </td>
                            <td>
                            </td>
                            <td>
                               ' . number_format($saldo_inicial, 0, ',', '.') . '
                            </td>
                        </tr>';

        $this->saldo = $saldo_inicial;

        $tabla2 .= $this->seccion_tabla_movimiento('ENTRADAS', $movimiento_entradas, $saldo_inicial);

        $gran_total = $this->total_valor_movimiento;

        $tabla2 .= $this->seccion_tabla_movimiento('SALIDAS', $movimiento_salidas, $this->saldo);

        $gran_total += $this->total_valor_movimiento;

        $tabla2 .= '<tr  class="fila-' . $this->j . '" >
                            <td colspan="2">
                               <b>FLUJO NETO</b>
                            </td>
                            <td>
                               ' . number_format($gran_total, 0, ',', '.') . '
                            </td>
                            <td>
                               ' . number_format($this->saldo, 0, ',', '.') . '
                            </td>
                        </tr>';
        $tabla2 .= '</tbody></table>';

        return $tabla2;
    }

    function seccion_tabla_movimiento($etiqueta, $movimiento, $saldo_inicial)
    {
        $seccion = '';
        $this->j++;
        $this->total_valor_movimiento = 0;
        //$saldo = 0;
        for ($i = 0; $i < count($movimiento); $i++) {

            $valor_movimiento = $movimiento[$i]['valor_movimiento'];

            $this->saldo = $saldo_inicial + $valor_movimiento;

            $seccion .= '<tr class="fila-' . $this->j . '" >';

            if ($i == 0) {
                $seccion .= '<td rowspan="' . count($movimiento) . '">
                                ' . $etiqueta . '
                            </td>';
            }

            $seccion .= '<td>
                           ' . $movimiento[$i]['motivo'] . '
                        </td>
                        <td>
                           ' . number_format($valor_movimiento, 0, ',', '.') . '
                        </td>
                        <td>
                           ' . number_format($this->saldo, 0, ',', '.') . '
                        </td>
                    </tr>';

            $saldo_inicial = $this->saldo;
            $this->j++;
            if ($this->j == 3) {
                $this->j = 1;
            }
            $this->total_valor_movimiento += $valor_movimiento;
        }

        $seccion .= '<tr  class="fila-' . $this->j . '" >
                            <td colspan="2">
                               &nbsp;
                            </td>
                            <td>
                               <b>' . number_format($this->total_valor_movimiento, 0, ',', '.') . '</b>
                            </td>
                            <td>
                               ' . number_format($this->saldo, 0, ',', '.') . '
                            </td>
                        </tr>';

        return $seccion;
    }

    //   GET CAJAS
    public function get_cajas($empresa_id)
    {
        $registros = TesoCaja::where('core_empresa_id', $empresa_id)->get();
        foreach ($registros as $fila) {
            $vec_m[$fila->id] = $fila->descripcion;
        }
        return $vec_m;
    }

    //   GET CUENTAS BANCARIAS
    public function get_cuentas_bancarias($empresa_id)
    {
        $registros = TesoCuentaBancaria::where('core_empresa_id', $empresa_id)->get();
        foreach ($registros as $fila) {
            $vec_m[$fila->id] = $fila->descripcion;
        }
        return $vec_m;
    }

    //   GET MOTIVOS DE TESORERIA
    public function ajax_get_motivos($tipo_motivo)
    {
        $registros = TesoMotivo::where('teso_tipo_motivo', $tipo_motivo)
            ->where('estado', 'Activo')
            ->where('core_empresa_id', Auth::user()->empresa_id)
            ->get();
        $opciones = '';
        foreach ($registros as $campo) {
            $opciones .= '<option value="' . $campo->id . '">' . $campo->descripcion . '</option>';
        }
        return $opciones;
    }

    // AUMENTAR EL CONSECUTIVO Y OBTENERLO AUMENTADO
    public function get_consecutivo($core_empresa_id, $core_tipo_doc_app_id)
    {
        $consecutivo = TipoDocApp::reservar_consecutivo($core_empresa_id, $core_tipo_doc_app_id);

        return $consecutivo;
    }

    /*
        FORM: reporte_cartera_por_curso
    */
    public function reporte_cartera_por_curso()
    {
        $app = Aplicacion::find(Input::get('id'));

        $colegio = Colegio::where('empresa_id', Auth::user()->empresa_id)->get();
        $colegio = $colegio[0];

        $todos_los_cursos = Curso::where('estado', 'Activo')->where('id_colegio', $colegio->id)->OrderBy('id')->get();

        $cursos[''] = 'Todos los cursos';
        foreach ($todos_los_cursos as $fila) {
            $cursos[$fila->id] = $fila->descripcion;
        }

        $tipos_reportes = ['Resumen de recaudos', 'Cartera Vencida'];

        $miga_pan = [
            ['url' => $app->app . '?id=' . Input::get('id'), 'etiqueta' => $app->descripcion],
            ['url' => 'NO', 'etiqueta' => 'Informes y listados'],
            ['url' => 'NO', 'etiqueta' => 'Cartera por curso']
        ];

        return view('tesoreria.reporte_cartera_por_curso', compact('miga_pan', 'cursos', 'colegio', 'tipos_reportes'));
    }

    /**
     * ajax_reporte_cartera_por_curso
     *
     */
    public function ajax_reporte_cartera_por_curso(Request $request)
    {
        $periodo_lectivo_id = null;
        if ((int)$request->periodo_lectivo_id != 0) {
            $periodo_lectivo_id = (int)$request->periodo_lectivo_id;
        }

        
        $vista = $this->generar_reporte_cartera_por_curso($request->colegio_id, $request->curso_id, $request->tipo_reporte, $periodo_lectivo_id) . '
        <div style="font-size: 11px; text-align: right; width: 100%;">
            Generado:  ' . date('Y-m-d, h:m:s') . '
        </div>';

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);


        return $vista;
    }

    /**
     * ajax_reporte_cartera_por_curso
     *
     */
    public function teso_pdf_reporte_cartera_por_curso()
    {
        $tabla = $this->generar_reporte_cartera_por_curso(Input::get('colegio_id'), Input::get('curso_id'), Input::get('tipo_reporte'), Input::get('periodo_lectivo_id'));

        $vista = '<html>
                    <head>
                        <title>Reporte cartera por Curso</title>
                        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
                        <style>
                            @page { margin: 1cm; }
                            table {
                                width:100%;
                                border: 1px solid;
                                border-collapse: collapse;
                                font-size: 12px;
                            }
                            table td {
                                border: 1px solid;
                                border-collapse: collapse;
                            }
                        </style>    
                    </head>
                    <body>
                    <br/>
                    ' . $tabla . '
                    <div style="font-size: 11px; text-align: right; width: 100%;">
                        Generado:  ' . date('Y-m-d, h:m:s') . '
                    </div>
                    </body>
                </html>';

        $tam_hoja = 'folio';
        $orientacion = 'landscape';
        $pdf = App::make('dompdf.wrapper');
        $pdf->loadHTML($vista)->setPaper($tam_hoja, $orientacion);

        return $pdf->download('reporte_cartera_por_curso.pdf');

        //echo $vista;

    }

    /**
     * generar_reporte_cartera_por_curso
     *
     */
    public function generar_reporte_cartera_por_curso($colegio_id, $curso_id, $tipo_reporte, $periodo_lectivo_id)
    {
        $this->actualizar_estado_cartera();

        $curso_id = trim((string)$curso_id);
        $curso_id_para_consulta = $curso_id == '' ? null : $curso_id;
        if (empty($colegio_id)) {
            $colegio = Colegio::where('empresa_id', Auth::user()->empresa_id)->get()->first();
            $colegio_id = is_null($colegio) ? null : $colegio->id;
        }

        $concepto_matricula_id = config('matriculas.inv_producto_id_default_matricula');
        $concepto_pension_id = config('matriculas.inv_producto_id_default_pension');

        $errores_config = [];

        if ( empty($concepto_matricula_id) )
        {
            $errores_config[] = 'inv_producto_id_default_matricula';
        } else {
            if ( is_null( InvProducto::find($concepto_matricula_id) ) )
            {
                $errores_config[] = 'inv_producto_id_default_matricula (no existe producto ' . $concepto_matricula_id . ')';
            }
        }

        if ( empty($concepto_pension_id) )
        {
            $errores_config[] = 'inv_producto_id_default_pension';
        } else {
            if ( is_null( InvProducto::find($concepto_pension_id) ) )
            {
                $errores_config[] = 'inv_producto_id_default_pension (no existe producto ' . $concepto_pension_id . ')';
            }
        }

        if ( count($errores_config) > 0 )
        {
            return '<div class="alert alert-danger">' .
                    'Configuraci&oacute;n incompleta: <b>' . implode(', ', $errores_config) . '</b>.' .
                    ' Por favor config&uacute;relos en <b>Configuraciones &gt; Matr&iacute;culas</b>.' .
                '</div>';
        }

        $todas_las_matriculas_del_curso = Matricula::estudiantes_matriculados($curso_id_para_consulta, $periodo_lectivo_id, null);
        if (is_null($curso_id_para_consulta) && !empty($colegio_id)) {
            $todas_las_matriculas_del_curso = $todas_las_matriculas_del_curso->where('id_colegio', $colegio_id);
        }
        $todas_las_matriculas_del_curso = $todas_las_matriculas_del_curso->sortBy(function ($matricula) {
            return $matricula->curso_descripcion . ' ' . $matricula->nombre_completo;
        });

        $format_money = function ($valor) {
            return '$' . number_format($valor, 0, ',', '.');
        };

        switch ($tipo_reporte) {
            case '0':
                $titulo = 'Resumen de recaudos de matr&iacute;culas y pensiones';
                $lbl_total = 'Pagado/Cartera';
                break;
            case '1':
                $titulo = 'Cartera Vencida Mes a Mes';
                $lbl_total = 'Total';
                break;
            default:
                # code...
                break;
        }

        $curso = Curso::find($curso_id_para_consulta);
        if (is_null($curso)) {
            $curso = (object)['descripcion' => 'Todos los cursos'];
        }

        $filas = [];
        $fila = 1;
        $total_columna = array_fill(0, 11, 0);
        $total_columna_valor_cartera = array_fill(0, 11, 0);
        $total_columna_valor_pagado = array_fill(0, 11, 0);
        $total_valor_cartera = 0;
        $total_valor_pagado = 0;
        $reportes_cursos = [];

        $config_campo_visualizar_en_reporte_cartera = config('tesoreria.campo_visualizar_en_reporte_cartera');

        foreach ( $todas_las_matriculas_del_curso as $una_matricula ) 
        {
            $total_linea = 0;
            $total_cartera_linea = 0;
            $total_pagado_linea = 0;
            $total_columna_linea = array_fill(0, 11, 0);
            $total_columna_valor_cartera_linea = array_fill(0, 11, 0);
            $total_columna_valor_pagado_linea = array_fill(0, 11, 0);
            $num_columna = 0;
            $fila_data = [
                'num' => $fila,
                'estudiante' => '',
                'matricula' => '',
                'meses' => [],
                'total_linea' => ''
            ];

            $campo_visualizar_en_reporte_cartera = ' ('.$una_matricula->codigo .')';
            if ($config_campo_visualizar_en_reporte_cartera == 'anio_lectivo') {
                $campo_visualizar_en_reporte_cartera = ' ('.$una_matricula->periodo_lectivo->descripcion .')';
            }

            // Se obtiene la libreta Activa de ese estudiante para el anio de la matricula activa
            $libreta_pagos = TesoLibretasPago::where('estado','Activo')
                                                ->where('matricula_id', $una_matricula->matricula_id )
                                                ->get()
                                                ->first();

            // Se obtiene la cartera de ese estudiante para el aÃƒÂ±o de la matrÃƒÂ­ula activa
            if ( !is_null($libreta_pagos) )
            {
                // PRIMERAS DOS COLUMNAS DE LA TABLA
                $fila_data['estudiante'] = $una_matricula->nombre_completo . $campo_visualizar_en_reporte_cartera;

                //Matri­cula

                $cartera_matricula = TesoPlanPagosEstudiante::where('id_libreta', $libreta_pagos->id)
                                            ->where('inv_producto_id', $concepto_matricula_id)
                                            ->get();

                if ( count($cartera_matricula) > 0 ) 
                {
                    $linea_cartera = $cartera_matricula[0];
                    $valor_pagado_linea = $linea_cartera->valor_cartera - $linea_cartera->saldo_pendiente;
                    if ( $valor_pagado_linea < 0 ) { $valor_pagado_linea = 0; }
                    $total_valor_cartera += $linea_cartera->valor_cartera;
                    $total_valor_pagado += $valor_pagado_linea;
                    $total_pagado_linea += $valor_pagado_linea;
                    $total_columna_valor_cartera[$num_columna] += $linea_cartera->valor_cartera;
                    $total_columna_valor_pagado[$num_columna] += $valor_pagado_linea;
                    $total_columna_valor_cartera_linea[$num_columna] += $linea_cartera->valor_cartera;
                    $total_columna_valor_pagado_linea[$num_columna] += $valor_pagado_linea;
                    $total_cartera_linea += $linea_cartera->valor_cartera;

                    switch ($tipo_reporte) {
                        case '0': // Resumen de recaudos
                        	$saldo_pendiente = $linea_cartera->saldo_pendiente;
                            $subtabla = $this->get_tabla_anidada($linea_cartera->id, $saldo_pendiente, $linea_cartera->valor_cartera, $linea_cartera->concepto);
                            $total_linea += $valor_pagado_linea;

                            break;

                        case '1': // Cartera Vencida
                            if ( $linea_cartera->estado == 'Vencida')
                            {
                                $saldo_pendiente = $linea_cartera->saldo_pendiente;
                                $total_linea+=$saldo_pendiente;
                            }else{
                                $saldo_pendiente = 0;
                            }

                            $subtabla = $format_money($saldo_pendiente);
                            break;

                        default:
                            # code...
                            break;
                    }

                    if ( $subtabla == '$0') {
                                   $subtabla = '';
                               }

                    $fila_data['matricula'] = $subtabla;
                    $total_columna[$num_columna] += $saldo_pendiente;
                    $total_columna_linea[$num_columna] += $saldo_pendiente;
                }
                $num_columna++;

                //Pension
                $cartera_pension = TesoPlanPagosEstudiante::where('id_libreta',$libreta_pagos->id)
                                                            ->where('inv_producto_id', $concepto_pension_id)
                                                            ->orderBy('fecha_vencimiento','ASC')
                                                            ->get();

                for ($i=2; $i < 12; $i++)
                {
                    $mes_columna = str_repeat(0, 2-strlen($i) ).$i;
                    $saldo_pendiente_mes = 0;
                    $valor_cartera_mes = 0;
                    $valor_pagado_mes = 0;
                    $subtablas_mes = [];

                    foreach ( $cartera_pension as $linea_cartera )
                    {
                        $mes_libreta =explode("-", $linea_cartera->fecha_vencimiento)[1];

                        if ( $mes_columna == $mes_libreta ) 
                        {
                            $valor_pagado_linea = $linea_cartera->valor_cartera - $linea_cartera->saldo_pendiente;
                            if ( $valor_pagado_linea < 0 ) { $valor_pagado_linea = 0; }
                            $total_valor_cartera += $linea_cartera->valor_cartera;
                            $total_valor_pagado += $valor_pagado_linea;
                            $total_pagado_linea += $valor_pagado_linea;
                            $total_cartera_linea += $linea_cartera->valor_cartera;
                            $valor_cartera_mes += $linea_cartera->valor_cartera;
                            $valor_pagado_mes += $valor_pagado_linea;

                            switch ($tipo_reporte) {
                                case '0':
                                	$saldo_pendiente = $linea_cartera->saldo_pendiente;
                                    $total_linea += $valor_pagado_linea;
                                    $subtablas_mes[] = $this->get_tabla_anidada($linea_cartera->id, $saldo_pendiente, $linea_cartera->valor_cartera, $linea_cartera->concepto);

                                    break;

                                case '1':
                                    if ( $linea_cartera->estado == 'Vencida')
                                    {
                                        $saldo_pendiente = $linea_cartera->saldo_pendiente;
                                        $total_linea+=$saldo_pendiente;
                                    }else{
                                        $saldo_pendiente = 0;
                                    }
                                    break;

                                default:
                                    # code...
                                    break;
                            }

                            $saldo_pendiente_mes += $saldo_pendiente;
                        }
                    }

                    $subtabla = '';
                    if ($valor_cartera_mes > 0 || $saldo_pendiente_mes > 0)
                    {
                        switch ($tipo_reporte) {
                            case '0':
                                $subtabla = implode('<br/>', $subtablas_mes);
                                break;
                            case '1':
                                $subtabla = $format_money($saldo_pendiente_mes);
                                break;
                        }

                        if ( $subtabla == '$0') {
                            $subtabla = '';
                        }
                    }

                    $fila_data['meses'][] = $subtabla;
                    $total_columna_valor_cartera[$num_columna] += $valor_cartera_mes;
                    $total_columna_valor_pagado[$num_columna] += $valor_pagado_mes;
                    $total_columna[$num_columna] += $saldo_pendiente_mes;
                    $total_columna_valor_cartera_linea[$num_columna] += $valor_cartera_mes;
                    $total_columna_valor_pagado_linea[$num_columna] += $valor_pagado_mes;
                    $total_columna_linea[$num_columna] += $saldo_pendiente_mes;
                    $num_columna++;
                }


                if ( $total_linea == 0)
                {
                    $total_linea = '';
                }else{
                    if ($tipo_reporte == '0') {
                        $total_linea = $format_money($total_linea) . ' / ' . $format_money($total_cartera_linea);
                    } else {
                        $total_linea = $format_money($total_linea);
                    }
                }

                $fila_data['total_linea'] = $total_linea;
                $filas[] = $fila_data;
                $curso_key = empty($una_matricula->curso_id) ? 'sin_curso' : $una_matricula->curso_id;
                if (!isset($reportes_cursos[$curso_key])) {
                    $reportes_cursos[$curso_key] = [
                        'curso' => (object)['descripcion' => empty($una_matricula->curso_descripcion) ? 'Sin curso' : $una_matricula->curso_descripcion],
                        'filas' => [],
                        'total_columna' => array_fill(0, 11, 0),
                        'total_columna_valor_cartera' => array_fill(0, 11, 0),
                        'total_columna_valor_pagado' => array_fill(0, 11, 0),
                        'gran_total' => 0,
                        'total_valor_cartera' => 0,
                        'total_valor_pagado' => 0
                    ];
                }

                $fila_data['num'] = count($reportes_cursos[$curso_key]['filas']) + 1;
                $reportes_cursos[$curso_key]['filas'][] = $fila_data;
                $reportes_cursos[$curso_key]['total_valor_cartera'] += $total_cartera_linea;
                $reportes_cursos[$curso_key]['total_valor_pagado'] += $total_pagado_linea;
                for ($i=0; $i < 11; $i++)
                {
                    $reportes_cursos[$curso_key]['total_columna'][$i] += $total_columna_linea[$i];
                    $reportes_cursos[$curso_key]['total_columna_valor_cartera'][$i] += $total_columna_valor_cartera_linea[$i];
                    $reportes_cursos[$curso_key]['total_columna_valor_pagado'][$i] += $total_columna_valor_pagado_linea[$i];
                    $reportes_cursos[$curso_key]['gran_total'] += $total_columna_linea[$i];
                }
                $fila++;

            }else{
                // Para Descomentar abajo, se debe validar que la matricula no sea de un aÃƒÂ±o lectivo anterior
                //$tabla.='<tr><td colspan="14">El estudiante no tiene libreta de pagos Activa.</td></tr>';
            }

        } // Fin foreach $todas_las_matriculas_del_curso

        $gran_total = 0;
        for ($i=0; $i < 11; $i++)
        {
            $gran_total += $total_columna[$i];
        }

        return View::make(
            'tesoreria.partials.reporte_cartera_por_curso_tabla',
            [
                'titulo' => $titulo,
                'lbl_total' => $lbl_total,
                'curso' => $curso,
                'filas' => $filas,
                'total_columna' => $total_columna,
                'total_columna_valor_cartera' => $total_columna_valor_cartera,
                'total_columna_valor_pagado' => $total_columna_valor_pagado,
                'reportes_cursos' => array_values($reportes_cursos),
                'gran_total' => $gran_total,
                'total_valor_cartera' => $total_valor_cartera,
                'total_valor_pagado' => $total_valor_pagado
            ]
        )->render();
    }
    public function get_tabla_anidada($id_cartera, $saldo_pendiente, $valor_cartera, $concepto)
    {
        // CREACION TABLA anidada
        // El primer concepto de la cartera es matrÃƒÂ­cula

        // --------------------
        // |  $valor_cartera  |
        // --------------------
        // |   B    |    C    |
        // --------------------
        // |   fecha_recaudo  |
        // --------------------
        $key_cartera = 0;

        $recaudos_libreta = TesoRecaudosLibreta::where('id_cartera',$id_cartera)
                ->where('concepto',$concepto->id)
                ->groupBy('id_cartera')
                ->select(DB::raw('sum(valor_recaudo) AS valor_recaudo'),'teso_medio_recaudo_id','fecha_recaudo')
                ->get();

        $valor_pagado = 0;

        // Si no pagÃ³
        $fecha_recaudo = ' - ';
        $color_b = '#FFFFFF';
        $color_c = '#FFFFFF';
        $color_f = '#FFFFFF';

        // se hizo recaudo para el concepto de la cartera del estudiante
        if ( count($recaudos_libreta) > 0 ) 
        {
            $medio_recaudo = TesoMedioRecaudo::find($recaudos_libreta[0]->teso_medio_recaudo_id);

            $fecha_recaudo = $recaudos_libreta[0]->fecha_recaudo;
            $meses_abrev = [1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun', 7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic'];
            $timestamp_recaudo = strtotime($fecha_recaudo);
            if ( $timestamp_recaudo !== false ) {
                $dia = date('j', $timestamp_recaudo);
                $mes_num = (int) date('n', $timestamp_recaudo);
                $mes_abrev = isset($meses_abrev[$mes_num]) ? $meses_abrev[$mes_num] : '';
                $fecha_recaudo = $dia . ' de ' . $mes_abrev . '.';
            }
            $valor_pagado = $recaudos_libreta[0]->valor_recaudo;

            // Si pago completo o no
            $color_f = '#F7CE13';
            if ( $saldo_pendiente == 0) 
            {
                $color_f = '#33FFC1';
            }

            if($medio_recaudo== null){
                //$medio_recaudo = TesoMedioRecaudo::find(1);
            }

            // Si pago en banco o en efectivo
            if ( $medio_recaudo->comportamiento == 'Tarjeta bancaria') 
            {
                $color_b = '#33FFC1';
                $color_c = '#FFFFFF';
            }else{
                $color_b = '#FFFFFF';
                $color_c = '#33FFC1';
            }

        }

        $subtabla = '<table style="border: 1px solid; border-collapse: collapse;">
                        <tr>
                            <td colspan="2" align="center" title="Pagado / Cartera" >$' . number_format($valor_pagado, 0, ',', '.') . ' / $' . number_format($valor_cartera, 0, ',', '.') . '</td>
                        </tr>
                        <tr>
                            <td style="background-color:' . $color_b . ';" align="center" title="Banco">B</td>
                            <td style="background-color:' . $color_c . ';" align="center" title="Caja">C</td>
                        </tr>
                        <tr>
                            <td colspan="2" style="background-color:' . $color_f . ';" align="center" title="Fecha último abono">' . $fecha_recaudo . '</td>
                        </tr>
                    </table>';

        return $subtabla;
    }

    public function get_saldo_pendiente($id_cartera, $saldo_pendiente, $valor_cartera, $concepto)
    {
        return number_format( TesoRecaudosLibreta::where('id_cartera',$id_cartera)->where('concepto',$concepto)->sum('saldo_pendiente'), 0, ',', '.');
    }


    public function get_tabla_movimiento()
    {
        $creado_por = Input::get('creado_por');
        $fecha_desde = Input::get('fecha_desde');
        $fecha_hasta = Input::get('fecha_hasta');
        $pdv_id = (int)Input::get('pdv_id');
        $fecha_hora_apertura = $this->normalizarFechaHoraArqueo(Input::get('fecha_hora_apertura'));
        $fecha_hora_cierre = $this->normalizarFechaHoraArqueo(Input::get('fecha_hora_cierre'));
        $turno_operativo_id = (int)Input::get('turno_operativo_id');

        if ($turno_operativo_id > 0) {
            $turnoValido = TurnoOperativo::where('id', $turno_operativo_id)
                ->where('core_empresa_id', Auth::user()->empresa_id)
                ->where('contexto_tipo', 'pdv')
                ->where('contexto_id', $pdv_id)
                ->exists();
            if (!$turnoValido) {
                return response()->json(array('message' => 'El turno operativo no corresponde a la empresa y PDV consultados.'), 422);
            }
        }

        if ( !TesoMovimiento::usarMovimientosTesoreriaPorHora() ) {
            $fecha_hora_apertura = null;
            $fecha_hora_cierre = null;
        }

        if ( !TesoMovimiento::usuario_tiene_restriccion_movimientos() && $pdv_id == 0 ) {
            $creado_por = null;
        }

        if ( empty($creado_por) && TesoMovimiento::usuario_tiene_restriccion_movimientos() ) {
            $creado_por = Auth::user()->email;
        }

        // Nunca aplicar a una fecha histórica el turno que quedó cargado al abrir la pantalla.
        if (TesoMovimiento::usarMovimientosTesoreriaPorHora() && $pdv_id > 0 && $fecha_desde == $fecha_hasta) {
            $pdv = Pdv::where('id', $pdv_id)
                ->where('core_empresa_id', Auth::user()->empresa_id)
                ->first();

            try {
                $range = is_null($pdv)
                    ? null
                    : (new CashRegisterShiftService())->normalizeEditableRange(
                        $fecha_desde,
                        $fecha_hora_apertura,
                        $fecha_hora_cierre
                    );
            } catch (\UnexpectedValueException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            if (is_null($range)) {
                $fecha_hora_apertura = null;
                $fecha_hora_cierre = null;
            } else {
                $fecha_hora_apertura = $range['opening_at'];
                $fecha_hora_cierre = $range['closing_at'];
                $fecha_desde = substr($fecha_hora_apertura, 0, 10);
                if ($fecha_hora_cierre != '') {
                    $fecha_hasta = substr($fecha_hora_cierre, 0, 10);
                }
            }
        }

        $movimiento = TesoMovimiento::movimiento_por_tipo_motivo(
            Input::get('movimiento'),
            $fecha_desde,
            $fecha_hasta,
            Input::get('teso_caja_id'),
            $creado_por,
            $pdv_id,
            $fecha_hora_apertura,
            $fecha_hora_cierre,
            $turno_operativo_id > 0 ? $turno_operativo_id : null
        )->toArray();

        $total_valor_movimiento = 0;
        foreach ($movimiento as $linea)
        {
            $total_valor_movimiento += $linea['valor_movimiento'];
        }
        return [View::make('tesoreria.incluir.tabla_movimiento_por_motivo', compact('movimiento'))->render(), $total_valor_movimiento,$movimiento];
    }

    private function normalizarFechaHoraArqueo($fecha_hora)
    {
        if (is_null($fecha_hora)) {
            return null;
        }

        $fecha_hora = trim(str_replace('T', ' ', $fecha_hora));

        if ($fecha_hora == '' || substr($fecha_hora, 0, 10) == '0000-00-00') {
            return null;
        }

        return $fecha_hora;
    }

    /*
    Reporte saldo de cuentas de bancos
    */
    public static function reporte_cuentas( $fecha_corte )
    {
        $cuentas = self::get_cuentas_permitidas();

        $response = [
            'total' => 0,
            'data' => null
        ];
        $total = 0;
        if (count($cuentas) > 0) {
            foreach ($cuentas as $c) {
                $saldo = 0;
                $movs = TesoMovimiento::where('teso_cuenta_bancaria_id', $c->id)->where('fecha', '<=', $fecha_corte)->get();
                if (count($movs) > 0) {
                    foreach ($movs as $m) {
                        $saldo = $saldo + $m->valor_movimiento;
                    }
                }

                if (round($saldo,0) == 0 && $c->estado == 'Inactivo') {
                    continue;
                }

                $response['data'][] = [
                    'cuenta' => TesoEntidadFinanciera::find($c->entidad_financiera_id)->descripcion . " - " . $c->tipo_cuenta . " - Nro. " . $c->descripcion,
                    'saldo' => $saldo
                ];
                $total = $total + $saldo;
            }
            $response['total'] = $total;
        }
        return $response;
    }


    public static function get_cuentas_permitidas()
    {
        $cuentas = [];
        $user = Auth::user();
        if( $user->hasRole('Agencia') )
        {
            $acl = Acl::where([
                            ['modelo_recurso_id','=',33],
                            ['user_id','=',Auth::user()->id] ,
                            ['permiso_concedido','=',1] 
                        ] )
                    ->get()->first();

            if (!is_null($acl))
            {
                $cuentas = TesoCuentaBancaria::leftJoin('contab_cuentas', 'contab_cuentas.id', '=', 'teso_cuentas_bancarias.contab_cuenta_id')
                                    ->where('teso_cuentas_bancarias.id',$acl->recurso_id)
                                    ->select(
                                        'teso_cuentas_bancarias.id',
                                        'teso_cuentas_bancarias.descripcion',
                                        'teso_cuentas_bancarias.tipo_cuenta',
                                        'teso_cuentas_bancarias.entidad_financiera_id',
                                        'teso_cuentas_bancarias.estado'
                                        )
                                    ->orderBy('teso_cuentas_bancarias.tipo_cuenta')
                                    ->get();
            }
            
        }else{
            $cuentas = TesoCuentaBancaria::leftJoin('contab_cuentas', 'contab_cuentas.id', '=', 'teso_cuentas_bancarias.contab_cuenta_id')
                                    ->select(
                                        'teso_cuentas_bancarias.id',
                                        'teso_cuentas_bancarias.descripcion',
                                        'teso_cuentas_bancarias.tipo_cuenta',
                                        'teso_cuentas_bancarias.entidad_financiera_id',
                                        'teso_cuentas_bancarias.estado'
                                        )
                                    ->orderBy('teso_cuentas_bancarias.tipo_cuenta')
                                    ->get();
        }

        return $cuentas;
    }

    /*
    Reporte saldos de cajas
    */
    public static function reporte_cajas( $fecha_corte )
    {
        $cajas = self::get_cajas_permitidas();
        
        $response = [
            'total' => 0,
            'data' => null
        ];
        $total = 0;
        if (count($cajas) > 0) {
            foreach ($cajas as $c) {
                $saldo = 0;
                $movs = TesoMovimiento::where('teso_caja_id', $c->id)->where('fecha', '<=', $fecha_corte)->get();
                if (count($movs) > 0) {
                    foreach ($movs as $m) {
                        $saldo = $saldo + $m->valor_movimiento;
                    }
                }
                
                if (round($saldo,0) == 0 && $c->estado == 'Inactivo') {
                    continue;
                }

                $response['data'][] = [
                    'caja' => $c->descripcion,
                    'saldo' => $saldo
                ];
                $total = $total + $saldo;
            }
            $response['total'] = $total;
        }
        return $response;
    }

    public static function get_cajas_permitidas()
    {
        $cajas = [];
        $user = Auth::user();
        if( $user->hasRole('Agencia') )
        {
            $acl = Acl::where([
                            ['modelo_recurso_id','=',45],
                            ['user_id','=',Auth::user()->id] ,
                            ['permiso_concedido','=',1] 
                        ] )
                    ->get()->first();

            if (!is_null($acl))
            {
                $cajas = TesoCaja::where('id',$acl->recurso_id)->get();
            }
            
        }else{
            $cajas = TesoCaja::all();
        }

        return $cajas;
    }


    public function teso_movimiento_caja_bancos(Request $request)
    {
        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;
        $hora_desde = TesoMovimiento::normalizarHora($request->hora_desde);
        $hora_hasta = TesoMovimiento::normalizarHora($request->hora_hasta, true);

        if (!empty($request->hora_desde) && is_null($hora_desde)) {
            return '<div class="alert alert-danger">La Hora desde no tiene un formato válido.</div>';
        }

        if (!empty($request->hora_hasta) && is_null($hora_hasta)) {
            return '<div class="alert alert-danger">La Hora hasta no tiene un formato válido.</div>';
        }

        if ($fecha_desde == $fecha_hasta && !is_null($hora_desde) && !is_null($hora_hasta) && $hora_desde > $hora_hasta) {
            return '<div class="alert alert-danger">La Hora desde no puede ser posterior a la Hora hasta para una misma fecha.</div>';
        }

        $teso_caja_id = $this->get_numeric_id_from_select($request->teso_caja_id);
        $teso_cuenta_bancaria_id = $this->get_numeric_id_from_select($request->teso_cuenta_bancaria_id);
        $pdv_id = $this->get_numeric_id_from_select($request->pdv_id);
        $teso_motivo_id = (int)$request->teso_motivo_id;
        $core_tercero_id = (int)$request->core_tercero_id;
        $user_id = (int)$request->user_id;

        if ( $teso_caja_id != 0 && $teso_cuenta_bancaria_id != 0 )
        {
            return '<div class="alert alert-danger">Debe seleccionar solo una Caja o una Cuenta bancaria.</div>';
        }

        $teso_medio_recaudo_id = $request->teso_medio_recaudo_id;
        $teso_medio_recaudo_comportamiento = '';
        if ( !empty($teso_medio_recaudo_id) )
        {
            $vec = explode('-', $teso_medio_recaudo_id);
            $teso_medio_recaudo_id = (int)$vec[0];
            if ( count($vec) > 1 ) {
                unset($vec[0]);
                $teso_medio_recaudo_comportamiento = trim( implode('-', $vec) );
            }
            if ( $teso_medio_recaudo_comportamiento == '' && $teso_medio_recaudo_id != 0 ) {
                $medio_recaudo = TesoMedioRecaudo::find($teso_medio_recaudo_id);
                if ( !is_null($medio_recaudo) ) {
                    $teso_medio_recaudo_comportamiento = (string)$medio_recaudo->comportamiento;
                }
            }
        }else{
            $teso_medio_recaudo_id = 0;
        }
        
        $array_wheres = $this->preparar_wheres( $teso_caja_id, $teso_cuenta_bancaria_id, $teso_motivo_id, $core_tercero_id, null, $teso_medio_recaudo_id, $teso_medio_recaudo_comportamiento );
        $array_wheres_saldo = $this->preparar_wheres_saldo_inicial( $teso_caja_id, $teso_cuenta_bancaria_id, $teso_medio_recaudo_id, $teso_medio_recaudo_comportamiento );

        if ( (int)$request->debug_trace === 1 ) {
            $qSaldo = TesoMovimiento::query()->where($array_wheres_saldo);
            $qDetalle = TesoMovimiento::query()->where($array_wheres);

            TesoMovimiento::aplicarFiltroAntesDeFechaHora($qSaldo, $fecha_desde, $hora_desde);
            TesoMovimiento::aplicarFiltroEntreFechasHoras($qDetalle, $fecha_desde, $fecha_hasta, $hora_desde, $hora_hasta);

            TesoMovimiento::aplicarFiltroPdv($qSaldo, $pdv_id, $teso_caja_id, $teso_cuenta_bancaria_id);
            TesoMovimiento::aplicarFiltroPdv($qDetalle, $pdv_id, $teso_caja_id, $teso_cuenta_bancaria_id);

            if ( (int)$user_id != 0 ) {
                $userFiltro = TesoMovimiento::obtenerUsuarioFiltro((int)$user_id, Auth::user()->empresa_id);
                if ( !is_null($userFiltro) ) {
                    $qSaldo = TesoMovimiento::aplicarFiltroCreadoPorUsuarioSeleccionado($qSaldo, $userFiltro, 'teso_movimientos.creado_por');
                    $qDetalle = TesoMovimiento::aplicarFiltroCreadoPorUsuarioSeleccionado($qDetalle, $userFiltro, 'teso_movimientos.creado_por');
                }
            } elseif ( TesoMovimiento::usuario_tiene_restriccion_movimientos() ) {
                $qSaldo->where('teso_movimientos.creado_por', Auth::user()->email);
                $qDetalle->where('teso_movimientos.creado_por', Auth::user()->email);
            }

            dd([
                'fecha_desde' => $fecha_desde,
                'fecha_hasta' => $fecha_hasta,
                'hora_desde' => $hora_desde,
                'hora_hasta' => $hora_hasta,
                'teso_caja_id' => $teso_caja_id,
                'teso_cuenta_bancaria_id' => $teso_cuenta_bancaria_id,
                'pdv_id' => $pdv_id,
                'teso_medio_recaudo_id' => $teso_medio_recaudo_id,
                'teso_medio_recaudo_comportamiento' => $teso_medio_recaudo_comportamiento,
                'teso_motivo_id' => $teso_motivo_id,
                'core_tercero_id' => $core_tercero_id,
                'user_id' => $user_id,
                'usuario_logueado_email' => Auth::user()->email,
                'usuario_tiene_restriccion_movimientos' => TesoMovimiento::usuario_tiene_restriccion_movimientos(),
                'array_wheres_saldo' => $array_wheres_saldo,
                'array_wheres_detalle' => $array_wheres,
                'sql_saldo' => $qSaldo->toSql(),
                'bindings_saldo' => $qSaldo->getBindings(),
                'count_saldo_registros' => (clone $qSaldo)->count(),
                'sum_saldo' => (clone $qSaldo)->sum('teso_movimientos.valor_movimiento'),
                'cajas_en_saldo' => (clone $qSaldo)->select('teso_movimientos.teso_caja_id')->distinct()->pluck('teso_movimientos.teso_caja_id')->toArray(),
                'cuentas_en_saldo' => (clone $qSaldo)->select('teso_movimientos.teso_cuenta_bancaria_id')->distinct()->pluck('teso_movimientos.teso_cuenta_bancaria_id')->toArray(),
                'sql_detalle' => $qDetalle->toSql(),
                'bindings_detalle' => $qDetalle->getBindings(),
                'count_detalle_registros' => (clone $qDetalle)->count()
            ]);
        }
        
        $caja = TesoCaja::find( $teso_caja_id );
        $cuenta_bancaria = TesoCuentaBancaria::find( $teso_cuenta_bancaria_id );
        $pdv = Pdv::find( $pdv_id );
        $motivo = TesoMotivo::find( $teso_motivo_id );
        $tercero = Tercero::find( $core_tercero_id );
        $medio_recaudo = TesoMedioRecaudo::find( $teso_medio_recaudo_id );
        $usuario_filtro = User::find( $user_id );
        $empresa = Auth::user()->empresa;

        $saldo_inicial = TesoMovimiento::get_saldo_inicial2( $fecha_desde, $array_wheres_saldo, 0, $pdv_id, $teso_caja_id, $teso_cuenta_bancaria_id, $hora_desde );

        $movimiento = TesoMovimiento::get_movimiento2( $fecha_desde, $fecha_hasta, $array_wheres, $user_id, $pdv_id, $teso_caja_id, $teso_cuenta_bancaria_id, $hora_desde, $hora_hasta );

        $usuario_tiene_restriccion_movimientos = TesoMovimiento::usuario_tiene_restriccion_movimientos();
        
        $vista = View::make( 'tesoreria.reportes.movimiento_caja_bancos', compact( 'fecha_desde', 'fecha_hasta', 'hora_desde', 'hora_hasta', 'saldo_inicial', 'movimiento','caja', 'cuenta_bancaria', 'pdv', 'motivo', 'tercero', 'medio_recaudo', 'usuario_filtro', 'empresa', 'usuario_tiene_restriccion_movimientos') )->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }

    public function preparar_wheres( $teso_caja_id, $teso_cuenta_bancaria_id, $teso_motivo_id, $core_tercero_id, $tipo_movimiento, $teso_medio_recaudo_id = 0, $teso_medio_recaudo_comportamiento = '' )
    {
        $array_wheres = [
            ['teso_movimientos.id', '>', 0],
            ['teso_movimientos.core_empresa_id', '=', Auth::user()->empresa_id]
        ];
        
        if ( $tipo_movimiento != null ) 
        {
            $array_wheres[] = ['teso_motivos.movimiento', '=', $tipo_movimiento];
        }
        
        if ( $teso_caja_id != 0 ) 
        {
            $array_wheres[] = ['teso_movimientos.teso_caja_id', '=', (int) $teso_caja_id];
        }
        
        if ( $teso_cuenta_bancaria_id != 0 ) 
        {
            $array_wheres[] = ['teso_movimientos.teso_cuenta_bancaria_id', '=', (int) $teso_cuenta_bancaria_id];
        }
        
        if ( $teso_motivo_id != 0 ) 
        {
            $array_wheres[] = ['teso_movimientos.teso_motivo_id', '=', (int) $teso_motivo_id];
        }
        
        if ( $core_tercero_id != 0 ) 
        {
            $array_wheres[] = ['teso_movimientos.core_tercero_id', '=', (int) $core_tercero_id];
        }

        if ( (int)$teso_medio_recaudo_id != 0 )
        {
            $array_wheres[] = ['teso_movimientos.teso_medio_recaudo_id', '=', (int)$teso_medio_recaudo_id];

            if ( $teso_medio_recaudo_comportamiento == 'Efectivo' ) {
                $array_wheres[] = ['teso_movimientos.teso_caja_id', '>', 0];
            }

            if ( $teso_medio_recaudo_comportamiento == 'Tarjeta bancaria' ) {
                $array_wheres[] = ['teso_movimientos.teso_cuenta_bancaria_id', '>', 0];
            }
        }

        return $array_wheres;
    }

    public function preparar_wheres_saldo_inicial( $teso_caja_id, $teso_cuenta_bancaria_id, $teso_medio_recaudo_id = 0, $teso_medio_recaudo_comportamiento = '' )
    {
        $array_wheres = [
            ['teso_movimientos.id', '>', 0],
            ['teso_movimientos.core_empresa_id', '=', Auth::user()->empresa_id]
        ];

        if ( $teso_caja_id != 0 )
        {
            $array_wheres[] = ['teso_movimientos.teso_caja_id', '=', (int)$teso_caja_id];
        }

        if ( $teso_cuenta_bancaria_id != 0 )
        {
            $array_wheres[] = ['teso_movimientos.teso_cuenta_bancaria_id', '=', (int)$teso_cuenta_bancaria_id];
        }

        if ( (int)$teso_medio_recaudo_id != 0 && (int)$teso_caja_id == 0 && (int)$teso_cuenta_bancaria_id == 0 )
        {
            $array_wheres[] = ['teso_movimientos.teso_medio_recaudo_id', '=', (int)$teso_medio_recaudo_id];

            if ( $teso_medio_recaudo_comportamiento == 'Efectivo' ) {
                $array_wheres[] = ['teso_movimientos.teso_caja_id', '>', 0];
            }

            if ( $teso_medio_recaudo_comportamiento == 'Tarjeta bancaria' ) {
                $array_wheres[] = ['teso_movimientos.teso_cuenta_bancaria_id', '>', 0];
            }
        }

        return $array_wheres;
    }

    public function get_numeric_id_from_select( $value )
    {
        if ( is_null($value) || $value === '' ) {
            return 0;
        }

        if ( is_numeric($value) ) {
            return (int)$value;
        }

        $vec = explode('-', (string)$value);
        return (int)$vec[0];
    }

    public function teso_resumen_movimiento_caja_bancos(Request $request)
    {
        $fecha_desde = $request->fecha_desde;
        $fecha_hasta  = $request->fecha_hasta;

        $teso_caja_id = $this->get_numeric_id_from_select($request->teso_caja_id);
        $teso_cuenta_bancaria_id = $this->get_numeric_id_from_select($request->teso_cuenta_bancaria_id);
        $pdv_id = $this->get_numeric_id_from_select($request->pdv_id);

        $caja = TesoCaja::find( $teso_caja_id );
        $cuenta_bancaria = TesoCuentaBancaria::find( $teso_cuenta_bancaria_id );
        $pdv = Pdv::find( $pdv_id );

        $saldo_inicial = TesoMovimiento::get_saldo_inicial( $teso_caja_id, $teso_cuenta_bancaria_id, $fecha_desde, $pdv_id );

        $movimiento = TesoMovimiento::get_movimiento( $teso_caja_id, $teso_cuenta_bancaria_id, $fecha_desde, $fecha_hasta, null, $pdv_id );

        $ids_cajas = array_keys( $movimiento->groupBy('teso_caja_id')->toArray() );
        $ids_cuentas_bancarias = array_keys( $movimiento->groupBy('teso_cuenta_bancaria_id')->toArray() );

        $movimiento_entradas = TesoMovimiento::get_movimiento( $teso_caja_id, $teso_cuenta_bancaria_id, $fecha_desde, $fecha_hasta, 'entrada', $pdv_id );

        $movimiento_salidas = TesoMovimiento::get_movimiento( $teso_caja_id, $teso_cuenta_bancaria_id, $fecha_desde, $fecha_hasta, 'salida', $pdv_id );
        
        $vista = View::make( 'tesoreria.reportes.resumen_movimientos_cajas_bancos', compact( 'fecha_desde', 'fecha_hasta', 'saldo_inicial', 'movimiento_entradas', 'movimiento_salidas', 'caja', 'cuenta_bancaria', 'pdv', 'ids_cajas','ids_cuentas_bancarias') )->render();

        Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }

    public function teso_movimiento_caja_pdv( $fecha_desde, $fecha_hasta, $teso_caja_id )
    {
        $teso_cuenta_bancaria_id = 0;

        $caja = TesoCaja::find( $teso_caja_id );
        $mensaje = $caja->descripcion;

        $saldo_inicial = TesoMovimiento::get_saldo_inicial( $teso_caja_id, $teso_cuenta_bancaria_id, $fecha_desde );

        $movimiento = TesoMovimiento::get_movimiento( $teso_caja_id, $teso_cuenta_bancaria_id, $fecha_desde, $fecha_hasta );

        $vista = View::make('tesoreria.reportes.movimiento_caja_bancos', compact( 'fecha_desde', 'saldo_inicial', 'movimiento', 'mensaje'))->render();

        return $vista;
    }

    public function movimiento_con_fecha_distinta_a_su_creacion()
    {
        $fecha_desde = '2022-04-01' . ' 00:00:00';
        $fecha_hasta = '2022-04-25' . ' 23:59:00';

        $movimientos = TesoMovimiento::whereBetween( 'created_at', [$fecha_desde, $fecha_hasta] )->get();

        $arr_movin = [];
        foreach ($movimientos as $movimiento) {
            $created_at = explode(" ",$movimiento->created_at)[0];
            
            if($created_at != $movimiento->fecha)
            {
                $arr_movin[] = $movimiento;
            }
        }
        
        $vista = View::make( 'tesoreria.reportes.auditoria_movin_fecha_distinta_creacion', compact( 'fecha_desde', 'fecha_hasta', 'arr_movin') )->render();

        //Cache::forever('pdf_reporte_' . json_decode($request->reporte_instancia)->id, $vista);

        return $vista;
    }
}
