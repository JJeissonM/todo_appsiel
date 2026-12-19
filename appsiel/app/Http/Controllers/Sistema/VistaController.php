<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;

use App\Sistema\Campo;
use App\Core\Empresa;
use App\Core\Colegio;

use App\Calificaciones\EscalaValoracion;
use App\Matriculas\Estudiante;
use App\Sistema\Services\VistaService;
use Collective\Html\FormFacade;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Input;
use Illuminate\Support\Facades\View;

class VistaController extends Controller
{

    /*
        MEJORA: Permitir usar campos compuestos. Ejemplo, Campo: Fecha próximo control = (campo_numérico) (Campo_select)
        En el campo numerico se indica la cantidad y el campo select se determina la unidad de medida (DIA, MES, AÑO)
        A través de Javascript se transforman estos campos a una fecha específica. 
    */
    public function generar_pdf( $reporte_id )
    {
        if (DB::table('sys_reportes')->where('id', $reporte_id)->where('url_form_action', 'contab_reporte_retenciones')->exists()) {
            \App\Http\Controllers\Contabilidad\RetencionesReportController::autorizar();
            $contenido = Cache::get(\App\Http\Controllers\Contabilidad\RetencionesReportController::cacheKey($reporte_id));
            abort_unless($contenido, 404, 'Genere el reporte de retenciones antes de descargar el PDF.');
            $papel = in_array(Input::get('tam_hoja'), ['letter', 'folio', 'a4']) ? Input::get('tam_hoja') : 'letter';
            $orientacion = in_array(Input::get('orientacion'), ['Portrait', 'Landscape']) ? Input::get('orientacion') : 'Landscape';
            return App::make('dompdf.wrapper')->loadHTML(View::make('core.pdf_documento', ['contenido' => $contenido]))
                ->setPaper($papel, $orientacion)->stream('retenciones.pdf');
        }
        $tam_hoja = 'Letter';
        $orientacion = 'Portrait';

        if ( !is_null( Input::get('tam_hoja') ) ) 
        {
            $tam_hoja = Input::get('tam_hoja');
        }

        if ( !is_null( Input::get('orientacion') ) ) 
        {
            $orientacion = Input::get('orientacion');
        }
        if (DB::table('sys_reportes')->where('id', $reporte_id)->where('url_form_action', 'contab_ajax_balance_comprobacion')->exists()) {
            $contenido = Cache::get(\App\Contabilidad\Services\BalanceComprobacionPdfService::cacheKey($reporte_id));
            abort_unless($contenido, 404, 'Genere el balance de comprobación antes de descargar el PDF.');
            $bytes = (new \App\Contabilidad\Services\BalanceComprobacionPdfService())->generar($contenido, $tam_hoja, $orientacion);
            return response($bytes, 200, ['Content-Type'=>'application/pdf', 'Content-Disposition'=>'inline; filename="balance_de_comprobacion.pdf"']);
        }
        if (DB::table('sys_reportes')->where('id', $reporte_id)->where('url_form_action', 'nom_listado_acumulados')->exists()) {
            $datos = Cache::get(\App\Nomina\Services\AcumuladosNominaPdfService::cacheKey($reporte_id));
            abort_unless($datos, 404, 'Genere nuevamente el reporte de acumulados antes de descargar el PDF.');
            $bytes = (new \App\Nomina\Services\AcumuladosNominaPdfService())->generar($datos, $tam_hoja, $orientacion);
            return response($bytes, 200, ['Content-Type'=>'application/pdf',
                'Content-Disposition'=>'inline; filename="acumulados_nomina.pdf"']);
        }
        $pdf = App::make('dompdf.wrapper');

        $pdf->loadHTML( View::make('core.pdf_documento', [ 'contenido' => Cache::get( 'pdf_reporte_'.$reporte_id ) ] )  )->setPaper($tam_hoja, $orientacion);
        
        return $pdf->stream();
    }

    public function descargar_pdf_desde_cache( $cache_key, $pdf_name )
    {
        $tam_hoja = 'Letter';
        $orientacion = 'Portrait';

        if ( Input::get('tam_hoja') != null ) 
        {
            $tam_hoja = Input::get('tam_hoja');
        }

        if ( Input::get('orientacion') != null ) 
        {
            $orientacion = Input::get('orientacion');
        }
        $pdf = App::make('dompdf.wrapper');

        $pdf->loadHTML( View::make('core.pdf_documento', [ 'contenido' => Cache::get( $cache_key ) ] )  )->setPaper($tam_hoja, $orientacion);
        
        return $pdf->stream( $pdf_name . '.pdf' );
    }

