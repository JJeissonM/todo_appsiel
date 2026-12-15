<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class CmsCatalogController extends Controller
{
    public function delete(Request $request, $catalog, $id)
    {
        $models = array('secciones' => 'App\\web\\Seccion', 'formularios' => 'App\\PaginaWeb\\HotelBookingSection');
        if (!isset($models[$catalog])) abort(404);
        $record = app($models[$catalog])->findOrFail($id);
        if ($catalog === 'formularios' && (int)$record->site->empresa_id !== (int)\Auth::user()->empresa_id) abort(403);
        $modelId = \App\Sistema\Modelo::where('name_space', $models[$catalog])->value('id');
        $appId = \App\Sistema\Aplicacion::where('app','pagina_web')->value('id');
        $back = url('web?id=' . $appId . '&id_modelo=' . $modelId);
        $message = $record->validar_eliminacion($id);
        if ($request->isMethod('POST')) {
            if ($message !== 'ok') return redirect($back)->with('mensaje_error', $message);
            $record->delete();
            return redirect($back)->with('flash_message', 'Registro eliminado.');
        }
        $miga_pan = array(array('url'=>'pagina_web?id='.$appId,'etiqueta'=>'Página Web'),array('url'=>'NO','etiqueta'=>'Eliminar registro'));
        return view('web.catalog-delete', compact('record','message','back','miga_pan'));
    }
}
