<?php

namespace App\PaginaWeb;

use Illuminate\Database\Eloquent\Model;

abstract class CmsRecord extends Model
{
    public $urls_acciones = '{"create":"web/create","edit":"web/id_fila/edit","show":"web/id_fila"}';
    protected static $listColumns = array();

    protected static function listQuery($search)
    {
        $query = static::query();
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                foreach (static::$listColumns as $column => $label) $q->orWhere($column, 'LIKE', '%' . $search . '%');
            });
        }
        $select = array();
        $i = 1;
        foreach (static::$listColumns as $column => $label) $select[] = $column . ' AS campo' . $i++;
        $select[] = 'id AS campo' . $i;
        return $query->select($select);
    }

    public static function consultar_registros($count, $search)
    {
        return static::listQuery($search)->orderBy('id')->paginate($count);
    }

    public static function sqlString($search)
    {
        $columns = array();
        foreach (static::$listColumns as $column => $label) $columns[] = $column . ' AS ' . $label;
        $query = static::listQuery($search)->select($columns);
        $parts = explode('?', $query->toSql());
        $sql = array_shift($parts);
        foreach ($query->getBindings() as $index => $value) {
            $literal = is_null($value) ? 'NULL' : \DB::connection()->getPdo()->quote((string)$value);
            $sql .= $literal . $parts[$index];
        }
        return $sql;
    }
    public static function tituloExport() { return 'GESTOR DE CONTENIDOS'; }
}