    public function forget_cache( $cache_key )
    {
        Cache::forget( $cache_key );
    }

    public function dibujar_vista($tipo_vista)
    {
        

        //////   P A R A   M A T R I C U L A S

        $colegio = Colegio::where('empresa_id',Auth::user()->empresa_id)->get();
        $colegio = $colegio[0];
        
        $id_colegio=$colegio->id;
        
        $matriculas = DB::table('matriculas')
            ->where([['id_colegio' , $id_colegio],
                    ['anio' , date('Y')],['estado','Activo']])
            ->orderBy('codigo','DESC')
            ->get();

        return view('matriculas.index', compact('matriculas','menus')); 


        //////   P A R A   E S T U D I A N T E S

        $estudiantes = Estudiante::where('id_colegio','=',$colegio->id)
                                ->orderBy('id','desc')
                                ->get();

        return view('matriculas.estudiantes.index', [
            'estudiantes' => $estudiantes
        ]);


    }

    public static function campos_dos_colummnas(array $campos, $modo = null)
    {
        $i=2;
        $cantidad_campos = 0;
        foreach ($campos as $campo)
        {

            if( $i%2 == 0 ) // Si $i es par
            {
                echo '<div class="row">';
                echo '<div class="col-md-6">';
            }else{
                echo '<div class="col-md-6">';
            }

            if ( !isset($campo['id']) ) {
                $campo['id'] = 0;
            }
            
            if ( $modo == 'show') {
                echo '<div class="row" style="padding:5px;">'.VistaController::show_campo($campo).'</div>';
            }else{
                // Si el campo tiene el name core_campo_id-ID, se reemplaza por el ID del campo en la tabla sys_campos
                echo '<div class="row" style="padding:5px;">'.str_replace("core_campo_id-ID", 'core_campo_id-'.$campo['id'], VistaController::dibujar_campo($campo) ).'</div>';
            }

            echo '</div>';

            $i++;
            if($i%2==0){
                echo '</div>';
            }

            $cantidad_campos++;
        }

        if( $cantidad_campos%2 != 0)
        {
            echo '<div class="col-md-6"></div> </div>';
        }
    }

    public static function campos_una_colummna(array $campos, $modo = null)
    {
        foreach ($campos as $campo)
        {            
            echo '<div>'.VistaController::dibujar_campo( $campo ).'</div>';
        }
    }


    /*
        Pendiente por mejorar
    */
    public static function campos_una_linea(array $campos, $modo = null)
    {
        $linea = '<form class="form-inline">';
        foreach ($campos as $campo)
        {            
            $linea .= '<div class="form-group">' . VistaController::dibujar_campo( $campo ).'</div>';
        }
        $linea .= '</form>';

        echo $linea;
    }


