<?php

namespace App\Http\Controllers\Core;

use Illuminate\Http\Request;

use App\Http\Controllers\Sistema\ModeloController;
use App\Http\Controllers\Sistema\VistaController;

use App\Sistema\Aplicacion;
use App\Sistema\Modelo;
use App\Sistema\Campo;
use App\Sistema\Permiso;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Input;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class ConfiguracionController extends ModeloController
{

	/**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
		$consulta = Permiso::where('core_app_id',Input::get('id'))->where('parent',0);
        if (!\App\Ventas\Services\ApmAvailability::enabled()) {
            $consulta->where('name', 'NOT LIKE', '%apm%');
        }
        $permisos = $consulta
                                ->orderBy('orden','ASC')
                                ->get();

        return view('core.index',compact('permisos'));
    }

    public static function nombre_mes($numero_mes){
    	switch($numero_mes){
            case '01':
                $mes="Enero";
                break;
            case '02':
                $mes="Febrero";
                break;
            case '03':
                $mes="Marzo";
                break;
            case '04':
                $mes="Abril";
                break;
            case '05':
                $mes="Mayo";
                break;
            case '06':
                $mes="Junio";
                break;
            case '07':
                $mes="Julio";
                break;
            case '08':
                $mes="Agosto";
                break;
            case '09':
                $mes="Septiembre";
                break;
            case '10':
                $mes="Octubre";
                break;
            case '11':
                $mes="Noviembre";
                break;
            case '12':
                $mes="Diciembre";
                break;
            default:
                $mes="";
                break;
        }
        return $mes;
    }

    /*
    **
    **
    */
    public static function creacion_masiva_registros_form()
    {
        dd('El método campos_en_fila() en la línea 191 de este archivo ya no existe, buscar otra forma.');

        $registros = Modelo::orderBy('descripcion')->get();
        foreach ($registros as $fila) {
            $modelos[$fila->id]=$fila->descripcion; 
        }

        $miga_pan = [
                ['url'=>'configuracion?id='.Input::get('id'),'etiqueta'=>'Configuración'],
                ['url'=>'NO','etiqueta'=>'Creación masiva de registros']
            ];

        return view('core.creacion_masiva_registros',compact('modelos','miga_pan'));
    }

    /*
    **
    **
    */
    public static function creacion_masiva_registros_procesar(Request $request)
    {
        // se crea una tabla con tantas colunas como campos tenga el modelo
        $modelo = Modelo::find($request->modelo_id);

        $core_empresa_id = Auth::user()->empresa_id;

        $tabla = '<table class="table table-striped" id="tabla_registros">
                        <thead>
                            <tr>';

        // Se obtienen los campos asociados a ese modelo
        $lista_campos = $modelo->campos()->orderBy('orden')->get()->toArray();        
        // Se recorre la lista de campos para formatear o ajustar los valores según el tipo de campo
        for ($i=0; $i < count($lista_campos); $i++) 
        { 
            if($lista_campos[$i]['tipo'] != 'bsLabel')
            {
                $tabla .= '<th data-override="'.$lista_campos[$i]['name'].'">'.$lista_campos[$i]['descripcion'].'</th>';
            }
        }
        $tabla .= '</thead>
                    <tbody>';

        $excel = Excel::selectSheetsByIndex(0)->load($request->archivo);
        
        foreach ($excel->all() as $key => $value) 
        {

            // Se obtiene cada fila del excel (exceptuando el encabezado) y se converte en un array, cuyas key son los nombres de la primera fila
            $row = $value->toArray();

            // Se obtiene un array con las keys de la fila
            $Keys = array_keys($row);

            // Si el valor de la primera celda está vacio, se termina el foreach (cuando ya no hay más columnas)
            if ( $row[$Keys[0]] == '') 
            {
                //echo ". fuera";
                break;
            }

            $lista_campos = ModeloController::get_campos_modelo($modelo,'','create');

            for ($i=0; $i < count($lista_campos); $i++) 
            { 
                for ($j=0; $j < count($Keys); $j++) { 
                    if ( $lista_campos[$i]['name'] == $Keys[$j] ) 
                    {
                        $lista_campos[$i]['value'] = $row[$Keys[$j]];
                    }
                }
            }

            $tabla .= VistaController::campos_dos_colummnas($lista_campos);         

        }

        $tabla .= '</tbody>
                    </table>';


        //echo $tabla;

        $miga_pan = [
                ['url'=>'configuracion?id='.Input::get('id'),'etiqueta'=>'Configuración'],
                ['url'=>'NO','etiqueta'=>'Creación masiva de registros'],
                ['url'=>'NO','etiqueta'=>'Crear']
            ];

        $modelo_id = $request->modelo_id;

        return view( 'core.creacion_masiva_registros_create',compact('tabla','miga_pan','modelo_id') );
    }

    /*
    */
    public static function creacion_masiva_registros_store(Request $request)
    {
        // se crea una tabla con tantas colunas como campos tenga el modelo
        $modelo = Modelo::find($request->url_id_modelo);

        $core_empresa_id = Auth::user()->empresa_id;


        $tabla_registros = json_decode($request->lista_registros);

        echo "<br>Tabla registros: <br>";
        print_r($tabla_registros);

        for ($i=0; $i < count($tabla_registros); $i++) 
        {
            foreach ($tabla_registros[$i] as $key => $value)
            {
                $valor_celda = explode("-", $value);
                $datos[$key] = $valor_celda[0];
            }

            app($modelo->name_space)->create( array_merge( $datos, ['core_empresa_id' => $core_empresa_id] ) );
        }

        return redirect('web?id='.$request->url_id.'&id_modelo='.$request->url_id_modelo)->with('flash_message','Resgistros CREADOS correctamente.');
    }

    /*
    ** Para visualizar los modelos que tiene
    ** Un campo específico
    */
    public static function modelo_tiene_campos($modelo_id, $campo_id)
    {
      
      if ($modelo_id == 0) {
          $miga_pan = [
                ['url'=>'NO','etiqueta'=>'Modelos del campo']
            ];

        $campos = Campo::find($campo_id);
        $modelos = $campos->modelos;
      }

      //dd($campos);

      return view('core.modelo_tiene_campos',compact('miga_pan','modelos','campos') );
    }


    // Muestra el formulario para editar la configuración general de la aplicación
    public function config_form()
    {
        $app = Aplicacion::find( Input::get('id') );

        $parametros = config( $app->app );


        $miga_pan = [
                        [ 'url' => $app->app.'?id='.Input::get('id'),'etiqueta'=> $app->descripcion ],
                        [ 'url' => 'NO','etiqueta'=>'Configuración']
                    ];
        
        $archivo_js = 'assets/js/configuracion/config.js';
        // Se llama un formulario específico para cada aplicación
        return view( 'core.config_aplicacion.'.$app->app, compact( 'parametros','miga_pan','archivo_js' ) );

    }


    // Actualiza la configuración general de la aplicación, esto lo hace sobreescribiendo el contenido del archivo según el nombre de la aplicación
    public function guardar_config(Request $request)
    {
        $app = Aplicacion::find( $request->url_id );
        if ($app->app == 'configuracion') {
            $this->validate($request, [
                'orden_transacciones_index' => 'sometimes|in:consecutivo,fecha,created_at',
            ], [
                'orden_transacciones_index.in' => 'Seleccione un orden válido para los registros de transacciones.',
            ]);
        }
        if ($app->app == 'compras') {
            $this->validate($request, [
                'ea_tipo_doc_app_id' => 'required|integer|min:1|exists:core_tipos_docs_apps,id,estado,Activo',
            ], [
                'ea_tipo_doc_app_id.required' => 'Seleccione el documento para entradas de almacén.',
                'ea_tipo_doc_app_id.exists' => 'El documento para entradas de almacén debe existir y estar activo.',
            ]);
        }
        if ($app->app == 'nomina') {
            $this->validate($request, [
                'docentes_prestaciones_contrato_parcial' => 'required|in:tiempo_real,proporcional_anio_escolar',
                'pagar_prima_completa_docentes' => 'required|in:0,1',
                'validar_soportes_vacaciones' => 'required|in:0,1',
                'prima_vacaciones_por_disfrute' => 'sometimes|in:0,1',
            ], [
                'docentes_prestaciones_contrato_parcial.required' => 'Seleccione cómo liquidar las prestaciones de docentes con contrato parcial.',
                'docentes_prestaciones_contrato_parcial.in' => 'La opción de prestaciones para docentes con contrato parcial no es válida.',
                'pagar_prima_completa_docentes.required' => 'Seleccione si se debe pagar la prima completa a los docentes.',
                'pagar_prima_completa_docentes.in' => 'La opción para pagar la prima completa a docentes no es válida.',
                'validar_soportes_vacaciones.required' => 'Seleccione si se deben validar el aviso y los soportes de vacaciones.',
                'prima_vacaciones_por_disfrute.in' => 'La opción de imputación de vacaciones a la prima debe ser Sí o No.',
                'validar_soportes_vacaciones.in' => 'La opción de validación de soportes de vacaciones debe ser Sí o No.',
            ]);
        }


        $array = [];
        // NOTA: La variable que no sea enviada en el request será borrada del archivo de configuración
        // Si se quiere agregar una nueva variable al archivo de configuración, hay que agregar también un campo nuevo al formulario específico de configuración de la aplicación
        foreach ( $request->all() as $key => $value)
        {
            // Se excluyen variables innecesarias
            if ( ( $key != '_token' ) && ( $key != 'url_id' ) ) 
            {
                $array[$key] = $value;
            }
        }

        /*
            It use PHP‘s var_export function to convert the array to a parsable string representation of the array, just like JSON string and in this case the array gets wrapped into quotes, so following line gives me the array as string:
        */
        $data = var_export($array, 1);

        $ruta_archivo = base_path('config/' . $app->app . '.php');
        $ruta_directorio = dirname($ruta_archivo);

        if ( !File::exists($ruta_directorio) || !is_writable($ruta_directorio) || ( File::exists($ruta_archivo) && !is_writable($ruta_archivo) ) )
        {
            return redirect( 'config?id='.$request->url_id.'&id_modelo='.$request->url_id_modelo )
                ->with( 'mensaje_error', 'No se pudo guardar la configuración. El archivo o la carpeta no tienen permisos de escritura: ' . $ruta_archivo );
        }

        try {
            if( File::put( $ruta_archivo, "<?php\n return $data ;") )
            {
                // El sistema permite modificar los archivos de configuración
                // en ejecución. Se actualiza el repositorio de la petición y
                // se elimina una posible copia cacheada para que el cambio sea
                // efectivo en la siguiente petición.
                config([$app->app => $array]);
                Artisan::call('config:clear');

                return redirect( 'config?id='.$request->url_id.'&id_modelo='.$request->url_id_modelo )->with( 'flash_message','Configuración ACTUALIZADA correctamente.' );
            }
        } catch (Throwable $e) {
            return redirect( 'config?id='.$request->url_id.'&id_modelo='.$request->url_id_modelo )
                ->with( 'mensaje_error', 'No se pudo guardar la configuración. Error: ' . $e->getMessage() );
        }

        return redirect( 'config?id='.$request->url_id.'&id_modelo='.$request->url_id_modelo )
            ->with( 'mensaje_error', 'No se guardó el archivo de configuración << ' . $app->app . '.php >>. Consultar con el administrador del sistema.' );
    }
}
