<?php

namespace App\Nomina;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PrestacionesLiquidadas extends Model
{
    protected $table = 'nom_prestaciones_liquidadas';
	
	protected $fillable = ['nom_doc_encabezado_id', 'nom_contrato_id', 'fecha_final_promedios', 'prestaciones_liquidadas', 'datos_liquidacion'];

	public $encabezado_tabla = ['<i style="font-size: 20px;" class="fa fa-check-square-o"></i>','Documento', 'Empleado', 'Fecha final promedios'];

	public $urls_acciones = '{"show":"nom_prestaciones_liquidadas_show/id_fila"}';

	public static function get_prestaciones_desde_json( $prestaciones_liquidadas )
	{
		$prestaciones = json_decode( $prestaciones_liquidadas );

		if ( is_null( $prestaciones ) )
		{
			return [];
		}

		if ( is_array( $prestaciones ) )
		{
			return $prestaciones;
		}

		return array_values( (array)$prestaciones );
	}

	public static function existe_prestacion_liquidada( $nom_doc_encabezado_id, $nom_contrato_id, $prestacion )
	{
		$registros = PrestacionesLiquidadas::where(
													['nom_doc_encabezado_id' => $nom_doc_encabezado_id ] +
													['nom_contrato_id' => $nom_contrato_id ]
												)
										->get();

		foreach ( $registros as $registro )
		{
			foreach ( self::get_prestaciones_desde_json( $registro->prestaciones_liquidadas ) as $prestacion_liquidada )
			{
				if ( isset($prestacion_liquidada->prestacion) && $prestacion_liquidada->prestacion == $prestacion )
				{
					return true;
				}
			}
		}

		return false;
	}

	public static function retirar_prestacion( $nom_doc_encabezado_id, $nom_contrato_id, $prestacion )
	{
		$registros = PrestacionesLiquidadas::where(
													['nom_doc_encabezado_id' => $nom_doc_encabezado_id ] +
													['nom_contrato_id' => $nom_contrato_id ]
												)
										->get();

		foreach ( $registros as $registro )
		{
			$prestaciones = self::get_prestaciones_desde_json( $registro->prestaciones_liquidadas );
			$prestaciones_restantes = [];

			foreach ( $prestaciones as $prestacion_liquidada )
			{
				if ( isset($prestacion_liquidada->prestacion) && $prestacion_liquidada->prestacion == $prestacion )
				{
					continue;
				}

				$prestaciones_restantes[] = $prestacion_liquidada;
			}

			if ( count($prestaciones_restantes) == count($prestaciones) )
			{
				continue;
			}

			if ( empty($prestaciones_restantes) )
			{
				$registro->delete();
				continue;
			}

			$registro->prestaciones_liquidadas = json_encode( array_values($prestaciones_restantes) );
			$registro->save();
		}
	}

	/**
	 * Indica si una prestación fue liquidada por terminación de contrato
	 * dentro del periodo que se está consolidando.
	 *
	 * Se consulta nom_prestaciones_liquidadas, y no solamente los registros
	 * del documento, para que retirar una prestación también retire la señal
	 * de cierre del consolidado.
	 */
	public static function existe_prestacion_terminacion_entre_fechas(
		$nom_contrato_id,
		$prestacion,
		$fecha_inicial,
		$fecha_final
	) {
		$registros = self::join(
								'nom_doc_encabezados',
								'nom_doc_encabezados.id',
								'=',
								'nom_prestaciones_liquidadas.nom_doc_encabezado_id'
							)
							->where('nom_prestaciones_liquidadas.nom_contrato_id', $nom_contrato_id)
							->whereIn('nom_doc_encabezados.tipo_liquidacion', ['terminacion_contrato', 'liquidacion_contrato'])
							->whereBetween(
								'nom_prestaciones_liquidadas.fecha_final_promedios',
								[$fecha_inicial, $fecha_final]
							)
							->select('nom_prestaciones_liquidadas.prestaciones_liquidadas')
							->get();

		foreach ($registros as $registro)
		{
			foreach (self::get_prestaciones_desde_json($registro->prestaciones_liquidadas) as $prestacion_liquidada)
			{
				if (isset($prestacion_liquidada->prestacion)
					&& $prestacion_liquidada->prestacion == $prestacion)
				{
					return true;
				}
			}
		}

		return false;
	}

	public static function consultar_registros($nro_registros, $search)
	{
	    return PrestacionesLiquidadas::leftJoin('nom_doc_encabezados','nom_doc_encabezados.id','=','nom_prestaciones_liquidadas.nom_doc_encabezado_id')
	    							->leftJoin('core_tipos_docs_apps', 'core_tipos_docs_apps.id', '=', 'nom_doc_encabezados.core_tipo_doc_app_id')
            						->leftJoin('nom_contratos','nom_contratos.id','=','nom_prestaciones_liquidadas.nom_contrato_id')
	    							->leftJoin('core_terceros','core_terceros.id','=','nom_contratos.core_tercero_id')
	    							->select(
	    										DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",nom_doc_encabezados.consecutivo, " - ",nom_doc_encabezados.descripcion) AS campo1'),
	    										'core_terceros.descripcion AS campo2',
	    										'nom_prestaciones_liquidadas.fecha_final_promedios AS campo3',
	    										'nom_prestaciones_liquidadas.id AS campo4')
						            ->where("core_terceros.numero_identificacion", "LIKE", "%$search%")
						            ->orWhere("core_terceros.descripcion", "LIKE", "%$search%")
						            ->orWhere("nom_prestaciones_liquidadas.fecha_final_promedios", "LIKE", "%$search%")
						            ->orWhere("nom_prestaciones_liquidadas.prestaciones_liquidadas", "LIKE", "%$search%")
	    							->orderBy( 'nom_doc_encabezados.fecha', 'DESC')
	    							->paginate($nro_registros);

	}
	public static function sqlString($search)
	{
	    $string = PrestacionesLiquidadas::leftJoin('nom_doc_encabezados','nom_doc_encabezados.id','=','nom_prestaciones_liquidadas.nom_doc_encabezado_id')
	    							->leftJoin('nom_contratos','nom_contratos.id','=','nom_prestaciones_liquidadas.nom_contrato_id')
	    							->leftJoin('core_terceros','core_terceros.id','=','nom_contratos.core_tercero_id')
	    							->select(
	    										'nom_doc_encabezados.descripcion AS DOCUMENTO_NOMINA',
	    										'core_terceros.descripcion AS EMPLEADO',
	    										'core_terceros.numero_identificacion AS NUMERO_IDENTIFICACION',
	    										'nom_prestaciones_liquidadas.fecha_final_promedios AS FECHA_FINAL_PROMEDIOS',
	    										'nom_prestaciones_liquidadas.prestaciones_liquidadas AS PRESTACIONES',
	    										'nom_prestaciones_liquidadas.id AS ID')
	    							->orderBy( 'nom_doc_encabezados.fecha', 'DESC')
	    							->toSql();
	    return str_replace('?', '""%' . $search . '%""', $string);
	}
    
    public static function tituloExport()
    {
        return "LISTADO DE PRESTACIONE LIQUIDADAS";
    }

	public static function opciones_campo_select()
    {
        $opciones = PrestacionesLiquidadas::where('nom_prestaciones_liquidadas.estado','Activo')
                    ->select('nom_prestaciones_liquidadas.id','nom_prestaciones_liquidadas.descripcion')
                    ->get();

        $vec['']='';
        foreach ($opciones as $opcion)
        {
            $vec[$opcion->id] = $opcion->descripcion;
        }

        return $vec;
    }
}