    // Esta es la funcion principal que se llama desde las vistas create y edit
    public static function dibujar_campo(array $campo){
        //print_r($campo);
        if ($campo['requerido']) {
            $campo['descripcion'] = "<i class='fa fa-asterisk'></i>".$campo['descripcion'];
        }
        switch ($campo['tipo']) {
            case 'bsLabel':

                $texto_lbl = '';
                switch ($campo['name']) {
                    case 'id_colegio':
                        $empresa = Empresa::find(Auth::user()->empresa_id);
                        $colegio = Colegio::where('empresa_id',$empresa->id)->get();
                        $texto_lbl = $colegio[0]->id;
                        break;
                    case 'empresa_id':
                        $texto_lbl = Auth::user()->empresa_id;
                        break;
                    case 'core_empresa_id':
                        $valor_campo = Auth::user()->empresa_id;
                        $empresa = Empresa::find($valor_campo);
                        $texto_lbl = $empresa->razon_social.$empresa->nombre1." ".$empresa->otros_nombres." ".$empresa->apellido1." ".$empresa->apellido2;
                        break;
                    case 'asignatura_id':
                        $texto_lbl = $campo['value'];
                        $valor_campo = Auth::user()->empresa_id;
                        break;
                    case 'planilla_generada_id':
                        $texto_lbl = \App\Nomina\PlanillaGenerada::find($campo['value'])->descripcion;
                        $valor_campo = $campo['value'];
                        break;
                    
                    default:
                        $texto_lbl = $campo['value'];
                        $valor_campo = Auth::user()->empresa_id;
                        break;
                }

                $control = FormFacade::bsLabel($campo['name'],[$texto_lbl,$valor_campo],$campo['descripcion'], $campo['atributos']);

                break;
            case 'bsText':
                $control = FormFacade::bsText($campo['name'],$campo['value'],$campo['descripcion'], $campo['atributos']);
                break;
            case 'bsEmail':
                $control = FormFacade::bsEmail($campo['name'],$campo['value'],$campo['descripcion'], $campo['atributos']);
                break;
            case 'bsNumber':
                $control = FormFacade::bsNumber($campo['name'],$campo['value'],$campo['descripcion'], $campo['atributos']);
                break;
            case 'bsTextArea':
                $control = FormFacade::bsTextArea($campo['name'], $campo['value'], $campo['descripcion'], $campo['atributos']);
                break;
            case 'password':
                $control = FormFacade::bsPassword($campo['name'],$campo['value'],$campo['descripcion'], $campo['atributos']);
                break;
            case 'hidden':
                $control = FormFacade::hidden($campo['name'],$campo['value'], array_merge(['id' => $campo['name']], $campo['atributos']));
                break;
            case 'botones_form':
                $control = FormFacade::bsButtonsForm($campo['value'], $campo['atributos']);
                break;
            case 'select':
                $opciones = VistaController::get_opciones_campo_tipo_select( $campo );
                $control = FormFacade::bsSelect($campo['name'], $campo['value'], $campo['descripcion'], $opciones, $campo['atributos']);
                break;
            case 'multiselect_autocomplete':
                $control = FormFacade::multiselect_autocomplete($campo['name'], $campo['opciones'], $campo['value'], array_merge( [ 'id' => $campo['name'] ], $campo['atributos'] ));
                break;
            case 'bsSelectCreate':
                $control = FormFacade::bsSelectCreate($campo['name'], $campo['value'], $campo['descripcion'], $campo['opciones'], $campo['atributos']);
                break;
            case 'fecha':
                $control = FormFacade::bsFecha($campo['name'], $campo['value'], $campo['descripcion'], $campo['opciones'], $campo['atributos']);
                break;
            case 'fecha_hora':
                $control = FormFacade::bsFechaHora($campo['name'], VistaController::formatear_valor_fecha_hora($campo['value']), $campo['descripcion'], $campo['opciones'], $campo['atributos']);
                break;
            case 'hora':
                $control = FormFacade::bsHora($campo['name'], $campo['value'], $campo['descripcion'], $campo['opciones'], $campo['atributos']);
                break;

            case 'bsCheckBox':
                $control = FormFacade::bsCheckBox($campo['name'], $campo['value'], $campo['descripcion'], $campo['opciones'], $campo['atributos']);
                break;

            case 'bsRadioBtn':
                $control = FormFacade::bsRadioBtn($campo['name'], $campo['value'], $campo['descripcion'], $campo['opciones'], $campo['atributos']);
                break;

            case 'spin':
                $control = '<div class="row" id="spin" style="display: none;">
                <img src="'.asset('assets/img/spinning-wheel.gif').'" width="32px" height="32px"></div>';
                break;
            case 'personalizado':
                $control = '<div id="' . $campo['name'] . '">' . $campo['value'] . '</div>';
                break;
            case 'constante':
                switch ( $campo['value'] )
                {
                    case 'id_colegio':
                        $empresa = Empresa::find(Auth::user()->empresa_id);
                        $colegio = Colegio::where('empresa_id',$empresa->id)->get();
                        $valor = $colegio[0]->id;
                        break;
                    case 'colegio_id':
                        $empresa = Empresa::find(Auth::user()->empresa_id);
                        $colegio = Colegio::where('empresa_id',$empresa->id)->get();
                        $valor = $colegio[0]->id;
                        break;
                    case 'empresa_id':
                        $valor = Auth::user()->empresa_id;
                        break;
                    case 'created_by':
                        $valor = Auth::user()->id;
                        break;
                    
                    default:
                        $valor = $campo['value'];
                        break;
                }
                $control = FormFacade::hidden($campo['name'],$valor, array_merge(['id' => $campo['name']], $campo['atributos']));
                break;

            case 'imagen':
                // Si se manda como valor la ubicación de la imagen, se muestra
                if ($campo['value']==null)
                {
                    $imagen = '';
                }else{
                    $url = $campo['value'];
                    $imagen = '<img alt="foto.jpg" src="'.asset($url).'" style="width: 150px; height: 150px;" />';
                }

                $vec_tipos = explode(',', $campo['opciones']);
                $tipos = '';
                for ($i=0; $i < count($vec_tipos); $i++) 
                { 
                    $tipos.='.'.$vec_tipos[$i].',';
                }

                $control = '<div class="well" style="margin-left: 17px; margin-right: 16px;">
                                <div class="row">
                                    <label for="'.$campo['name'].'" class="control-label"> '.$campo['descripcion'].' </label>
                                <br/>'.$imagen.'<br/>'.FormFacade::file($campo['name'],['id'=>$campo['name'], 'accept'=>trim($tipos,",") ]).
                                '</div> 
                            </div>';
                break;
            case 'imagenes_multiples':
                // Si se manda como valor la ubicación de la imagen, se muestra
                if ($campo['value']==null) {
                    $imagen='';
                }else{
                    $url = $campo['value'];
                    $imagen='<img alt="foto.jpg" src="'.asset($url).'" style="width: 150px; height: 150px;" />';
                }

                $vec_tipos = explode(',', $campo['opciones']);
                $tipos = '';
                for ($i=0; $i < count($vec_tipos); $i++) 
                { 
                    $tipos.='.'.$vec_tipos[$i].',';
                }

                $control = '<div class="form-group">'.$imagen.'<br/>
                            <label for="'.$campo['name'].'" class="control-label"> '.$campo['descripcion'].' </label>
                            '.FormFacade::file($campo['name'],['id'=>$campo['name'], 'accept'=>trim($tipos,","), 'multiple' ]).'
                        </div>';
                break;
            case 'file':

                $vec_tipos = explode(',', $campo['opciones']);
                $tipos = '';
                for ($i=0; $i < count($vec_tipos); $i++) 
                { 
                    $tipos.='.'.$vec_tipos[$i].',';
                }
                
                $control = '<div class="form-group" id="div_'.$campo['name'].'" style="padding:5px;">
                            <label for="'.$campo['name'].'" class="control-label"> '.$campo['descripcion'].' </label>
                            '.FormFacade::file($campo['name'],['id'=>$campo['name'], 'accept'=>trim($tipos,",")]).'
                        </div>';
                break;

            case 'html_ayuda':
                $vec_ruta = explode("_", $campo['opciones']);
                //$ruta = str_replace(".", "/", $vec_ruta[1])
                $control = View::make($vec_ruta[1]);
                break;
            case 'json_simple':
                $filas = '';
                if ( $campo['value'] != "" ) 
                {
                    $opciones = json_decode( $campo['value'] );
                    if ( !is_null($opciones) ) 
                    {
                        foreach ($opciones as $key => $value) {
                            $filas .= '<tr>
                                        <td>'.$key.'</td>
                                        <td>'.$value.'</td>
                                        <td><button type="button" class="btn btn-danger btn-xs btn_eliminar"><i class="glyphicon glyphicon-trash"></i></button></td>
                                        </tr>';
                        }
                    }                        
                }
                $control = ' <div class="form-group"> <div id="div_agregar_opciones" class="well">
                                <br/>
                                <h4> Agregar opciones </h4>
                                <hr>
                                <table class="table table-striped" id="ingreso_registros">
                                    <thead>
                                        <tr>
                                            <th>Opción</th>
                                            <th>Valor</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    '.$filas.'
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td><input type="text" class="form-control" id="key_json"></td>
                                            <td><input type="text" class="form-control" id="value_json"></td>
                                            <td>
                                                <button type="button" class="btn btn-xs btn-success" id="btn_nueva_linea"><i class="fa fa-btn fa-plus"></i></button>
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                                <input type="hidden" name="opciones" id="opciones" style="background:cyan;" required="required" value="'.$campo['value'].'">
                            </div>
                            </div>';
                break;
            case 'escala_valoracion':

                $escalas = EscalaValoracion::get_escalas_periodo_lectivo_abierto();
                $control = '<h4>Descripción para cada escala de valoración</h4>
                                <hr>';
                $escalas_ids = '';
                $el_primero = true;
                foreach ($escalas as $una_escala)
                {
                    // Al editar, value tiene un array valores, cuyos índices son los ids de las escalas
                    if ( !is_null( $campo['value'] )  )
                    {
                        // Si el índice existe
                        if ( isset( $campo['value'][ $una_escala->id ] ) )
                        {
                            $control .= FormFacade::bsTextArea('descripcion_escala[]', $campo['value'][ $una_escala->id ], $una_escala->nombre_escala.' ('.$una_escala->calificacion_minima.'-'.$una_escala->calificacion_maxima.')', $campo['atributos']);
                        }else{
                            // Si hay una escala de valoración que no tiene descripcion de logro
                            $control .= FormFacade::bsTextArea('descripcion_escala[]', null, $una_escala->nombre_escala.' ('.$una_escala->calificacion_minima.'-'.$una_escala->calificacion_maxima.')', $campo['atributos']);
                        }
                    }else{
                        $control .= FormFacade::bsTextArea('descripcion_escala[]', null, $una_escala->nombre_escala.' ('.$una_escala->calificacion_minima.'-'.$una_escala->calificacion_maxima.')', $campo['atributos']);
                    }
                    
                    if ($el_primero)
                    {
                        $escalas_ids .= $una_escala->id;
                        $el_primero = false;
                    }else{
                        $escalas_ids .= '-'.$una_escala->id;
                    }
                }

                $control .= '<input type="hidden" name="escalas_ids" value="'.$escalas_ids.'">';
                break;
            case 'frame_ajax':
                $control = '<div id="frame_ajax" class="frame_ajax" > hello </div>';
                break;

            case 'input_lista_sugerencias':
                $control = FormFacade::bsInputListaSugerencias( $campo['name'], $campo['value'], $campo['descripcion'], $campo['atributos']);
                break;

            case 'cliente_autocomplete':
                $control = FormFacade::bsClienteAutocomplete($campo['name'], VistaController::valor_cliente_autocomplete($campo['value']), $campo['descripcion'], $campo['atributos']);
                break;
            
            default:
                $control = '<div class="alert alert-danger">
                              <strong>¡Error!</strong> Tipo de campo (elemento input) no existe. Campo ID='.$campo['id'].'</div>';
                break;
        }

        return $control;
    }

