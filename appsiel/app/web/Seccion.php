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

    public static function validationRules($id = null)
    {
        return array(
            'nombre' => 'required|string|max:255',
            'descripcion' => 'required|string|max:255',
            'codigo' => 'required|in:' . implode(',', array_keys(SectionCatalog::definitions())) . '|unique:pw_seccion,codigo,' . ($id ?: 'NULL'),
            'tipo' => 'required|in:ESTANDAR,GENERICO',
            'is_active' => 'required|boolean',
            'orden' => 'required|integer|min:0',
            'preview' => 'string|max:255',
        );
    }

    protected static function boot()
    {
        parent::boot();
        static::saving(function ($section) {
            $rules = static::validationRules($section->id);
            if (is_null($section->preview)) unset($rules['preview']);
            $validator = \Validator::make($section->getAttributes(), $rules);
            if ($validator->fails()) throw new \Illuminate\Validation\ValidationException($validator);
        });
    }

    public function validar_datos_creacion($request, $controller)
    {
        $this->validateRequest($request, $controller);
    }

    public function validar_datos_actualizacion($request, $controller, $id)
    {
        $this->validateRequest($request, $controller, $id);
    }

    private function validateRequest($request, $controller, $id = null)
    {
        $rules = static::validationRules($id);
        if ($request->file('preview')) {
            // Laravel 5.2 no incluye WEBP en la regla image; mimes verifica el contenido.
            $rules['preview'] = 'mimes:png,jpg,jpeg,gif,webp|max:2048';
        } elseif (is_null($request->input('preview'))) {
            unset($rules['preview']);
        }
        $controller->validate($request, $rules, array(
            'codigo.unique' => 'Este componente ya tiene una sección en el catálogo.',
            'codigo.in' => 'Seleccione un componente válido del catálogo.',
            'orden.integer' => 'El orden debe ser un número entero.',
            'orden.min' => 'El orden no puede ser negativo.',
            'preview.mimes' => 'La vista previa debe ser PNG, JPG, GIF o WEBP.',
            'preview.max' => 'La vista previa no puede superar 2 MB.',
        ));
    }

    public function setPreviewAttribute($value)
    {
        // El CRUD guarda los archivos después de persistir los campos del formulario.
        if ($value instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) return;
        $this->attributes['preview'] = $value;
    }

    public function almacenar_imagenes($request, $ruta, $modo = null)
    {
        return (new \App\PaginaWeb\Services\SectionPreviewService)->store($this, $request->file('preview'));
    }

    public function get_campos_adicionales_edit($fields, $record)
    {
        foreach ($fields as &$field) {
            if ($field['name'] === 'preview' && $field['tipo'] === 'imagen') {
                $field['value'] = $record->preview ? asset($record->preview) : '';
            }
        }
        return $fields;
    }

    public function show_adicional($fields, $record)
    {
        foreach ($fields as &$field) {
            if ($field['name'] === 'preview' && $field['tipo'] === 'imagen') {
                $field['value'] = $record->preview ? '<img src="' . e(asset($record->preview)) . '" alt="Vista previa" style="max-height:160px;max-width:100%">' : '';
            }
        }
        return $fields;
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
