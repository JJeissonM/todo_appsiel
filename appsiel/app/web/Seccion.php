<?php

namespace App\web;

use App\PaginaWeb\CmsRecord;
use App\PaginaWeb\Services\SectionCatalog;

class Seccion extends CmsRecord
{
    protected $table = 'pw_seccion';
    public $urls_acciones = '{"create":"web/create","edit":"web/id_fila/edit","show":"web/id_fila","eliminar":"pagina_web/catalogos/secciones/id_fila/eliminar"}';
    protected $fillable = array('nombre', 'descripcion', 'preview', 'tipo', 'codigo', 'is_active', 'orden');
    protected static $listColumns = array('nombre' => 'Nombre', 'codigo' => 'Componente', 'is_active' => 'Activa', 'orden' => 'Orden');
    public $encabezado_tabla = array('Selección', 'Nombre', 'Componente', 'Activa', 'Orden');

    protected static function boot()
    {
        parent::boot();
        static::saving(function ($section) {
            $rules = array(
                'nombre' => 'required|string|max:255',
                'descripcion' => 'required|string|max:255',
                'codigo' => 'required|in:' . implode(',', array_keys(SectionCatalog::definitions())) . '|unique:pw_seccion,codigo,' . ($section->id ?: 'NULL'),
                'tipo' => 'required|in:ESTANDAR,GENERICO',
                'is_active' => 'required|boolean',
                'orden' => 'required|integer|min:0',
                'preview' => 'string|max:255',
            );
            $validator = \Validator::make($section->getAttributes(), $rules);
            if ($validator->fails()) throw new \Illuminate\Validation\ValidationException($validator);
        });
    }

    public function widgets() { return $this->hasMany(Widget::class, 'seccion_id'); }

    public function validar_eliminacion($id)
    {
        return Widget::where('seccion_id', $id)->exists() ? 'La sección tiene bloques asociados. Puede desactivarla.' : 'ok';
    }

    public static function opciones_campo_select()
    {
        return static::where('is_active', 1)->orderBy('orden')->lists('nombre', 'id')->all();
    }
}
