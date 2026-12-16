<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;

use App\Sistema\Reporte;
use App\Sistema\Aplicacion;
use App\Sistema\Services\ModeloService;
use App\VentasPos\Services\ReportsServices;
use App\Http\Controllers\Hotel\HotelReportController;
use App\Nomina\NomDocEncabezado;
use Illuminate\Support\Facades\Input;

class ReporteController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }


    public function vista_reporte()
    {
    	$app = Aplicacion::find(Input::get('id'));
    	$reporte = Reporte::find(Input::get('reporte_id'));

    	$accion = 'create';

    	// Se obtienen los campos asociados a ese reporte
        $lista_campos = $reporte->campos()->orderBy('orden')->get()->toArray();

        $modelo_service = new ModeloService();

        $lista_campos = $modelo_service->ajustar_valores_lista_campos( $lista_campos );
        $lista_campos = $this->mostrar_todos_los_documentos_nomina_en_reportes( $lista_campos );
        $lista_campos = $this->quitar_empleados_repetidos_listado_acumulados( $reporte, $lista_campos );
        
        $registro = 'NA';

        // Ajustar los valores según la acción
        $lista_campos = $modelo_service->ajustar_valores_lista_campos_segun_accion( $lista_campos, $registro, '', $accion );

        $lista_campos = $this->configurar_grupo_empleados_acumulados($reporte, $lista_campos);

        // Este formulario también se usa desde el catálogo dinámico de reportes.
        if (trim($reporte->url_form_action, '/') === 'contab_ajax_balance_comprobacion') {
            $lista_campos = $this->configurar_campos_balance_comprobacion($lista_campos);
        }

        $miga_pan = [
        				[ 'url' => $app->app.'?id='.Input::get('id')  ,'etiqueta' => $app->descripcion ],
        				[ 'url' => 'NO'  ,'etiqueta' => $reporte->descripcion ]
        			];

        return view( 'core.reportes.vista_reportes', compact( 'reporte','lista_campos','miga_pan') );
    }

    protected function configurar_grupo_empleados_acumulados(Reporte $reporte, array $campos)
    {
        if (trim($reporte->url_form_action, '/') !== 'nom_listado_acumulados') {
            return $campos;
        }
        // No depende de cambios en sys_campos; reemplaza cualquier definición previa.
        $campos = array_values(array_filter($campos, function ($campo) {
            return $campo['name'] !== 'grupo_empleado_id';
        }));
        $opciones = [''=>'Todos los grupos'];
        foreach (\App\Nomina\GrupoEmpleado::where('core_empresa_id', \Illuminate\Support\Facades\Auth::user()->empresa_id)
            ->orderBy('descripcion')->get(['id','descripcion']) as $grupo) {
            $opciones[$grupo->id] = $grupo->descripcion;
        }
        $campo = ['id'=>0,'name'=>'grupo_empleado_id','descripcion'=>'Grupo de empleados',
            'tipo'=>'select','requerido'=>0,'editable'=>1,'unico'=>0,'value'=>null,
            'opciones'=>$opciones,'atributos'=>['id'=>'grupo_empleado_id','class'=>'form-control']];
        $posicion = count($campos);
        foreach ($campos as $indice=>$existente) {
            if ($existente['name'] === 'nom_contrato_id') { $posicion = $indice; break; }
        }
        array_splice($campos, $posicion, 0, [$campo]);
        return $campos;
    }

    protected function configurar_campos_balance_comprobacion($lista_campos)
    {
        // Se reemplazan posibles definiciones antiguas para evitar controles duplicados.
        $lista_campos = array_values(array_filter($lista_campos, function ($campo) {
            return !in_array($campo['name'], [
                'contab_cuenta_grupo_id', 'contab_grupo_cuenta_id', 'agrupar_por_grupo'
            ]);
        }));
        return $lista_campos;
    }

    protected function mostrar_todos_los_documentos_nomina_en_reportes( $lista_campos )
    {
        foreach ( $lista_campos as $key => $campo ) {
            if ( !isset( $campo['name'] ) || $campo['name'] != 'nom_doc_encabezado_id' ) {
                continue;
            }

            $lista_campos[$key]['opciones'] = NomDocEncabezado::opciones_campo_select_reportes();
        }

        return $lista_campos;
    }

    protected function quitar_empleados_repetidos_listado_acumulados( Reporte $reporte, $lista_campos )
    {
        if ( (int)$reporte->id != 38 ) {
            return $lista_campos;
        }

        foreach ( $lista_campos as $key => $campo ) {
            if ( !isset( $campo['name'] ) || $campo['name'] != 'nom_contrato_id' ) {
                continue;
            }

            if ( !isset( $campo['opciones'] ) || !is_array( $campo['opciones'] ) ) {
                continue;
            }

            $lista_campos[$key]['opciones'] = $this->quitar_opciones_repetidas_por_etiqueta( $campo['opciones'] );
        }

        return $lista_campos;
    }

    protected function quitar_opciones_repetidas_por_etiqueta( $opciones )
    {
        $opciones_unicas = [];
        $etiquetas_agregadas = [];

        foreach ( $opciones as $valor => $etiqueta ) {
            if ( $valor === '' || $valor === null ) {
                $opciones_unicas[$valor] = $etiqueta;
                continue;
            }

            $llave_etiqueta = trim( (string)$etiqueta );

            if ( isset( $etiquetas_agregadas[$llave_etiqueta] ) ) {
                continue;
            }

            $etiquetas_agregadas[$llave_etiqueta] = true;
            $opciones_unicas[$valor] = $etiqueta;
        }

        return $opciones_unicas;
    }

    /**
     * 
     */
    public function print_reporte()
    {
        $data = Input::all();
        
        $reporte_url_form_action = json_decode( $data['reporte_instancia'] )->url_form_action;

        switch ($reporte_url_form_action) {
            case 'hotel/reports/sales-by-room':
                $content = (new HotelReportController())->salesByRoom(request());

                return view('hotel.reports.sales_by_room_print', compact('content'));

            case 'pos_resumen_diario':
                $fecha_desde = $data['fecha_desde'];
                $fecha_hasta = $data['fecha_hasta'];
                $pdv_id = $data['pdv_id'];

                return (new ReportsServices())->get_view_for_resumen_diario($fecha_desde, $fecha_hasta, $pdv_id, 'print' );
                break;
            
            default:
                # code...
                break;
        }

        return 'No hay formato de impresión definido para este reporte.';
    }
}
