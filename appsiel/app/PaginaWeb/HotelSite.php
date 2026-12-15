<?php

namespace App\PaginaWeb;

use Illuminate\Support\Facades\Auth;

class HotelSite extends CmsRecord
{
    protected $table = 'pw_hotel_sites';
    protected $fillable = array('empresa_id', 'name', 'booking_slug', 'check_in_time', 'check_out_time', 'max_nights', 'is_active', 'terms');
    protected static $listColumns = array('name' => 'Hotel', 'booking_slug' => 'Ruta', 'check_in_time' => 'Llegada', 'check_out_time' => 'Salida', 'is_active' => 'Activo');
    public $encabezado_tabla = array('Selección', 'Hotel', 'Ruta', 'Llegada', 'Salida', 'Activo');

    protected static function boot()
    {
        parent::boot();
        static::saving(function ($site) {
            if (Auth::check()) {
                if ($site->exists && (int)$site->getOriginal('empresa_id') !== (int)Auth::user()->empresa_id) abort(403);
                $site->empresa_id = Auth::user()->empresa_id;
            }
            $validator = \Validator::make($site->getAttributes(), array(
                'empresa_id' => 'required|integer|exists:core_empresas,id|unique:pw_hotel_sites,empresa_id,' . ($site->id ?: 'NULL'),
                'name' => 'required|string|max:255',
                'booking_slug' => 'required|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/|max:100|unique:pw_hotel_sites,booking_slug,' . ($site->id ?: 'NULL'),
                'check_in_time' => 'required|date_format:H:i',
                'check_out_time' => 'required|date_format:H:i',
                'max_nights' => 'required|integer|min:1|max:365',
                'is_active' => 'required|boolean',
                'terms' => 'required|string|max:10000',
            ));
            if ($validator->fails()) throw new \Illuminate\Validation\ValidationException($validator);
        });
    }

    protected static function listQuery($search)
    {
        return parent::listQuery($search)->where('empresa_id', Auth::check() ? Auth::user()->empresa_id : 0);
    }

    public static function opciones_campo_select()
    {
        return static::where('empresa_id', Auth::check() ? Auth::user()->empresa_id : 0)->lists('name', 'id')->all();
    }

    public function validar_eliminacion($id)
    {
        return 'Desactive el sitio para conservar el historial de reservas y sus bloques.';
    }
}
