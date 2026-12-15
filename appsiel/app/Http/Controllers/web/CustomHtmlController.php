<?php

namespace App\Http\Controllers\web;

use Illuminate\Http\Request;

use App\Http\Requests;
use App\Http\Controllers\Controller;

use Input;

use App\web\CustomHtml;
use App\Core\Tercero;


class CustomHtmlController extends Controller
{
    
    public function store(Request $request)
    {
        $this->validateContent($request);
        $registro = CustomHtml::create(array_merge(array('estilos'=>'','scripts'=>'','links'=>'','parametros'=>''), $request->only('contenido','estilos','scripts','links','parametros','widget_id')));

        return redirect( 'seccion/' . $request->widget_id . '?id=' . $request->url_id)->with('flash_message', 'Sección almacenada correctamente.');
    }

    public function update(Request $request, $id)
    {
        $registro = CustomHtml::findOrFail($id);
        $this->validateContent($request, $id);
        $registro->fill($request->only('contenido','estilos','scripts','links','parametros','widget_id'));
        $registro->save();

        return redirect( 'seccion/' . $request->widget_id . '?id=' . $request->url_id)->with('flash_message', 'Sección actualizada correctamente.');

    }

    private function validateContent(Request $request, $id = null)
    {
        $this->validate($request, array(
            'widget_id' => 'required|integer|exists:pw_widget,id|unique:pw_custom_html,widget_id,' . ($id ?: 'NULL'),
            'contenido' => 'required|string',
            'estilos' => 'string', 'scripts' => 'string', 'links' => 'string', 'parametros' => 'string',
        ));
    }

    public function formulario_campana( Request $request )
    {

        $tipo = 'Persona natural';
        $codigo_ciudad = 16920001; // Valledupar
        $numero_identificacion = uniqid();

        $tercero = Tercero::create( array_merge( $request->all(),
                                    [   'codigo_ciudad' => $codigo_ciudad, 
                                        'core_empresa_id' => 1, 
                                        'numero_identificacion' => $numero_identificacion, 
                                        'descripcion' => $request->apellido1." ".$request->nombre1, 
                                        'tipo' => $tipo, 
                                        'estado' => 'Activo', 
                                        'creado_por' => 'formulario_campana'] ) );

        return redirect( $request->url_destino.'?nombre='.$request->nombre1 );
    }

}