    public static function valor_cliente_autocomplete($value)
    {
        if (is_array($value)) {
            return $value;
        }

        if ($value == '' || $value == 'null' || is_null($value)) {
            return array('', '');
        }

        $cliente = \App\Ventas\Cliente::leftJoin('core_terceros', 'core_terceros.id', '=', 'vtas_clientes.core_tercero_id')
            ->where('vtas_clientes.id', (int)$value)
            ->select('vtas_clientes.id', 'core_terceros.descripcion', 'core_terceros.numero_identificacion')
            ->first();

        if (is_null($cliente)) {
            return array('', $value);
        }

        return array(trim($cliente->numero_identificacion . ' - ' . $cliente->descripcion), $cliente->id);
    }

    public static function formatear_valor_fecha_hora($valor)
    {
        if (is_null($valor) || $valor == '' || $valor == 'null') {
            return null;
        }

        $valor = trim((string)$valor);

        if (strpos($valor, 'T') !== false) {
            return substr($valor, 0, 16);
        }

        return str_replace(' ', 'T', substr($valor, 0, 16));
    }

    /*

            dibujar_solo_control()
            ESTA FUNCION SOLO SE USA EN LA VISTAS: cosultorio_medico.resultado_examen_create.blade.php y cosultorio_medico.resultado_examen_edit.blade.php

            SE DEBE replantear esas vistas y eliminar esta función
    */
    public static function dibujar_solo_control( $tipo, $name, $valor)
    {
        switch ($tipo) {
            case 'bsLabel':
                break;

            case 'bsText':
                $control = FormFacade::text( $name,$valor, ['class' => 'form-control'] );
                break;
            case 'bsTextArea':
                $control = FormFacade::textarea($name, $valor, ['class' => 'form-control']);
                break;
                break;
            case 'spin':
                $control = '<div class="row" id="spin" style="display: none;">
                <img src="'.asset('assets/img/spinning-wheel.gif').'" width="32px" height="32px"></div>';
                break;
            default:
                $control = '<div class="alert alert-danger">
                              <strong>¡Error!</strong> Tipo de campo (elemento input) no existe.</div>';
                break;
        }

        return $control;
    }

