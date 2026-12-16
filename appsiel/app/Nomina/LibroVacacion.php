<?php

namespace App\Nomina;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Support\Facades\DB;

class LibroVacacion extends Model
{
	protected $table = 'nom_libro_vacaciones';

	// novedad_tnl_id se llena desde Programación de vacaciones
	protected $fillable = ['nom_contrato_id', 'nom_doc_encabezado_id', 'novedad_tnl_id', 'periodo_pagado_desde', 'periodo_pagado_hasta', 'periodo_disfrute_vacacion_desde', 'periodo_disfrute_vacacion_hasta', 'dias_pagados', 'dias_compensados', 'dias_disfrutados', 'dias_no_habiles', 'valor_vacaciones', 'periodo_causado_previsto_desde', 'periodo_causado_previsto_hasta', 'fecha_aviso', 'soporte_compensacion', 'soporte_anticipo'];

	public $encabezado_tabla = ['<i style="font-size: 20px;" class="fa fa-check-square-o"></i>', 'Empleado', 'Doc. Nómina', 'Pagada desde', 'Pagada hasta', 'Disfrutada desde', 'Disfrutada hasta', 'd. pagados', 'd. compensados', 'd. disfrutados', 'd. No háb.', 'Valor', 'Ingreso', 'Situación'];

	public $urls_acciones = '{"create":"web/create","edit":"web/id_fila/edit","show":"web/id_fila"}';

    protected static function boot()
    {
        parent::boot();
        static::saving(function ($libro) {
            if ((int)$libro->novedad_tnl_id === 0) { $libro->novedad_tnl_id = null; }
        });
        foreach (['created','updated','deleted'] as $evento) {
            static::$evento(function ($libro) use ($evento) {
                if (!\Illuminate\Support\Facades\Schema::hasTable('nom_libro_vacaciones_auditoria')) { return; }
                DB::table('nom_libro_vacaciones_auditoria')->insert([
                    'libro_id'=>$libro->id, 'usuario_id'=>\Illuminate\Support\Facades\Auth::id(), 'accion'=>$evento,
                    'antes'=>$evento === 'created' ? null : json_encode($libro->getOriginal()),
                    'despues'=>$evento === 'deleted' ? null : json_encode($libro->getAttributes()),
                    'created_at'=>date('Y-m-d H:i:s'),
                ]);
            });
        }
    }

    // El formulario directo solo administra referencias. Los pagos se generan desde nómina.
    public function get_campos_adicionales_create($campos)
    {
        return $this->camposReferencia($campos);
    }

    public function get_campos_adicionales_edit($campos, $registro)
    {
        return $this->camposReferencia($campos, $registro);
    }

    protected function camposReferencia($campos, $registro = null)
    {
        $existentes = array_column($campos, 'name');
        foreach (['periodo_causado_previsto_desde'=>'Período causado previsto desde',
            'periodo_causado_previsto_hasta'=>'Período causado previsto hasta'] as $nombre=>$descripcion) {
            if (in_array($nombre, $existentes, true)) { continue; }
            $campos[] = ['id'=>0,'name'=>$nombre,'descripcion'=>$descripcion,'tipo'=>'fecha',
                'requerido'=>1,'editable'=>1,'unico'=>0,'value'=>$registro ? $registro->$nombre : null,
                'opciones'=>[], 'atributos'=>['required'=>'required']];
        }
        return $campos;
    }

    public function validar_datos_creacion($request, $controller)
    {
        $this->validarReferencia($request, $controller);
    }

    public function validar_datos_actualizacion($request, $controller, $id)
    {
        $libro = static::findOrFail($id);
        if ($libro->nom_doc_encabezado_id > 0 || $libro->novedad_tnl_id > 0) {
            $request->merge(['libro_protegido'=>'bloqueado']);
            $controller->validate($request, ['libro_protegido'=>'in:editable'], ['libro_protegido.in'=>'Modifique las vacaciones desde su programación o retire su liquidación; el libro no se sobrescribe.']);
        }
        $this->validarReferencia($request, $controller);
    }

    protected function validarReferencia($request, $controller)
    {
        $controller->validate($request, [
            'nom_contrato_id'=>'required|exists:nom_contratos,id',
            'nom_doc_encabezado_id'=>'in:0', 'novedad_tnl_id'=>'in:0',
            'dias_pagados'=>'in:0','dias_compensados'=>'in:0','dias_disfrutados'=>'in:0',
            'dias_no_habiles'=>'in:0','valor_vacaciones'=>'in:0',
            'periodo_causado_previsto_desde'=>'required|date_format:Y-m-d',
            'periodo_causado_previsto_hasta'=>'required|date_format:Y-m-d|after:periodo_causado_previsto_desde',
        ]);
        $request->merge(['nom_doc_encabezado_id'=>0,'novedad_tnl_id'=>null,'dias_pagados'=>0,
            'dias_compensados'=>0,'dias_disfrutados'=>0,'dias_no_habiles'=>0,'valor_vacaciones'=>0,
            'periodo_pagado_desde'=>'0000-00-00','periodo_pagado_hasta'=>'0000-00-00']);
    }

