<?php

namespace App\Nomina;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Input;
use App\Nomina\Services\RetiroPersonalizadoNominaService;

class NomDocRegistro extends Model
{
    protected static $valores_cuota_antes_actualizacion = [];

    //protected $table = 'nom_doc_registros';
    protected $fillable = [ 'nom_doc_encabezado_id', 'core_tercero_id', 'nom_contrato_id', 'fecha', 'core_empresa_id', 'porcentaje', 'detalle', 'nom_concepto_id', 'nom_cuota_id', 'nom_prestamo_id', 'novedad_tnl_id', 'orden_trabajo_id', 'cantidad_horas', 'valor_devengo', 'valor_deduccion', 'estado', 'creado_por', 'modificado_por' ];

    public $encabezado_tabla = ['<i style="font-size: 20px;" class="fa fa-check-square-o"></i>', 'Documento', 'Empleado', 'Fecha', 'Detalle', 'Concepto', 'Cod. DIAN', 'Horas', 'Devengo', 'Deducción', 'Estado', 'ID'];

    public $rutas = [
        'create' => 'web',
        'edit' => 'web/id_fila/edit'
    ];

    public $urls_acciones = '{"edit":"web/id_fila/edit","eliminar":"web_eliminar/id_fila"}';

    public function encabezado_documento()
    {
        return $this->belongsTo(NomDocEncabezado::class, 'nom_doc_encabezado_id');
    }

    public function contrato()
    {
        return $this->belongsTo(NomContrato::class, 'nom_contrato_id');
    }

    public function tercero()
    {
        return $this->belongsTo('App\Core\Tercero', 'core_tercero_id');
    }

    public function concepto()
    {
        return $this->belongsTo(NomConcepto::class, 'nom_concepto_id');
    }

    public function cuota()
    {
        return $this->belongsTo(NomCuota::class, 'nom_cuota_id');
    }

    public function prestamo()
    {
        return $this->belongsTo(NomPrestamo::class, 'nom_prestamo_id');
    }

    public function novedad_tnl()
    {
        return $this->belongsTo(NovedadTnl::class, 'novedad_tnl_id');
    }

    /**
     * Los registros generados por cuotas son la unica excepcion de los modos
     * automaticos 3, 4 y 7 que puede modificarse desde el CRUD generico.
     */
    public function es_cuota_editable_desde_crud()
    {
        return !is_null($this->concepto)
            && (int)$this->concepto->modo_liquidacion_id === 3
            && (int)$this->nom_cuota_id > 0
            && !is_null($this->cuota);
    }

    /**
     * Elimina una linea de nomina revirtiendo sus acumulados y recalculando
     * los totales del documento dentro de una misma transaccion.
     */
    public function eliminar_con_dependencias()
    {
        return (new RetiroPersonalizadoNominaService())->retirarRegistro($this);
    }

    public static function consultar_registros($nro_registros, $search)
    {
        return self::aplicar_filtros_index(self::query_listado()
            ->select(
                'nom_doc_encabezados.descripcion AS campo1',
                'core_terceros.descripcion AS campo2',
                'nom_doc_registros.fecha AS campo3',
                'nom_doc_registros.detalle AS campo4',
                'nom_conceptos.descripcion AS campo5',
                'nom_elect_cat_cptos_dian.codigo AS campo6',
                'nom_doc_registros.cantidad_horas AS campo7',
                'nom_doc_registros.valor_devengo AS campo8',
                'nom_doc_registros.valor_deduccion AS campo9',
                'nom_doc_registros.estado AS campo10',
                'nom_doc_registros.id AS campo11',
                'nom_doc_registros.id AS campo12'
            ), $search)
            ->orderBy('nom_doc_registros.created_at', 'DESC')
            ->paginate($nro_registros);
    }