    // Recibe un array del campo
    public static function show_campo(array $campo)
    {
        if (array_key_exists('show_value', $campo)) {
            return '<b>' . $campo['descripcion'] . ': </b>' . $campo['show_value'];
        }

        $control = VistaController::mostrar_campo( $campo['id'], $campo['value'], 'show' );

        return $control;
    }

    // Recibe el ID de un campo y su valor
    public static function mostrar_campo( $core_campo_id, $valor, $modo )
    {
        $campo = Campo::find( $core_campo_id );

        if ( is_null( $campo ) )
        {
            return '<div class="alert alert-danger">
                              <strong>¡Error!</strong> Campo no existe.</div>';
        }

        $campo = $campo->toArray();

        // El campo Atributos se ingresa en  formato JSON {"campo1":"valor1","campo2":"valor2"}
        if ($campo['atributos']!='') {
            $campo['atributos'] = json_decode($campo['atributos'],true);
        }else{
            $campo['atributos'] = [];
        }

        if ($campo['requerido']) {
            $campo['atributos']=array_merge($campo['atributos'],['required' => 'required']);
        }


        if ($campo['value']=='null') {
            $campo['value']=null;
        }

        $texto_opciones = $campo['opciones'];

        $salida = '';
        switch ( $modo ) {
            case 'create':
                
                $salida = VistaController::dibujar_campo( $campo );
                
                break;
            case 'edit':

                // Esto hace lo mismo que hace automáticamente el facade FormFacade::model() cuando el value del campo tiene null
                // Como en este edit especial no se una FormFacade::model() hay que asignarle al select  
                //$vec['']='';
                if ($texto_opciones!='' and $campo['tipo'] == 'select') 
                {
                    $campo['opciones'] = VistaController::get_opciones_campo_tipo_select( $campo );
                }
                
                if ( $valor != "" ) {
                    $campo['value'] = $valor;
                }
                
                $salida = $campo;
                break;
            case 'show':
                
                if ($texto_opciones!='' and $campo['tipo'] == 'select') 
                {
                    $campo['value'] = $valor;
                    $valor = VistaController::get_descripcion_value_campo_tipo_select( $campo );
                }                

                $salida = '<b>'.$campo['descripcion'].': </b>'.$valor;
                break;
            
            default:
                # code...
                break;
        }

        return $salida;
    }