    public function validar_eliminacion($id)
    {
        $libro = static::findOrFail($id);
        return ($libro->nom_doc_encabezado_id > 0 || $libro->novedad_tnl_id > 0)
            ? 'El registro pertenece a una programación o liquidación; retire desde el proceso de origen.' : 'ok';
    }

    public function eliminar_con_dependencias()
    {
        return \App\Nomina\Services\OperacionVacaciones::contrato($this->nom_contrato_id, function () {
            if ($this->validar_eliminacion($this->id) !== 'ok') { throw new \RuntimeException('El libro pertenece a un proceso de nómina.'); }
            $this->delete();
        });
    }

    public static function reserva_para_programacion($contratoId, $fechaInicio)
    {
        // Las referencias no son pagos históricos. Reutilizarlas al programar
        // evita duplicar el libro y conserva el período indicado por el usuario.
        $reservas = static::where('nom_contrato_id', $contratoId)
            ->where('nom_doc_encabezado_id', 0)
            ->where('periodo_disfrute_vacacion_desde', $fechaInicio)
            ->where(function ($query) { $query->whereNull('novedad_tnl_id')->orWhere('novedad_tnl_id', 0); })
            ->lockForUpdate()->get()->filter(function ($fila) {
                return !empty($fila->periodo_causado_previsto_desde) || !empty($fila->periodo_causado_previsto_hasta);
            });
        if ($reservas->count() > 1) {
            throw new \RuntimeException('Hay varias referencias de período causado para esta programación de vacaciones.');
        }
        return $reservas->first();
    }

