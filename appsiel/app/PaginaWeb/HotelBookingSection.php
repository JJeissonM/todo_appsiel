<?php

namespace App\PaginaWeb;

class HotelBookingSection extends CmsRecord
{
    protected $table = 'pw_hotel_booking_sections';
    public $urls_acciones = '{"create":"web/create","edit":"web/id_fila/edit","show":"web/id_fila","eliminar":"pagina_web/catalogos/formularios/id_fila/eliminar"}';
    protected $fillable = array('widget_id', 'site_id', 'title', 'introduction');
    protected static $listColumns = array('widget_id' => 'Bloque', 'site_id' => 'Sitio', 'title' => 'Título');
    public $encabezado_tabla = array('Selección', 'Bloque', 'Sitio', 'Título');

    protected static function boot()
    {
        parent::boot();
        static::saving(function ($section) {
            $validator = \Validator::make($section->getAttributes(), array(
                'widget_id' => 'required|integer|exists:pw_widget,id|unique:pw_hotel_booking_sections,widget_id,' . ($section->id ?: 'NULL'),
                'site_id' => 'required|integer|exists:pw_hotel_sites,id',
                'title' => 'required|string|max:255',
                'introduction' => 'string|max:2000',
            ));
            $validator->after(function ($validator) use ($section) {
                $widget = \App\web\Widget::with('seccion')->find($section->widget_id);
                if (!$widget || !$widget->seccion || $widget->seccion->codigo !== 'hotel_booking') {
                    $validator->errors()->add('widget_id', 'Seleccione un bloque de Reservas hoteleras Online.');
                }
                if (\Auth::check() && !HotelSite::where('id', $section->site_id)->where('empresa_id', \Auth::user()->empresa_id)->exists()) {
                    $validator->errors()->add('site_id', 'El sitio no pertenece a su empresa.');
                }
            });
            if ($validator->fails()) throw new \Illuminate\Validation\ValidationException($validator);
        });
    }

    protected static function listQuery($search)
    {
        $sites = HotelSite::where('empresa_id', \Auth::check() ? \Auth::user()->empresa_id : 0)->lists('id');
        return parent::listQuery($search)->whereIn('site_id', $sites);
    }

    public function get_campos_adicionales_create($fields)
    {
        foreach ($fields as &$field) {
            if ($field['name'] === 'widget_id' && \Input::get('widget_id')) $field['value'] = \Input::get('widget_id');
        }
        return $fields;
    }

    public function site() { return $this->belongsTo(HotelSite::class, 'site_id'); }
    public function widget() { return $this->belongsTo(\App\web\Widget::class, 'widget_id'); }
    public function validar_eliminacion($id) { return 'ok'; }
}