    // Para obtener/formatear las opciones de los campos tipo select y bsCheckBox
    public static function get_opciones_campo_tipo_select( array $campo )
    {
        return (new VistaService())->get_opciones_campo_tipo_select( $campo );
    }

    // El campo recibido ya tiene asignado el valor de la opcion en la key value
    public static function get_descripcion_value_campo_tipo_select( array $campo )
    {
        $valor = 'Valor no encontrado.';

        if( $campo['name'] == 'nom_contrato_id' )
        {
            return \App\Nomina\NomContrato::find( (int)$campo['value'] )->tercero->descripcion;
        }

        if( $campo['name'] == 'asignatura_id' )
        {
            $asignatura = \App\Calificaciones\Asignatura::find( (int)$campo['value'] );
            
            if ( !is_null($asignatura) )
            {
                return $asignatura->descripcion;
            }

            return (int)$campo['value'];
        }

        $texto_opciones = $campo['opciones'];
        $vec['']='';
        switch (substr($texto_opciones,0,strpos($texto_opciones, '_')))
        {
            case 'table':
                $tabla = substr($texto_opciones,6,strlen($texto_opciones)-1);

                $registro = DB::table($tabla)->where('id', $campo['value'])->get();
                break;

            case 'model':

                $model = substr($texto_opciones,6,strlen($texto_opciones)-1);

                if ( $campo['name'] == 'core_campo_id-ID')
                {
                    if (method_exists(app($model), 'get_valor_to_show')) {
                        $valor = app($model)->get_valor_to_show($campo);
                    }else{
                        $registro = app($model)->where('id', $campo['value'])->get();
                    }
                }else{
                    $registro = app($model)->where('id', $campo['value'])->get();
                }
                break;

            case 'ayuda':
                
                break;
            
            default:
                $vec = json_decode($texto_opciones,true);

                if ( isset( $vec[ $campo['value'] ] ) ) {
                    $valor = $vec[ $campo['value'] ];
                }else{
                    $valor = 'Error: Valor no encontrado.';
                }
                
                break;
        }
        
        if ( isset($registro) ) 
        {
            if (count($registro)==0) {
                $valor = 0;
            }else{
                $opcion = $registro[0];
                if (isset($opcion->descripcion)) {
                    $valor = $opcion->descripcion;
                }
                if (isset($opcion->name)) {
                    $valor = $opcion->name;
                }
                if (isset($opcion->nombres)) {
                    $valor = $opcion->apellido1.' '.$opcion->apellido2.' '.$opcion->nombres;
                }
            }
        }

        return $valor;
    }

    /**
     * 
     */
    public function get_campo_by_name( $campo_name )
    {
        $campo = Campo::where('name', $campo_name)->get()->first();

        if ( $campo == null ) {
            return json_encode(null);
        }

        return json_encode($campo->toArray());
    }
}