	public static function consultar_registros($nro_registros, $search)
	{
		return LibroVacacion::leftJoin('nom_contratos', 'nom_contratos.id', '=', 'nom_libro_vacaciones.nom_contrato_id')
			->leftJoin('core_terceros', 'core_terceros.id', '=', 'nom_contratos.core_tercero_id')
			->leftJoin('nom_doc_encabezados', 'nom_doc_encabezados.id', '=', 'nom_libro_vacaciones.nom_doc_encabezado_id')
			->leftJoin('core_tipos_docs_apps', 'core_tipos_docs_apps.id', '=', 'nom_doc_encabezados.core_tipo_doc_app_id')
            ->select(
				'core_terceros.descripcion AS campo1',
				DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",nom_doc_encabezados.consecutivo, " - ",nom_doc_encabezados.descripcion) AS campo2'),
				'nom_libro_vacaciones.periodo_pagado_desde AS campo3',
				'nom_libro_vacaciones.periodo_pagado_hasta AS campo4',
				'nom_libro_vacaciones.periodo_disfrute_vacacion_desde AS campo5',
				'nom_libro_vacaciones.periodo_disfrute_vacacion_hasta AS campo6',
				'nom_libro_vacaciones.dias_pagados AS campo7',
				'nom_libro_vacaciones.dias_compensados AS campo8',
				'nom_libro_vacaciones.dias_disfrutados AS campo9',
				'nom_libro_vacaciones.dias_no_habiles AS campo10',
				'nom_libro_vacaciones.valor_vacaciones AS campo11',
				'nom_contratos.fecha_ingreso AS campo12',
                DB::raw("CASE WHEN nom_libro_vacaciones.nom_doc_encabezado_id > 0 THEN 'Liquidado' WHEN nom_libro_vacaciones.novedad_tnl_id > 0 THEN 'Programado' ELSE 'Referencia' END AS campo13"),
                'nom_libro_vacaciones.id AS campo14'
			)

            ->where('core_terceros.core_empresa_id', \Illuminate\Support\Facades\Auth::user()->empresa_id)
            ->where(function ($query) use ($search) { $query->where("core_terceros.descripcion", "LIKE", "%$search%")
			->orWhere("nom_doc_encabezados.descripcion", "LIKE", "%$search%")
			->orWhere("core_tipos_docs_apps.prefijo", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.periodo_pagado_desde", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.periodo_pagado_hasta", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.periodo_disfrute_vacacion_desde", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.periodo_disfrute_vacacion_hasta", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.dias_pagados", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.dias_compensados", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.dias_disfrutados", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.dias_no_habiles", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.valor_vacaciones", "LIKE", "%$search%"); })
			->orderBy('nom_libro_vacaciones.created_at', 'DESC')
			->paginate($nro_registros);
	}

	public static function sqlString($search)
	{
		$string = LibroVacacion::leftJoin('nom_contratos', 'nom_contratos.id', '=', 'nom_libro_vacaciones.nom_contrato_id')
			->leftJoin('core_terceros', 'core_terceros.id', '=', 'nom_contratos.core_tercero_id')
			->leftJoin('nom_doc_encabezados', 'nom_doc_encabezados.id', '=', 'nom_libro_vacaciones.nom_doc_encabezado_id')
			->leftJoin('core_tipos_docs_apps', 'core_tipos_docs_apps.id', '=', 'nom_doc_encabezados.core_tipo_doc_app_id')
            ->select(
				'core_terceros.descripcion AS EMPLEADO',
				DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",nom_doc_encabezados.consecutivo, " - ",nom_doc_encabezados.descripcion) AS DOCUMENTO'),
				'nom_libro_vacaciones.periodo_pagado_desde AS PAGADA_DESDE',
				'nom_libro_vacaciones.periodo_pagado_hasta AS PAGADA_HASTA',
				'nom_libro_vacaciones.periodo_disfrute_vacacion_desde AS DISFRUTADA_DESDE',
				'nom_libro_vacaciones.periodo_disfrute_vacacion_hasta AS DISFRUTADA_HASTA',
				'nom_libro_vacaciones.dias_pagados AS D_PAGADOS',
				'nom_libro_vacaciones.dias_compensados AS D_COMPENSADOS',
				'nom_libro_vacaciones.dias_disfrutados AS D_DISFRUTADOS',
				'nom_libro_vacaciones.dias_no_habiles AS D_NO_HÁB.',
				'nom_libro_vacaciones.valor_vacaciones AS VALOR',
                'nom_contratos.fecha_ingreso AS FECHA_INGRESO',
                'nom_libro_vacaciones.periodo_causado_previsto_desde AS PERIODO_PREVISTO_DESDE',
                'nom_libro_vacaciones.periodo_causado_previsto_hasta AS PERIODO_PREVISTO_HASTA',
                'nom_libro_vacaciones.fecha_aviso AS FECHA_AVISO',
                'nom_libro_vacaciones.soporte_compensacion AS SOPORTE_COMPENSACION',
                'nom_libro_vacaciones.soporte_anticipo AS SOPORTE_ANTICIPO',
                DB::raw("CASE WHEN nom_libro_vacaciones.nom_doc_encabezado_id > 0 THEN 'Liquidado' WHEN nom_libro_vacaciones.novedad_tnl_id > 0 THEN 'Programado' ELSE 'Referencia' END AS SITUACION")
			)

            ->where('core_terceros.core_empresa_id', \Illuminate\Support\Facades\Auth::user()->empresa_id)
            ->where(function ($query) use ($search) { $query->where("core_terceros.descripcion", "LIKE", "%$search%")
			->orWhere("nom_doc_encabezados.descripcion", "LIKE", "%$search%")
			->orWhere("core_tipos_docs_apps.prefijo", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.periodo_pagado_desde", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.periodo_pagado_hasta", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.periodo_disfrute_vacacion_desde", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.periodo_disfrute_vacacion_hasta", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.dias_pagados", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.dias_compensados", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.dias_disfrutados", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.dias_no_habiles", "LIKE", "%$search%")
			->orWhere("nom_libro_vacaciones.valor_vacaciones", "LIKE", "%$search%"); })
			->orderBy('nom_libro_vacaciones.created_at', 'DESC')
			;
        $sql = $string->toSql();
        foreach ($string->getBindings() as $binding) {
            $pos = strpos($sql, '?');
            $sql = substr_replace($sql, DB::connection()->getPdo()->quote((string)$binding), $pos, 1);
        }
        return $sql;
	}

	//Titulo para la exportación en PDF y EXCEL
	public static function tituloExport()
	{
		return "LISTADO DE LIBRO VACACIÓN";
	}

	public static function opciones_campo_select()
	{
		$opciones = LibroVacacion::where('nom_libro_vacaciones.estado', 'Activo')
			->select('nom_libro_vacaciones.id', 'nom_libro_vacaciones.descripcion')
			->get();

		$vec[''] = '';
		foreach ($opciones as $opcion) {
			$vec[$opcion->id] = $opcion->descripcion;
		}

		return $vec;
	}
}
