<?php

namespace App\PaginaWeb\Services;

use App\web\Pagina;
use App\web\Widget;
use App\web\Seccion;
use Illuminate\Support\Facades\DB;

class WidgetService
{
    public function add($pageId, Seccion $section)
    {
        return DB::transaction(function () use ($pageId, $section) {
            Pagina::where('id', $pageId)->lockForUpdate()->firstOrFail();
            return Widget::create(array('pagina_id'=>$pageId,'seccion_id'=>$section->id,'estado'=>'ACTIVO',
                'orden'=>1+(int)Widget::where('pagina_id',$pageId)->max('orden')));
        });
    }

    public function move(Widget $widget, $position)
    {
        return DB::transaction(function () use ($widget, $position) {
            Pagina::where('id',$widget->pagina_id)->lockForUpdate()->firstOrFail();
            $ids=Widget::where('pagina_id',$widget->pagina_id)->orderBy('orden')->orderBy('id')->lockForUpdate()->lists('id')->all();
            $ids=array_values(array_diff($ids,array($widget->id)));
            array_splice($ids,min(max(0,$position-1),count($ids)),0,array($widget->id));
            foreach ($ids as $index=>$id) Widget::where('id',$id)->update(array('orden'=>$index+1));
        });
    }

    public function delete(Widget $widget)
    {
        return DB::transaction(function () use ($widget) {
            Pagina::where('id',$widget->pagina_id)->lockForUpdate()->firstOrFail();
            // La navegación histórica tiene RESTRICT y requiere eliminar sus enlaces primero.
            $navigationIds=DB::table('pw_navegacion')->where('widget_id',$widget->id)->lists('id');
            DB::table('pw_menunavegacion')->whereIn('navegacion_id',$navigationIds)->delete();
            // Incluye componentes históricos sin FK y los nuevos formularios; las reservas
            // operativas no dependen del bloque y se conservan al retirar el formulario.
            $children=DB::select("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='widget_id' AND LEFT(TABLE_NAME,3)='pw_'");
            foreach ($children as $child) DB::table($child->TABLE_NAME)->where('widget_id',$widget->id)->delete();
            return $widget->delete();
        });
    }
}
