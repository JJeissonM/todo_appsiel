<?php

namespace App\Nomina;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class ContabilizacionProceso extends Model
{
    protected $table = 'nom_contabilizaciones_procesos'; 

    // proceso_contabilizado: { documento_nomina | provision_prestaciones_sociales | planilla_integrada }

    protected $fillable = [ 'core_tipo_transaccion_id', 'core_tipo_doc_app_id', 'consecutivo', 'fecha', 'core_empresa_id', 'descripcion', 'proceso_contabilizado', 'estado', 'creado_por', 'modificado_por' ];

    public $encabezado_tabla = ['<i style="font-size: 20px;" class="fa fa-check-square-o"></i>', 'Fecha', 'Documento', 'Proceso', 'Detalle', 'Estado'];

    public function tipo_transaccion()
    {
        return $this->belongsTo('App\Sistema\TipoTransaccion', 'core_tipo_transaccion_id');
    }

    public function tipo_documento_app()
    {
        return $this->belongsTo('App\Core\TipoDocApp', 'core_tipo_doc_app_id');
    }

    public static function opciones_contabilizados($proceso)
    {
        $registros = static::join('contab_doc_encabezados as documento', function ($join) {
            $join->on('documento.core_empresa_id', '=', 'nom_contabilizaciones_procesos.core_empresa_id')
                ->on('documento.core_tipo_transaccion_id', '=', 'nom_contabilizaciones_procesos.core_tipo_transaccion_id')
                ->on('documento.core_tipo_doc_app_id', '=', 'nom_contabilizaciones_procesos.core_tipo_doc_app_id')
                ->on('documento.consecutivo', '=', 'nom_contabilizaciones_procesos.consecutivo');
        })->where('nom_contabilizaciones_procesos.core_empresa_id', Auth::user()->empresa_id)
            ->whereIn('nom_contabilizaciones_procesos.proceso_contabilizado', $proceso === 'provision_prestaciones_sociales'
                ? [$proceso, \App\Nomina\Services\ContabilizacionComplementoProvision::PROCESO] : [$proceso])
            ->where('nom_contabilizaciones_procesos.estado', 'Activo')->where('documento.estado', 'Activo')
            ->select('nom_contabilizaciones_procesos.*')->with('tipo_documento_app')
            ->orderBy('nom_contabilizaciones_procesos.fecha', 'DESC')->get();
        $opciones = ['' => 'Seleccione el documento contabilizado'];
        foreach ($registros as $registro) {
            $prefijo = $registro->tipo_documento_app ? $registro->tipo_documento_app->prefijo : '';
            $opciones[$registro->id] = $prefijo . ' ' . $registro->consecutivo . ' — ' . $registro->fecha
                . ($registro->proceso_contabilizado === \App\Nomina\Services\ContabilizacionComplementoProvision::PROCESO ? ' — Complemento' : '');
        }
        return $opciones;
    }

    public static function consultar_registros($nro_registros, $search)
    {
        return ContabilizacionProceso::leftJoin('core_tipos_docs_apps', 'core_tipos_docs_apps.id', '=', 'nom_contabilizaciones_procesos.core_tipo_doc_app_id')
            ->leftJoin('core_empresas', 'core_empresas.id', '=', 'nom_contabilizaciones_procesos.core_empresa_id')
            ->where('nom_contabilizaciones_procesos.core_empresa_id', Auth::user()->empresa_id)
            ->select(
                'nom_contabilizaciones_procesos.fecha AS campo1',
                DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",nom_contabilizaciones_procesos.consecutivo) AS campo2'),
                'nom_contabilizaciones_procesos.proceso_contabilizado AS campo4',
                'nom_contabilizaciones_procesos.descripcion AS campo5',
                'nom_contabilizaciones_procesos.estado AS campo6',
                'nom_contabilizaciones_procesos.id AS campo7'
            )
            ->where(function ($query) use ($search) {
                $query->where("nom_contabilizaciones_procesos.fecha", "LIKE", "%$search%")
                    ->orWhere(DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",nom_contabilizaciones_procesos.consecutivo)'), "LIKE", "%$search%")
                    ->orWhere("nom_contabilizaciones_procesos.descripcion", "LIKE", "%$search%")
                    ->orWhere("nom_contabilizaciones_procesos.proceso_contabilizado", "LIKE", "%$search%")
                    ->orWhere("nom_contabilizaciones_procesos.estado", "LIKE", "%$search%");
            })
            ->orderBy('nom_contabilizaciones_procesos.created_at', 'DESC')
            ->paginate($nro_registros);
    }

    public static function sqlString($search)
    {
        $string = ContabilizacionProceso::leftJoin('core_tipos_docs_apps', 'core_tipos_docs_apps.id', '=', 'nom_contabilizaciones_procesos.core_tipo_doc_app_id')
            ->leftJoin('core_empresas', 'core_empresas.id', '=', 'nom_contabilizaciones_procesos.core_empresa_id')
            ->where('nom_contabilizaciones_procesos.core_empresa_id', Auth::user()->empresa_id)
            ->select(
                'nom_contabilizaciones_procesos.fecha AS FECHA',
                DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",nom_contabilizaciones_procesos.consecutivo) AS DOCUMENTO'),
                'nom_contabilizaciones_procesos.proceso_contabilizado AS PROCESO_CONTABILIZADO',
                'nom_contabilizaciones_procesos.descripcion AS DETALLE',
                'nom_contabilizaciones_procesos.estado AS ESTADO'
            )
            ->where(function ($query) use ($search) {
                $query->where("nom_contabilizaciones_procesos.fecha", "LIKE", "%$search%")
                    ->orWhere(DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",nom_contabilizaciones_procesos.consecutivo)'), "LIKE", "%$search%")
                    ->orWhere("nom_contabilizaciones_procesos.descripcion", "LIKE", "%$search%")
                    ->orWhere("nom_contabilizaciones_procesos.proceso_contabilizado", "LIKE", "%$search%")
                    ->orWhere("nom_contabilizaciones_procesos.estado", "LIKE", "%$search%");
            })
            ->orderBy('nom_contabilizaciones_procesos.created_at', 'DESC');
        $bindings = $string->getBindings();
        $sql = $string->toSql();
        $pdo = DB::connection()->getPdo();
        return preg_replace_callback('/\?/', function () use (&$bindings, $pdo) {
            $value = array_shift($bindings);
            return is_int($value) ? (string)$value : $pdo->quote($value);
        }, $sql);
    }

    //Titulo para la exportación en PDF y EXCEL
    public static function tituloExport()
    {
        return "LISTADO DE PROCESOS CONTABILIZADOS";
    }
}