    public static function sqlString($search)
    {
        $query = self::aplicar_filtros_index(self::query_listado()
            ->select(
                'nom_doc_encabezados.descripcion AS DOCUMENTO',
                'core_terceros.descripcion AS EMPLEADO',
                'core_terceros.numero_identificacion AS IDENTIFICACION',
                DB::raw('(SELECT cuenta_bancaria.numero_cuenta
                    FROM compras_proveedores_cuentas_bancarias AS cuenta_bancaria
                    WHERE cuenta_bancaria.tercero_id = nom_doc_registros.core_tercero_id
                    ORDER BY (cuenta_bancaria.estado = \'Activo\') DESC, cuenta_bancaria.id DESC
                    LIMIT 1) AS `Nro. Cuenta`'),
                'nom_doc_registros.fecha AS FECHA',
                'nom_doc_registros.detalle AS DETALLE',
                'nom_conceptos.abreviatura AS ABREVIATURA',
                'nom_conceptos.descripcion AS CONCEPTO',
                'nom_elect_cat_cptos_dian.codigo AS CODIGO_DIAN',
                'nom_doc_registros.cantidad_horas AS HORAS',
                'nom_doc_registros.valor_devengo AS DEVENGO',
                'nom_doc_registros.valor_deduccion AS DEDUCCIÓN',
                'nom_doc_registros.estado AS ESTADO',
                'nom_doc_registros.id AS ID'
            ), $search)
            ->orderBy('nom_doc_registros.created_at', 'DESC');

        return self::sql_con_bindings($query); 
    }

    /**
     * Configuracion del formulario de filtros que se muestra en el index generico.
     */
    public static function get_filtros_avanzados_index()
    {
        $documentos = self::opciones_filtro('nom_doc_encabezados.id', 'nom_doc_encabezados.descripcion');
        // El empleado debe pertenecer al resultado de los demas filtros activos.
        // Si se retira su ultimo registro del documento/concepto, no debe seguir
        // apareciendo solo porque tenga registros historicos en otro documento.
        $empleados = self::opciones_filtro_empleados();
        $conceptos = self::opciones_filtro('nom_conceptos.id', 'nom_conceptos.descripcion');

        return [
            'filtro_documento' => ['label' => 'Documento', 'type' => 'combobox', 'options' => ['' => 'Todos'] + $documentos],
            'filtro_empleado' => ['label' => 'Empleado', 'type' => 'combobox', 'options' => ['' => 'Todos'] + $empleados],
            'filtro_fecha' => ['label' => 'Fecha', 'type' => 'date'],
            'filtro_concepto' => ['label' => 'Concepto', 'type' => 'combobox', 'options' => ['' => 'Todos'] + $conceptos]
        ];
    }

    protected static function query_listado()
    {
        $query = NomDocRegistro::leftJoin('nom_doc_encabezados', 'nom_doc_encabezados.id', '=', 'nom_doc_registros.nom_doc_encabezado_id')
            ->leftJoin('core_terceros', 'core_terceros.id', '=', 'nom_doc_registros.core_tercero_id')
            ->leftJoin('nom_conceptos', 'nom_conceptos.id', '=', 'nom_doc_registros.nom_concepto_id')
            ->leftJoin('nom_elect_cat_cptos_dian', 'nom_elect_cat_cptos_dian.id', '=', 'nom_conceptos.cpto_dian_id');

        if (Auth::check()) {
            $query->where('nom_doc_registros.core_empresa_id', Auth::user()->empresa_id);
        }

        return $query;
    }

    protected static function aplicar_filtros_index($query, $search)
    {
        if ($search !== '') {
            $query->where(function ($subquery) use ($search) {
                $like = '%' . $search . '%';
                $subquery->where('nom_doc_encabezados.descripcion', 'LIKE', $like)
                    ->orWhere('core_terceros.descripcion', 'LIKE', $like)
                    ->orWhere('nom_doc_registros.fecha', 'LIKE', $like)
                    ->orWhere('nom_doc_registros.detalle', 'LIKE', $like)
                    ->orWhere('nom_conceptos.descripcion', 'LIKE', $like)
                    ->orWhere('nom_elect_cat_cptos_dian.codigo', 'LIKE', $like)
                    ->orWhere('nom_doc_registros.valor_devengo', 'LIKE', $like)
                    ->orWhere('nom_doc_registros.valor_deduccion', 'LIKE', $like)
                    ->orWhere('nom_doc_registros.estado', 'LIKE', $like)
                    ->orWhere('nom_doc_registros.id', 'LIKE', $like);
            });
        }

        $filtros = [
            'filtro_documento' => 'nom_doc_registros.nom_doc_encabezado_id',
            'filtro_empleado' => 'nom_doc_registros.core_tercero_id',
            'filtro_fecha' => 'nom_doc_registros.fecha',
            'filtro_concepto' => 'nom_doc_registros.nom_concepto_id'
        ];

        foreach ($filtros as $parametro => $columna) {
            $valor = trim((string) Input::get($parametro, ''));
            if ($valor !== '') {
                $query->where($columna, $valor);
            }
        }

        return $query;
    }

    protected static function opciones_filtro($id, $descripcion)
    {
        return self::query_listado()
            ->whereNotNull($id)
            ->select($id, $descripcion)
            ->distinct()
            ->orderBy($descripcion)
            ->lists($descripcion, $id)
            ->all();
    }

    protected static function opciones_filtro_empleados()
    {
        $query = self::query_listado();
        $filtrosRelacionados = [
            'filtro_documento' => 'nom_doc_registros.nom_doc_encabezado_id',
            'filtro_fecha' => 'nom_doc_registros.fecha',
            'filtro_concepto' => 'nom_doc_registros.nom_concepto_id'
        ];

        foreach ($filtrosRelacionados as $parametro => $columna) {
            $valor = trim((string) Input::get($parametro, ''));
            if ($valor !== '') {
                $query->where($columna, $valor);
            }
        }

        return $query
            ->whereNotNull('core_terceros.id')
            ->select('core_terceros.id', 'core_terceros.descripcion')
            ->distinct()
            ->orderBy('core_terceros.descripcion')
            ->lists('core_terceros.descripcion', 'core_terceros.id')
            ->all();
    }

    protected static function sql_con_bindings($query)
    {
        $sql = $query->toSql();
        $pdo = DB::connection()->getPdo();

        foreach ($query->getBindings() as $binding) {
            $valor = is_numeric($binding) ? $binding : $pdo->quote($binding);
            $sql = preg_replace('/\?/', $valor, $sql, 1);
        }

        return $sql;
    }

    //Titulo para la exportación en PDF y EXCEL
    public static function tituloExport()
    {
        return "LISTADO DE REGISTROS DOCUMENTOS NOMINA";
    }


    /*
        No se usan filtros por Agrupación y Contaro al mismom tiempo 
    */
    public static function listado_acumulados($fecha_desde, $fecha_hasta, $nom_agrupacion_id, $nom_contrato_id, $nom_concepto_id)
    {
        $array_wheres = [ [ 'nom_doc_registros.core_empresa_id', '=', Auth::user()->empresa_id ] ];
        
        if ( $nom_agrupacion_id != 0 )
        {
            $array_wheres = array_merge( $array_wheres, [[ 'nom_agrupacion_tiene_conceptos.nom_agrupacion_id', '=', $nom_agrupacion_id ]] );
        }
        
        if ( $nom_contrato_id != 0 )
        {
            $array_wheres = array_merge( $array_wheres, [[ 'nom_doc_registros.nom_contrato_id', '=', $nom_contrato_id ]] );
        }
        
        if ( $nom_concepto_id != 0 )
        {
            $array_wheres = array_merge( $array_wheres, [
                                                            [ 'nom_doc_registros.nom_concepto_id', '=', $nom_concepto_id ]
                                                        ] );
        }
        
        return NomDocRegistro::leftJoin('nom_agrupacion_tiene_conceptos', 'nom_agrupacion_tiene_conceptos.nom_concepto_id', '=', 'nom_doc_registros.nom_concepto_id')
                            ->where( $array_wheres )
                            ->whereBetween('nom_doc_registros.fecha', [ $fecha_desde, $fecha_hasta ] )
                            ->select('nom_doc_registros.id', 'nom_doc_registros.nom_doc_encabezado_id', 'nom_doc_registros.core_tercero_id', 'nom_doc_registros.nom_contrato_id', 'nom_doc_registros.fecha', 'nom_doc_registros.core_empresa_id', 'nom_doc_registros.porcentaje', 'nom_doc_registros.detalle', 'nom_doc_registros.nom_concepto_id', 'nom_doc_registros.nom_cuota_id', 'nom_doc_registros.nom_prestamo_id', 'nom_doc_registros.novedad_tnl_id', 'nom_doc_registros.cantidad_horas', 'nom_doc_registros.valor_devengo', 'nom_doc_registros.valor_deduccion', 'nom_doc_registros.estado', 'nom_doc_registros.creado_por', 'nom_doc_registros.modificado_por')
                            ->distinct('nom_doc_registros.id')
                            ->get();
    }


    public static function listado_acumulados_documento( $nom_doc_encabezado_id, $nom_agrupacion_id, $nom_contrato_id, $nom_concepto_id)
    {
        $array_wheres = [ [ 'nom_doc_registros.core_empresa_id', '=', Auth::user()->empresa_id ] ];

        $array_wheres = array_merge( $array_wheres, [[ 'nom_doc_registros.nom_doc_encabezado_id', '=', $nom_doc_encabezado_id ]] );
        
        if ( $nom_agrupacion_id != 0 )
        {
            $array_wheres = array_merge( $array_wheres, [[ 'nom_agrupacion_tiene_conceptos.nom_agrupacion_id', '=', $nom_agrupacion_id ]] );
        }
        
        if ( $nom_contrato_id != 0 )
        {
            $array_wheres = array_merge( $array_wheres, [[ 'nom_doc_registros.nom_contrato_id', '=', $nom_contrato_id ]] );
        }
        
        if ( $nom_concepto_id != 0 )
        {
            $array_wheres = array_merge( $array_wheres, [
                                                            [ 'nom_doc_registros.nom_concepto_id', '=', $nom_concepto_id ]
                                                        ] );
        }
        
        return NomDocRegistro::leftJoin('nom_agrupacion_tiene_conceptos', 'nom_agrupacion_tiene_conceptos.nom_concepto_id', '=', 'nom_doc_registros.nom_concepto_id')
                            ->where( $array_wheres )
                            ->select('nom_doc_registros.id', 'nom_doc_registros.nom_doc_encabezado_id', 'nom_doc_registros.core_tercero_id', 'nom_doc_registros.nom_contrato_id', 'nom_doc_registros.fecha', 'nom_doc_registros.core_empresa_id', 'nom_doc_registros.porcentaje', 'nom_doc_registros.detalle', 'nom_doc_registros.nom_concepto_id', 'nom_doc_registros.nom_cuota_id', 'nom_doc_registros.nom_prestamo_id', 'nom_doc_registros.novedad_tnl_id', 'nom_doc_registros.cantidad_horas', 'nom_doc_registros.valor_devengo', 'nom_doc_registros.valor_deduccion', 'nom_doc_registros.estado', 'nom_doc_registros.creado_por', 'nom_doc_registros.modificado_por')
                            ->distinct('nom_doc_registros.id')
                            ->get();
    }

    public static function listado_acumulados_por_tercero($fecha_desde, $fecha_hasta, $nom_agrupacion_id, $core_tercero_id, $nom_concepto_id, $grupo_empleado_id = 0)
    {
        $query = self::query()
                    ->where('nom_doc_registros.core_empresa_id', Auth::user()->empresa_id)
                    ->whereBetween('nom_doc_registros.fecha', [ $fecha_desde, $fecha_hasta ]);

        return self::get_listado_acumulados_agrupado($query, $nom_agrupacion_id, $core_tercero_id, $nom_concepto_id, $grupo_empleado_id);
    }

    public static function listado_acumulados_documento_por_tercero( $nom_doc_encabezado_id, $nom_agrupacion_id, $core_tercero_id, $nom_concepto_id, $grupo_empleado_id = 0)
    {
        $query = self::query()
                    ->where('nom_doc_registros.core_empresa_id', Auth::user()->empresa_id)
                    ->where('nom_doc_registros.nom_doc_encabezado_id', $nom_doc_encabezado_id);

        return self::get_listado_acumulados_agrupado($query, $nom_agrupacion_id, $core_tercero_id, $nom_concepto_id, $grupo_empleado_id);
    }

    protected static function get_listado_acumulados_agrupado($query, $nom_agrupacion_id, $core_tercero_id, $nom_concepto_id, $grupo_empleado_id = 0)
    {
        // Filtrar el contrato de cada movimiento antes de consolidar por persona.
        // Un empleado puede tener contratos de grupos diferentes en el mismo rango.
        if ((int)$grupo_empleado_id > 0) {
            $query->whereIn('nom_doc_registros.nom_contrato_id', function ($contratos) use ($grupo_empleado_id) {
                $contratos->select('id')->from('nom_contratos')->where('grupo_empleado_id', $grupo_empleado_id);
            });
        }

        if ( $nom_agrupacion_id != 0 )
        {
            $query->join('nom_agrupacion_tiene_conceptos', 'nom_agrupacion_tiene_conceptos.nom_concepto_id', '=', 'nom_doc_registros.nom_concepto_id')
                    ->where('nom_agrupacion_tiene_conceptos.nom_agrupacion_id', $nom_agrupacion_id);
        }

        if ( $core_tercero_id != 0 )
        {
            $query->where('nom_doc_registros.core_tercero_id', $core_tercero_id);
        }

        if ( $nom_concepto_id != 0 )
        {
            $query->where('nom_doc_registros.nom_concepto_id', $nom_concepto_id);
        }

        return $query->select(
                            DB::raw('MIN(nom_doc_registros.id) AS id'),
                            DB::raw('MIN(nom_doc_registros.nom_doc_encabezado_id) AS nom_doc_encabezado_id'),
                            'nom_doc_registros.core_tercero_id',
                            DB::raw('MIN(nom_doc_registros.nom_contrato_id) AS nom_contrato_id'),
                            DB::raw('MIN(nom_doc_registros.fecha) AS fecha'),
                            'nom_doc_registros.core_empresa_id',
                            'nom_doc_registros.nom_concepto_id',
                            DB::raw('SUM(nom_doc_registros.cantidad_horas) AS cantidad_horas'),
                            DB::raw('SUM(nom_doc_registros.valor_devengo) AS valor_devengo'),
                            DB::raw('SUM(nom_doc_registros.valor_deduccion) AS valor_deduccion')
                        )
                        ->groupBy('nom_doc_registros.core_tercero_id', 'nom_doc_registros.core_empresa_id', 'nom_doc_registros.nom_concepto_id')
                        ->get();
    }

    public static function movimientos_entidades_salud($fecha_desde, $fecha_hasta, array $entidades)
    {
        return NomDocRegistro::leftJoin('nom_conceptos', 'nom_conceptos.id', '=', 'nom_doc_registros.nom_concepto_id')
            ->leftJoin('nom_contratos', 'nom_contratos.id', '=', 'nom_doc_registros.nom_contrato_id')
            ->whereIn('nom_conceptos.modo_liquidacion_id', [12]) // Modo salud
            ->whereIn('nom_contratos.entidad_salud_id', $entidades)
            ->whereBetween('nom_doc_registros.fecha', [$fecha_desde, $fecha_hasta])
            ->orderBy('nom_contratos.id')
            ->get();
    }

    public static function movimientos_entidades_afp($fecha_desde, $fecha_hasta, array $entidades)
    {
        return NomDocRegistro::leftJoin('nom_conceptos', 'nom_conceptos.id', '=', 'nom_doc_registros.nom_concepto_id')
            ->leftJoin('nom_contratos', 'nom_contratos.id', '=', 'nom_doc_registros.nom_contrato_id')
            ->whereIn('nom_conceptos.modo_liquidacion_id', [13,10])// Modo pensión y Fondo solidaridad
            ->whereIn('nom_contratos.entidad_pension_id', $entidades)
            ->whereBetween('nom_doc_registros.fecha', [$fecha_desde, $fecha_hasta])
            ->orderBy('nom_contratos.id')
            ->get();
    }

    // PARA UN SOLO REGISTRO
    public function get_campos_adicionales_edit($lista_campos, $registro)
    {

        /*
			3: Cuota
			4: Prestamo
			7: Tiempo NO Laborado
    	*/
        if (in_array((int)$registro->concepto->modo_liquidacion_id, [3, 4, 7], true)
            && !$registro->es_cuota_editable_desde_crud()) {
            return [[
                "id" => 999,
                "descripcion" => "",
                "tipo" => "personalizado",
                "name" => "name_1",
                "opciones" => "",
                "value" => '<p>Concepto: <b>' . $registro->concepto->descripcion . '</b> </p> <div class="form-group">                    
                                                    <div class="alert alert-danger">
                                                      <strong>¡Advertencia!</strong>
                                                      <br>
                                                      Por esta opción No puede modificar conceptos con modo de liquidación tipo <b>' . $registro->concepto->modo_liquidacion->descripcion . '</b>. <br> Debe reliquidar las transacciones automáticas.
                                                    </div>
                                                </div>',
                "atributos" => [],
                "definicion" => "",
                "requerido" => 0,
                "editable" => 1,
                "unico" => 0
            ]];
        }

        if ($registro->encabezado_documento->estado != 'Activo') {
            return [[
                "id" => 999,
                "descripcion" => "",
                "tipo" => "personalizado",
                "name" => "name_1",
                "opciones" => "",
                "value" => '<div class="container-fluid"> <p>Documento de nómina: <b>' . $registro->encabezado_documento->descripcion . '</b> </p> <div class="form-group">                    
                                                    <div class="alert alert-danger">
                                                      <strong>¡Advertencia!</strong>
                                                      <br>
                                                      El documento de nómina no esta Activo. Sus registros no pueden ser modificados.
                                                    </div>
                                                </div> </div>',
                "atributos" => [],
                "definicion" => "",
                "requerido" => 0,
                "editable" => 1,
                "unico" => 0
            ]];
        }

        $empleado = NomContrato::where('core_tercero_id', $registro->core_tercero_id)
            ->where('estado', 'Activo')
            ->get()
            ->first();
        if (!is_null($empleado)) {
            array_unshift($lista_campos, [
                "id" => 999,
                "descripcion" => "nombre_empleado",
                "tipo" => "personalizado",
                "name" => "name_2",
                "opciones" => "",
                "value" => '<div class="container-fluid"><h4> Empleado: <small>' . $empleado->tercero->descripcion . '</small></h4><hr></div>',
                "atributos" => [],
                "definicion" => "",
                "requerido" => 0,
                "editable" => 1,
                "unico" => 0
            ]);
        }


        // Encabezado del documento

        if ($registro->encabezado_documento->estado == 'Cerrado') {
            return [[
                "id" => 999,
                "descripcion" => "",
                "tipo" => "personalizado",
                "name" => "name_1",
                "opciones" => "",
                "value" => '<p>Documento: <b>' . $registro->encabezado_documento->descripcion . '</b> </p> <div class="form-group">                    
         	                                        <div class="alert alert-danger">
         											  <strong>¡Advertencia!</strong>
         											  <br>
         											  Documento de nómina está <b>Cerrado</b>. No se pueden modificar sus registros.
         											</div>
         	                                    </div>',
                "atributos" => [],
                "definicion" => "",
                "requerido" => 0,
                "editable" => 1,
                "unico" => 0
            ]];
        }

        array_unshift($lista_campos, [
            "id" => 999,
            "descripcion" => "descripcion_documento",
            "tipo" => "personalizado",
            "name" => "name_3",
            "opciones" => "",
            "value" => '<div class="container-fluid"><h4> Documento nómina: <small>' . $registro->encabezado_documento->descripcion . '</small></h4><hr></div>',
            "atributos" => [],
            "definicion" => "",
            "requerido" => 0,
            "editable" => 1,
            "unico" => 0
        ]);

        // Nota
        array_unshift($lista_campos, [
            "id" => 999,
            "descripcion" => "separador",
            "tipo" => "personalizado",
            "name" => "name_4",
            "opciones" => "",
            "value" => '&nbsp;',
            "atributos" => [],
            "definicion" => "",
            "requerido" => 0,
            "editable" => 1,
            "unico" => 0
        ]);
        array_unshift($lista_campos, [
            "id" => 999,
            "descripcion" => "nota",
            "tipo" => "personalizado",
            "name" => "name_5",
            "opciones" => "",
            "value" => '<div class="container-fluid"> <span style="color:red;"> (Puede ingresar cero en todos los campos para eliminar el registro) </span> </div>',
            "atributos" => [],
            "definicion" => "",
            "requerido" => 0,
            "editable" => 1,
            "unico" => 0
        ]);


        return $lista_campos;
    }

    public function preparar_request_validacion($request, $id = null)
    {
        $registro = self::with(['concepto', 'cuota'])->find($id);
        if (is_null($registro) || !$registro->es_cuota_editable_desde_crud()) {
            return;
        }

        self::$valores_cuota_antes_actualizacion[$registro->id] = [
            'nom_cuota_id' => (int)$registro->nom_cuota_id,
            'valor_registro' => (float)$registro->valor_devengo + (float)$registro->valor_deduccion
        ];

        // La excepcion permite editar los valores del movimiento, no cambiar
        // las asociaciones que identifican la cuota, empleado o documento.
        $request->merge([
            'nom_doc_encabezado_id' => $registro->nom_doc_encabezado_id,
            'core_tercero_id' => $registro->core_tercero_id,
            'nom_contrato_id' => $registro->nom_contrato_id,
            'core_empresa_id' => $registro->core_empresa_id,
            'nom_concepto_id' => $registro->nom_concepto_id,
            'nom_cuota_id' => $registro->nom_cuota_id,
            'nom_prestamo_id' => $registro->nom_prestamo_id,
            'novedad_tnl_id' => $registro->novedad_tnl_id,
            'orden_trabajo_id' => $registro->orden_trabajo_id
        ]);
    }

    public function validar_datos_actualizacion($request, $controller, $id)
    {
        $registro = self::with(['concepto', 'cuota', 'encabezado_documento'])->find($id);

        if (is_null($registro)) {
            $this->rechazar_actualizacion($request, $controller, 'El registro de nomina no existe.');
            return;
        }

        if (is_null($registro->encabezado_documento) || $registro->encabezado_documento->estado !== 'Activo') {
            $this->rechazar_actualizacion(
                $request,
                $controller,
                'El documento de nomina no esta Activo. Sus registros no pueden modificarse.'
            );
            return;
        }

        $modo_liquidacion_id = is_null($registro->concepto)
            ? 0
            : (int)$registro->concepto->modo_liquidacion_id;

        if (in_array($modo_liquidacion_id, [3, 4, 7], true) && !$registro->es_cuota_editable_desde_crud()) {
            $this->rechazar_actualizacion(
                $request,
                $controller,
                'Este registro automatico no puede modificarse desde el CRUD. Debe reliquidar la transaccion correspondiente.'
            );
            return;
        }

        if ($registro->es_cuota_editable_desde_crud()) {
            $controller->validate($request, [
                'cantidad_horas' => 'required|numeric|min:0',
                'valor_devengo' => 'required|numeric|min:0',
                'valor_deduccion' => 'required|numeric|min:0'
            ]);
        }
    }

    protected function rechazar_actualizacion($request, $controller, $mensaje)
    {
        $request->merge(['validacion_registro_nomina' => 'invalido']);
        $controller->validate($request, [
            'validacion_registro_nomina' => 'in:valido'
        ], [
            'validacion_registro_nomina.in' => $mensaje
        ]);
    }

    public function update_adicional($datos, $id)
    {
        $registro = NomDocRegistro::find($id);
        $valores_cuota_anteriores = isset(self::$valores_cuota_antes_actualizacion[$id])
            ? self::$valores_cuota_antes_actualizacion[$id]
            : null;
        
        $documento = $registro->encabezado_documento;
        
        $documento->total_devengos = NomDocRegistro::where('nom_doc_encabezado_id',$documento->id)->sum('valor_devengo');
        
        $documento->total_deducciones = NomDocRegistro::where('nom_doc_encabezado_id',$documento->id)->sum('valor_deduccion');
        
        $documento->save();

        // Eliminar si todo esta en cero
        if ( ($datos['valor_devengo'] + $datos['valor_deduccion'] + $datos['cantidad_horas'] ) == 0)
        {
            $registro->delete();
        }

        $nom_cuota_id = is_null($valores_cuota_anteriores)
            ? $registro->nom_cuota_id
            : $valores_cuota_anteriores['nom_cuota_id'];

        $this->sincronizar_valor_acumulado_cuota($nom_cuota_id, $id, $valores_cuota_anteriores);
        unset(self::$valores_cuota_antes_actualizacion[$id]);
    }

    protected function sincronizar_valor_acumulado_cuota($nom_cuota_id, $registro_id, $valores_anteriores = null)
    {
        if ((int)$nom_cuota_id <= 0) {
            return;
        }

        $cuota = NomCuota::find($nom_cuota_id);
        if (is_null($cuota)) {
            return;
        }

        $valor_acumulado_anterior = (float)$cuota->valor_acumulado;
        if (is_null($valores_anteriores)) {
            $nuevo_valor_acumulado = (float)self::where('nom_cuota_id', $nom_cuota_id)
                ->sum(DB::raw('COALESCE(valor_devengo, 0) + COALESCE(valor_deduccion, 0)'));
        } else {
            $registro_actualizado = self::find($registro_id);
            $nuevo_valor_registro = is_null($registro_actualizado)
                ? 0
                : (float)$registro_actualizado->valor_devengo + (float)$registro_actualizado->valor_deduccion;

            $nuevo_valor_acumulado = max(
                0,
                $valor_acumulado_anterior - (float)$valores_anteriores['valor_registro'] + $nuevo_valor_registro
            );
        }

        $cuota->valor_acumulado = $nuevo_valor_acumulado;

        if ($cuota->tope_maximo !== null && $cuota->tope_maximo !== '') {
            $tope_maximo = (float)$cuota->tope_maximo;

            if ($tope_maximo > 0 && $nuevo_valor_acumulado >= $tope_maximo) {
                $cuota->estado = 'Inactivo';
            } elseif ($tope_maximo > 0
                && $cuota->estado === 'Inactivo'
                && $valor_acumulado_anterior >= $tope_maximo
                && $nuevo_valor_acumulado < $tope_maximo) {
                $cuota->estado = 'Activo';
            }
        }

        $cuota->save();
    }
}
