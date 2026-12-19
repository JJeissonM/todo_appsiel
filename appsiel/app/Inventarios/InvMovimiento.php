<?php

namespace App\Inventarios;

use Illuminate\Database\Eloquent\Model;

use App\Inventarios\InvMotivo;
use App\Inventarios\Services\InventoryPhysicalShiftService;
use App\Inventarios\Services\ProductWarehouseActivityService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Traits\HasTurnoOperativo;

class InvMovimiento extends Model
{
    use HasTurnoOperativo;

    protected $fillable = [ 'core_empresa_id', 'inv_doc_encabezado_id', 'core_tipo_transaccion_id', 'core_tipo_doc_app_id', 'consecutivo', 'fecha', 'hora_inicio', 'hora_finalizacion', 'turno_operativo_id', 'inv_motivo_id', 'inv_bodega_id', 'inv_producto_id', 'costo_unitario', 'cantidad', 'costo_total', 'creado_por', 'modificado_por', 'codigo_referencia_tercero', 'core_tercero_id'];

    protected function turnoModuleName()
    {
        return 'inventarios';
    }

    public $encabezado_tabla = [ '<i style="font-size: 20px;" class="fa fa-check-square-o"></i>', 'Fecha', 'Documento', 'Tercero', 'Producto', 'Bodega', 'Motivo', 'Movimiento', 'Costo unit.', 'Cantidad', 'Costo total', '&nbsp;'];

    public $vistas = '{"index":"layouts.index3"}';
    
    public function tipo_transaccion()
    {
        return $this->belongsTo( 'App\Sistema\TipoTransaccion', 'core_tipo_transaccion_id' );
    }
    
    public function tipo_documento_app()
    {
        return $this->belongsTo( 'App\Core\TipoDocApp', 'core_tipo_doc_app_id' );
    }
    
    public function producto()
    {
        return $this->belongsTo(InvProducto::class,'inv_producto_id');
    }
    
    public function motivo()
    {
        return $this->belongsTo(InvMotivo::class,'inv_motivo_id');
    }
    
    public function bodega()
    {
        return $this->belongsTo(InvBodega::class,'inv_bodega_id');
    }
    
    public function tercero()
    {
        return $this->belongsTo('App\Core\Tercero','core_tercero_id');
    }

    public function get_label_documento()
    {
        return $this->tipo_documento_app->prefijo . ' ' . $this->consecutivo;
    }

    /**
     * Aplica un corte acumulado. Las fechas anteriores siempre se incluyen y
     * las horas, cuando se suministran, solo limitan los movimientos del dia
     * de corte. Los registros historicos sin horas permanecen incluidos.
     */
    public function scopeHastaFechaHora($query, $fechaCorte, $horaInicio = null, $horaFinalizacion = null)
    {
        $fechaCorte = \Carbon\Carbon::parse($fechaCorte)->format('Y-m-d');
        $horaInicio = self::normalizarHoraFiltro($horaInicio);
        $horaFinalizacion = self::normalizarHoraFiltro($horaFinalizacion);

        if (is_null($horaInicio) && is_null($horaFinalizacion)) {
            return $query->where('inv_movimientos.fecha', '<=', $fechaCorte);
        }

        return $query->where(function ($query) use ($fechaCorte, $horaInicio, $horaFinalizacion) {
            $query->where('inv_movimientos.fecha', '<', $fechaCorte)
                ->orWhere(function ($query) use ($fechaCorte, $horaInicio, $horaFinalizacion) {
                    $query->where('inv_movimientos.fecha', '=', $fechaCorte);
                    self::aplicarHorasAlQuery($query, $horaInicio, $horaFinalizacion);
                });
        });
    }

    /**
     * Aplica un unico limite superior horario a todos los movimientos del
     * reporte de existencias. Para registros historicos que no almacenaron
     * horas se usa la hora de created_at, que es la mostrada en movimientos.
     */
    public function scopeHastaFechaHoraCorte($query, $fechaCorte, $horaCorte = null)
    {
        $fechaCorte = \Carbon\Carbon::parse($fechaCorte)->format('Y-m-d');
        $horaCorte = self::normalizarHoraFiltro($horaCorte);

        $query->where('inv_movimientos.fecha', '<=', $fechaCorte);

        if (is_null($horaCorte)) {
            return $query;
        }

        return $query->where(function ($query) use ($horaCorte) {
            $query->where(function ($query) use ($horaCorte) {
                $query->whereNull('inv_movimientos.hora_inicio')
                    ->whereNull('inv_movimientos.hora_finalizacion')
                    ->whereRaw('TIME(inv_movimientos.created_at) <= ?', [$horaCorte]);
            })->orWhere(function ($query) use ($horaCorte) {
                $query->where(function ($query) {
                    $query->whereNotNull('inv_movimientos.hora_inicio')
                        ->orWhereNotNull('inv_movimientos.hora_finalizacion');
                })->whereRaw(
                    'COALESCE(inv_movimientos.hora_finalizacion, inv_movimientos.hora_inicio) <= ?',
                    [$horaCorte]
                );
            });
        });
    }

    /**
     * Filtra un periodo. En rangos de varios dias las horas se aplican a los
     * dias inicial/final; los dias intermedios se incluyen completos.
     */
    public function scopeEntreFechasHoras($query, $fechaInicio, $fechaFinal, $horaInicio = null, $horaFinalizacion = null)
    {
        $fechaInicio = \Carbon\Carbon::parse($fechaInicio)->format('Y-m-d');
        $fechaFinal = \Carbon\Carbon::parse($fechaFinal)->format('Y-m-d');
        $horaInicio = self::normalizarHoraFiltro($horaInicio);
        $horaFinalizacion = self::normalizarHoraFiltro($horaFinalizacion);

        if (is_null($horaInicio) && is_null($horaFinalizacion)) {
            return $query->whereBetween('inv_movimientos.fecha', [$fechaInicio, $fechaFinal]);
        }

        return $query->where(function ($query) use ($fechaInicio, $fechaFinal, $horaInicio, $horaFinalizacion) {
            if ($fechaInicio === $fechaFinal) {
                $query->where('inv_movimientos.fecha', '=', $fechaInicio);
                self::aplicarHorasAlQuery($query, $horaInicio, $horaFinalizacion);
                return;
            }

            $query->where(function ($query) use ($fechaInicio, $horaInicio) {
                $query->where('inv_movimientos.fecha', '=', $fechaInicio);
                self::aplicarHorasAlQuery($query, $horaInicio, null);
            })->orWhere(function ($query) use ($fechaInicio, $fechaFinal) {
                $query->where('inv_movimientos.fecha', '>', $fechaInicio)
                    ->where('inv_movimientos.fecha', '<', $fechaFinal);
            })->orWhere(function ($query) use ($fechaFinal, $horaFinalizacion) {
                $query->where('inv_movimientos.fecha', '=', $fechaFinal);
                self::aplicarHorasAlQuery($query, null, $horaFinalizacion);
            });
        });
    }

    /**
     * Rango horario exclusivo del reporte de movimientos. Los registros
     * historicos sin horas usan created_at como respaldo; sin filtros horarios
     * se conserva exactamente el comportamiento por fecha.
     */
    public function scopeEntreFechasHorasReporteMovimientos($query, $fechaInicio, $fechaFinal, $horaInicio = null, $horaFinalizacion = null)
    {
        $fechaInicio = \Carbon\Carbon::parse($fechaInicio)->format('Y-m-d');
        $fechaFinal = \Carbon\Carbon::parse($fechaFinal)->format('Y-m-d');
        $horaInicio = self::normalizarHoraFiltro($horaInicio);
        $horaFinalizacion = self::normalizarHoraFiltro($horaFinalizacion);

        if (is_null($horaInicio) && is_null($horaFinalizacion)) {
            return $query->whereBetween('inv_movimientos.fecha', [$fechaInicio, $fechaFinal]);
        }

        $fechaHoraInicio = $fechaInicio . ' ' . ($horaInicio ?: '00:00:00');
        $fechaHoraFinal = $fechaFinal . ' ' . ($horaFinalizacion ?: '23:59:59');

        return $query->whereRaw(self::fechaHoraReporteMovimientosSql(true) . ' >= ?', [$fechaHoraInicio])
            ->whereRaw(self::fechaHoraReporteMovimientosSql(false) . ' <= ?', [$fechaHoraFinal]);
    }

    /** Saldo inmediatamente anterior al inicio horario del reporte. */
    public function scopeAntesInicioReporteMovimientos($query, $fechaInicio, $horaInicio = null)
    {
        $fechaInicio = \Carbon\Carbon::parse($fechaInicio)->format('Y-m-d');
        $horaInicio = self::normalizarHoraFiltro($horaInicio);

        if (is_null($horaInicio)) {
            return $query->where('inv_movimientos.fecha', '<', $fechaInicio);
        }

        $fechaHoraInicio = $fechaInicio . ' ' . $horaInicio;

        return $query->whereRaw(self::fechaHoraReporteMovimientosSql(false) . ' < ?', [$fechaHoraInicio]);
    }

    /**
     * Movimientos que ocurrieron durante la apertura y cierre de un Inventario
     * Fisico. Los movimientos fuera de su turno se imputan al cierre operativo.
     */
    public function scopeDuranteTurnoInventarioFisico($query, $fecha, $horaInicio = null, $horaFinalizacion = null)
    {
        $shiftService = new InventoryPhysicalShiftService();
        $range = $shiftService->isEnabled()
            ? $shiftService->getRange($fecha, $horaInicio, $horaFinalizacion)
            : null;

        if (is_null($range)) {
            return $query->entreFechasHoras($fecha, $fecha, null, null);
        }

        return $query->whereBetween('inv_movimientos.fecha', [$range['opening_date'], $range['closing_date']])
            ->whereRaw(self::fechaHoraEfectivaInventarioSql() . ' BETWEEN ? AND ?', [$range['opening_at'], $range['closing_at']]);
    }

    /**
     * Incluye, ademas del turno, movimientos de documentos expresamente
     * relacionados con el Inventario Fisico (por ejemplo, su ajuste).
     */
    public function scopeDuranteTurnoInventarioFisicoIncluyendoDocumentos($query, $fecha, $horaInicio = null, $horaFinalizacion = null, array $documentoIds = [])
    {
        $documentoIds = self::normalizarDocumentoIds($documentoIds);
        if (empty($documentoIds)) {
            return $query->duranteTurnoInventarioFisico($fecha, $horaInicio, $horaFinalizacion);
        }

        return $query->where(function ($query) use ($fecha, $horaInicio, $horaFinalizacion, $documentoIds) {
            $query->where(function ($query) use ($fecha, $horaInicio, $horaFinalizacion) {
                // Laravel 5.2 requiere una condicion previa al invocar un scope
                // dentro de una consulta anidada.
                $query->whereRaw('1 = 1')
                    ->duranteTurnoInventarioFisico($fecha, $horaInicio, $horaFinalizacion);
            })->orWhereIn('inv_movimientos.inv_doc_encabezado_id', $documentoIds);
        });
    }

    /** Saldo existente inmediatamente antes de abrir el turno. */
    public function scopeAntesTurnoInventarioFisico($query, $fecha, $horaInicio = null, $horaFinalizacion = null)
    {
        $shiftService = new InventoryPhysicalShiftService();
        $range = $shiftService->isEnabled()
            ? $shiftService->getRange($fecha, $horaInicio, $horaFinalizacion)
            : null;

        if (is_null($range)) {
            $fecha = \Carbon\Carbon::parse($fecha)->format('Y-m-d');
            return $query->where('inv_movimientos.fecha', '<', $fecha);
        }

        return $query->where(function ($query) use ($range) {
            $query->where('inv_movimientos.fecha', '<', $range['opening_date'])
                ->orWhere(function ($query) use ($range) {
                    $query->where('inv_movimientos.fecha', '=', $range['opening_date'])
                        ->whereRaw(self::fechaHoraEfectivaInventarioSql() . ' < ?', [$range['opening_at']]);
                });
        });
    }

    /** Existencia acumulada hasta el cierre del turno. */
    public function scopeHastaCierreTurnoInventarioFisico($query, $fecha, $horaInicio = null, $horaFinalizacion = null)
    {
        $shiftService = new InventoryPhysicalShiftService();
        $range = $shiftService->isEnabled()
            ? $shiftService->getRange($fecha, $horaInicio, $horaFinalizacion)
            : null;

        if (is_null($range)) {
            return $query->hastaFechaHora($fecha, null, null);
        }

        return $query->where(function ($query) use ($range) {
            $query->where('inv_movimientos.fecha', '<', $range['opening_date'])
                ->orWhere(function ($query) use ($range) {
                    $query->whereBetween('inv_movimientos.fecha', [$range['opening_date'], $range['closing_date']])
                        ->whereRaw(self::fechaHoraEfectivaInventarioSql() . ' <= ?', [$range['closing_at']]);
                });
        });
    }

    /** Existencia al cierre incluyendo los ajustes relacionados, sin importar su hora. */
    public function scopeHastaCierreTurnoInventarioFisicoIncluyendoDocumentos($query, $fecha, $horaInicio = null, $horaFinalizacion = null, array $documentoIds = [])
    {
        $documentoIds = self::normalizarDocumentoIds($documentoIds);
        if (empty($documentoIds)) {
            return $query->hastaCierreTurnoInventarioFisico($fecha, $horaInicio, $horaFinalizacion);
        }

        return $query->where(function ($query) use ($fecha, $horaInicio, $horaFinalizacion, $documentoIds) {
            $query->where(function ($query) use ($fecha, $horaInicio, $horaFinalizacion) {
                $query->whereRaw('1 = 1')
                    ->hastaCierreTurnoInventarioFisico($fecha, $horaInicio, $horaFinalizacion);
            })->orWhereIn('inv_movimientos.inv_doc_encabezado_id', $documentoIds);
        });
    }

    private static function normalizarDocumentoIds(array $documentoIds)
    {
        $ids = [];
        foreach ($documentoIds as $documentoId) {
            $documentoId = (int)$documentoId;
            if ($documentoId > 0) {
                $ids[$documentoId] = $documentoId;
            }
        }

        return array_values($ids);
    }

    private static function aplicarHorasAlQuery($query, $horaInicio, $horaFinalizacion)
    {
        if (is_null($horaInicio) && is_null($horaFinalizacion)) {
            return;
        }

        $query->where(function ($query) use ($horaInicio, $horaFinalizacion) {
            // Prevencion de compatibilidad: no se excluyen movimientos historicos sin horas.
            $query->where(function ($query) {
                $query->whereNull('inv_movimientos.hora_inicio')
                    ->whereNull('inv_movimientos.hora_finalizacion');
            })->orWhere(function ($query) use ($horaInicio, $horaFinalizacion) {
                if (!is_null($horaInicio)) {
                    $query->whereRaw('COALESCE(inv_movimientos.hora_inicio, inv_movimientos.hora_finalizacion) >= ?', [$horaInicio]);
                }

                if (!is_null($horaFinalizacion)) {
                    $query->whereRaw('COALESCE(inv_movimientos.hora_finalizacion, inv_movimientos.hora_inicio) <= ?', [$horaFinalizacion]);
                }
            });
        });
    }

    public static function normalizarHoraFiltro($hora)
    {
        if (is_null($hora) || trim((string)$hora) === '') {
            return null;
        }

        $hora = trim((string)$hora);
        return strlen($hora) === 5 ? $hora . ':00' : $hora;
    }

    public function enlace_show_documento()
    {
        $app_id = 8;
        
        $document_header_id = InvDocEncabezado::where([
            [ 'core_tipo_transaccion_id','=',$this->core_tipo_transaccion_id],
            [ 'core_tipo_doc_app_id','=',$this->core_tipo_doc_app_id],
            [ 'consecutivo','=',$this->consecutivo]
        ])->get()->first()->id;

        $enlace = '<a href="' . url( 'inventarios/' . $document_header_id . '?id=' . $app_id . '&id_modelo=' . $this->tipo_transaccion->core_modelo_id . '&id_transaccion=' . $this->core_tipo_transaccion_id ) . '" target="_blank">' . $this->tipo_documento_app->prefijo . ' ' . $this->consecutivo . '</a>';

        return $enlace;
    }

    public static function consultar_registros($nro_registros, $search)
    {
        $select_raw = 'CONCAT(core_tipos_docs_apps.prefijo," ",inv_movimientos.consecutivo) AS campo2';

        $registros = InvMovimiento::leftJoin('core_tipos_docs_apps', 'core_tipos_docs_apps.id', '=', 'inv_movimientos.core_tipo_doc_app_id')
            ->leftJoin('core_terceros', 'core_terceros.id', '=', 'inv_movimientos.core_tercero_id')
            ->leftJoin('inv_productos', 'inv_productos.id', '=', 'inv_movimientos.inv_producto_id')
            ->leftJoin('inv_bodegas', 'inv_bodegas.id', '=', 'inv_movimientos.inv_bodega_id')
            ->leftJoin('inv_motivos', 'inv_motivos.id', '=', 'inv_movimientos.inv_motivo_id')
            ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id)
            ->select(
                'inv_movimientos.fecha AS campo1',
                DB::raw($select_raw),
                DB::raw('CONCAT(core_terceros.numero_identificacion," - ",core_terceros.descripcion) AS campo3'),
                DB::raw('CONCAT(inv_productos.id," - ",inv_productos.descripcion) AS campo4'),
                'inv_bodegas.descripcion AS campo5',
                'inv_motivos.descripcion AS campo6',
                'inv_motivos.movimiento AS campo7',
                'inv_movimientos.costo_unitario AS campo8',
                'inv_movimientos.cantidad AS campo9',
                'inv_movimientos.costo_total AS campo10',
                'inv_movimientos.id AS campo11',
                'inv_movimientos.id AS campo12'
            )

            ->where("inv_movimientos.fecha", "LIKE", "%$search%")
            ->orWhere(DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",inv_movimientos.consecutivo)'), "LIKE", "%$search%")
            ->orWhere(DB::raw('CONCAT(inv_productos.id," - ",inv_productos.descripcion)'), "LIKE", "%$search%")
            ->orWhere(DB::raw('CONCAT(core_terceros.numero_identificacion," - ",core_terceros.descripcion)'), "LIKE", "%$search%")
            ->orWhere("inv_bodegas.descripcion", "LIKE", "%$search%")
            ->orWhere("inv_motivos.descripcion", "LIKE", "%$search%")
            ->orWhere("inv_motivos.movimiento", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.costo_unitario", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.cantidad", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.costo_total", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.id", "LIKE", "%$search%")
            ->orderBy('inv_movimientos.created_at', 'DESC')
            ->paginate($nro_registros);

        return $registros;
    }

    public static function sqlString($search)
    {
        $select_raw = 'CONCAT(core_tipos_docs_apps.prefijo," ",inv_movimientos.consecutivo) AS DOCUMENTO';

        $string = InvMovimiento::leftJoin('core_tipos_docs_apps', 'core_tipos_docs_apps.id', '=', 'inv_movimientos.core_tipo_doc_app_id')
            ->leftJoin('core_terceros', 'core_terceros.id', '=', 'inv_movimientos.core_tercero_id')
            ->leftJoin('inv_productos', 'inv_productos.id', '=', 'inv_movimientos.inv_producto_id')
            ->leftJoin('inv_bodegas', 'inv_bodegas.id', '=', 'inv_movimientos.inv_bodega_id')
            ->leftJoin('inv_motivos', 'inv_motivos.id', '=', 'inv_movimientos.inv_motivo_id')
            ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id)
            ->select(
                'inv_movimientos.fecha AS FECHA',
                DB::raw($select_raw),
                DB::raw('CONCAT(core_terceros.numero_identificacion," - ",core_terceros.descripcion) AS TERCERO'),
                DB::raw('CONCAT(inv_productos.id," - ",inv_productos.descripcion) AS PRODUCTO'),
                'inv_bodegas.descripcion AS BODEGA',
                'inv_motivos.descripcion AS MOTIVO',
                'inv_motivos.movimiento AS MOVIMIENTO',
                'inv_movimientos.costo_unitario AS COSTO_UNIT.',
                'inv_movimientos.cantidad AS CANTIDAD',
                'inv_movimientos.costo_total AS COSTO_TOTAL',
                'inv_movimientos.id AS &nbsp;'
            )

            ->where("inv_movimientos.fecha", "LIKE", "%$search%")
            ->orWhere(DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",inv_movimientos.consecutivo)'), "LIKE", "%$search%")
            ->orWhere(DB::raw('CONCAT(core_terceros.numero_identificacion," - ",core_terceros.descripcion)'), "LIKE", "%$search%")
            ->orWhere(DB::raw('CONCAT(inv_productos.id," - ",inv_productos.descripcion)'), "LIKE", "%$search%")
            ->orWhere("inv_bodegas.descripcion", "LIKE", "%$search%")
            ->orWhere("inv_motivos.descripcion", "LIKE", "%$search%")
            ->orWhere("inv_motivos.movimiento", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.costo_unitario", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.cantidad", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.costo_total", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.id", "LIKE", "%$search%")
            ->orderBy('inv_movimientos.created_at', 'DESC')
            ->toSql();
        return str_replace('?', '"%' . $search . '%"', $string);
    }

    //Titulo para la exportación en PDF y EXCEL
    public static function tituloExport()
    {
        return "LISTADO DE MOVIMIENTOS DE INVENTARIO";
    }

    public static function consultar_registros2($nro_registros, $search)
    {
        $select_raw = 'CONCAT(core_tipos_docs_apps.prefijo," ",inv_movimientos.consecutivo) AS campo2';

        $registros = InvMovimiento::leftJoin('core_tipos_docs_apps', 'core_tipos_docs_apps.id', '=', 'inv_movimientos.core_tipo_doc_app_id')
            ->leftJoin('core_terceros', 'core_terceros.id', '=', 'inv_movimientos.core_tercero_id')
            ->leftJoin('inv_productos', 'inv_productos.id', '=', 'inv_movimientos.inv_producto_id')
            ->leftJoin('inv_bodegas', 'inv_bodegas.id', '=', 'inv_movimientos.inv_bodega_id')
            ->leftJoin('inv_motivos', 'inv_motivos.id', '=', 'inv_movimientos.inv_motivo_id')
            ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id)
            ->select(
                'inv_movimientos.fecha AS campo1',
                DB::raw($select_raw),
                DB::raw('CONCAT(core_terceros.numero_identificacion," - ",core_terceros.descripcion) AS campo3'),
                DB::raw('CONCAT(inv_productos.id," - ",inv_productos.descripcion) AS campo4'),
                'inv_bodegas.descripcion AS campo5',
                'inv_motivos.descripcion AS campo6',
                'inv_motivos.movimiento AS campo7',
                'inv_movimientos.costo_unitario AS campo8',
                'inv_movimientos.cantidad AS campo9',
                'inv_movimientos.costo_total AS campo10',
                'inv_movimientos.id AS campo11',
                'inv_movimientos.id AS campo12'
            )
            ->where("inv_movimientos.fecha", "LIKE", "%$search%")
            ->orWhere(DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",inv_movimientos.consecutivo)'), "LIKE", "%$search%")
            ->orWhere(DB::raw('CONCAT(inv_productos.id," - ",inv_productos.descripcion)'), "LIKE", "%$search%")
            ->orWhere(DB::raw('CONCAT(core_terceros.numero_identificacion," - ",core_terceros.descripcion)'), "LIKE", "%$search%")
            ->orWhere("inv_bodegas.descripcion", "LIKE", "%$search%")
            ->orWhere("inv_motivos.descripcion", "LIKE", "%$search%")
            ->orWhere("inv_motivos.movimiento", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.costo_unitario", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.cantidad", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.costo_total", "LIKE", "%$search%")
            ->orWhere("inv_movimientos.id", "LIKE", "%$search%")
            ->orderBy('inv_movimientos.created_at', 'DESC')
            ->paginate($nro_registros);

        return $registros;
    }

    public static function get_movimiento_corte($fecha_corte, $operador1, $mov_bodega_id, $operador2, $grupo_inventario_id, $hora_inicio = null, $hora_finalizacion = null)
    {        
        if ( $mov_bodega_id != '' ) {
            $orden = 'inv_movimientos.inv_producto_id';
        }else{
            $orden = 'inv_bodegas.descripcion';
        }

        $query = InvMovimiento::leftJoin('inv_productos','inv_productos.id','=','inv_movimientos.inv_producto_id')
                                ->leftJoin('inv_doc_encabezados','inv_doc_encabezados.id','=','inv_movimientos.inv_doc_encabezado_id')
                                ->leftJoin('inv_grupos','inv_grupos.id','=','inv_productos.inv_grupo_id')
                                ->leftJoin('inv_bodegas','inv_bodegas.id','=','inv_doc_encabezados.inv_bodega_id')
                                ->where('inv_movimientos.inv_bodega_id',$operador1,$mov_bodega_id)
                                ->where('inv_grupos.id',$operador2,$grupo_inventario_id)
                                ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id)
                                ->hastaFechaHora($fecha_corte, $hora_inicio, $hora_finalizacion)
                                ->where('inv_productos.estado', 'Activo')
                                ->select(
                                            'inv_movimientos.inv_producto_id',
                                            'inv_productos.descripcion',
                                            'inv_productos.unidad_medida1',
                                            'inv_productos.unidad_medida2',
                                            'inv_productos.estado',
                                            'inv_productos.referencia',
                                            'inv_bodegas.descripcion AS bodega',
                                            DB::raw('sum(inv_movimientos.cantidad) as Cantidad'),
                                            DB::raw('sum(inv_movimientos.costo_total) as Costo') )
                                ->groupBy($orden);

        (new ProductWarehouseActivityService())->applyLastMovementFilter($query, $fecha_corte);

        return $query->get();
    }

    public static function get_existencia_corte($array_wheres, $fecha_corte = null, $hora_inicio = null, $hora_finalizacion = null)
    {
        $query = InvMovimiento::leftJoin('inv_productos','inv_productos.id','=','inv_movimientos.inv_producto_id')
                                ->leftJoin('inv_doc_encabezados','inv_doc_encabezados.id','=','inv_movimientos.inv_doc_encabezado_id')
                                ->leftJoin('inv_grupos','inv_grupos.id','=','inv_productos.inv_grupo_id')
                                ->leftJoin('inv_bodegas','inv_bodegas.id','=','inv_doc_encabezados.inv_bodega_id')
                                ->where( $array_wheres )
                                ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id);

        if (!is_null($fecha_corte)) {
            $query->hastaFechaHora($fecha_corte, $hora_inicio, $hora_finalizacion);
        }

        return $query
                                ->select(
                                            'inv_productos.estado',
                                            'inv_movimientos.*',
                                            DB::raw('sum(inv_movimientos.cantidad) as suma_cantidad'),
                                            DB::raw('sum(inv_movimientos.costo_total) as suma_costo') )
                                ->groupBy('inv_productos.descripcion')
                                ->groupBy('inv_productos.unidad_medida2')
                                ->get();
    }

    public static function get_saldo_inicial($id_producto, $id_bodega, $fecha_inicial, $tercero_id, $hora_inicio = null)
    {
        $hora_inicio = self::normalizarHoraFiltro($hora_inicio);

        $array_wheres = [
            [ 'inv_movimientos.core_empresa_id', '=', Auth::user()->empresa_id ],
            [ 'inv_movimientos.inv_bodega_id', '=', $id_bodega ],
            [ 'inv_movimientos.inv_producto_id', '=', $id_producto ]
        ];

        if ($tercero_id != 0) {
            $array_wheres = array_merge($array_wheres, [ 'inv_movimientos.core_tercero_id' => $tercero_id ]);
        }

        $query = InvMovimiento::where( $array_wheres );

        $query->antesInicioReporteMovimientos($fecha_inicial, $hora_inicio);

        $sql_saldo_inicial = $query
                    ->select(DB::raw('sum(inv_movimientos.cantidad) as mCantidad'),DB::raw('sum(inv_movimientos.costo_total) as mCosto'))
                    ->get()
                    ->toArray();
        return $sql_saldo_inicial[0];
    }

    public static function get_saldos_iniciales_items( $grupo_inventario_id, $inv_bodega_id, $fecha_inicial )
    {
        $array_wheres = [
                            [ 'inv_movimientos.fecha' ,'<', $fecha_inicial]
                        ];

        if ( $grupo_inventario_id != '')
        {
          $array_wheres = array_merge( $array_wheres, [ 'inv_productos.inv_grupo_id' => $grupo_inventario_id ] );
        }

        if ( $inv_bodega_id != '')
        {
          $array_wheres = array_merge( $array_wheres, [ 'inv_movimientos.inv_bodega_id' => $inv_bodega_id ] );
        }
        
        return InvMovimiento::leftJoin('inv_productos','inv_productos.id','=','inv_movimientos.inv_producto_id')
                            ->where( $array_wheres )
                            ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id)
                            ->select(
                                        'inv_productos.id AS item_id',
                                        DB::raw('sum(inv_movimientos.cantidad) as cantidad_total_movimiento'),
                                        DB::raw('sum(inv_movimientos.costo_total) as costo_total_movimiento') 
                                    )
                            ->groupBy( 'inv_movimientos.inv_producto_id' )
                            ->get();
    }

    public static function get_suma_movimientos($grupo_inventario_id, $inv_bodega_id, $fecha_inicial, $fecha_final, $tipo_movimiento, $hora_inicio = null, $hora_finalizacion = null)
    {
        $array_wheres = [];

        if ( $grupo_inventario_id != '')
        {
          $array_wheres = array_merge( $array_wheres, [ 'inv_productos.inv_grupo_id' => $grupo_inventario_id ] );
        }

        if ( $inv_bodega_id != '')
        {
          $array_wheres = array_merge( $array_wheres, [ 'inv_movimientos.inv_bodega_id' => $inv_bodega_id ] );
        }

        if ( $tipo_movimiento != '')
        {
          $array_wheres = array_merge( $array_wheres, [ 'inv_motivos.movimiento' => $tipo_movimiento ] );
        }

        return InvMovimiento::leftJoin('inv_productos','inv_productos.id','=','inv_movimientos.inv_producto_id')
                            ->leftJoin('inv_doc_encabezados','inv_doc_encabezados.id','=','inv_movimientos.inv_doc_encabezado_id')
                            ->leftJoin('inv_motivos','inv_motivos.id','=','inv_movimientos.inv_motivo_id')
                            ->where( $array_wheres )
                            ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id)
                            ->entreFechasHoras($fecha_inicial, $fecha_final, $hora_inicio, $hora_finalizacion)
                            ->select(
                                        'inv_productos.id AS item_id',
                                        DB::raw('sum(inv_movimientos.cantidad) as cantidad_total_movimiento'),
                                        DB::raw('sum(inv_movimientos.costo_total) as costo_total_movimiento') 
                                    )
                            ->groupBy( 'inv_movimientos.inv_producto_id' )
                            ->get();
    }

    public static function get_suma_movimientos_por_motivo($grupo_inventario_id, $inv_bodega_id, $fecha_inicial, $fecha_final, $tipo_movimiento, $hora_inicio = null, $hora_finalizacion = null)
    {
        $array_wheres = [];

        if ( $grupo_inventario_id != '')
        {
          $array_wheres = array_merge( $array_wheres, [ 'inv_productos.inv_grupo_id' => $grupo_inventario_id ] );
        }

        if ( $inv_bodega_id != '')
        {
          $array_wheres = array_merge( $array_wheres, [ 'inv_movimientos.inv_bodega_id' => $inv_bodega_id ] );
        }

        if ( $tipo_movimiento != '')
        {
          $array_wheres = array_merge( $array_wheres, [ 'inv_motivos.movimiento' => $tipo_movimiento ] );
        }

        return InvMovimiento::leftJoin('inv_productos','inv_productos.id','=','inv_movimientos.inv_producto_id')
                            ->leftJoin('inv_doc_encabezados','inv_doc_encabezados.id','=','inv_movimientos.inv_doc_encabezado_id')
                            ->leftJoin('inv_motivos','inv_motivos.id','=','inv_movimientos.inv_motivo_id')
                            ->where( $array_wheres )
                            ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id)
                            ->entreFechasHoras($fecha_inicial, $fecha_final, $hora_inicio, $hora_finalizacion)
                            ->select(
                                        'inv_productos.id AS item_id',
                                        'inv_motivos.id AS motivo_id',
                                        'inv_motivos.descripcion AS motivo_descripcion',
                                        DB::raw('sum(inv_movimientos.cantidad) as cantidad_total_movimiento'),
                                        DB::raw('sum(inv_movimientos.costo_total) as costo_total_movimiento') 
                                    )
                            ->groupBy( 'inv_productos.id', 'inv_motivos.id', 'inv_motivos.descripcion' )
                            ->orderBy( 'inv_motivos.id' )
                            ->get();
    }

    public static function get_movimiento($id_producto, $id_bodega, $fecha_inicial, $fecha_final )
    {
        return InvMovimiento::leftJoin('inv_productos','inv_productos.id','=','inv_movimientos.inv_producto_id')
                                ->leftJoin('inv_doc_encabezados','inv_doc_encabezados.id','=','inv_movimientos.inv_doc_encabezado_id')
                                ->leftJoin('inv_motivos','inv_motivos.id','=','inv_movimientos.inv_motivo_id')
                                ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id)
                                ->where('inv_movimientos.inv_bodega_id','=',$id_bodega)
                                ->where('inv_movimientos.inv_producto_id','=',$id_producto)
                                ->whereBetween('inv_doc_encabezados.fecha', [$fecha_inicial, $fecha_final])
                                ->select('inv_doc_encabezados.id',
                                        'inv_doc_encabezados.fecha',
                                        'inv_motivos.movimiento',
                                        'inv_movimientos.inv_doc_encabezado_id',
                                        'inv_movimientos.core_tipo_doc_app_id',
                                        'inv_movimientos.consecutivo',
                                        'inv_movimientos.cantidad',
                                        'inv_movimientos.costo_unitario',
                                        'inv_movimientos.costo_total',
                                        'inv_movimientos.core_tipo_transaccion_id')
                                ->orderBy('inv_movimientos.fecha')
                                ->orderBy('inv_movimientos.created_at')
                                ->get();
    }

    public static function get_movimiento2($id_producto, $id_bodega, $fecha_inicial, $fecha_final, $tercero_id, $hora_inicio = null, $hora_finalizacion = null)
    {
        $array_wheres = [
            [ 'inv_movimientos.core_empresa_id', '=', Auth::user()->empresa_id],
            [ 'inv_movimientos.inv_bodega_id', '=', $id_bodega],
            [ 'inv_movimientos.inv_producto_id', '=', $id_producto]
        ];

        if ($tercero_id != 0) {
            $array_wheres = array_merge($array_wheres, [ 'inv_movimientos.core_tercero_id' => $tercero_id]);
        }

        return InvMovimiento::leftJoin('inv_productos','inv_productos.id','=','inv_movimientos.inv_producto_id')
                                ->leftJoin('inv_doc_encabezados','inv_doc_encabezados.id','=','inv_movimientos.inv_doc_encabezado_id')
                                ->leftJoin('core_tipos_docs_apps', 'core_tipos_docs_apps.id', '=', 'inv_doc_encabezados.core_tipo_doc_app_id')
                                ->leftJoin('core_terceros', 'core_terceros.id', '=', 'inv_doc_encabezados.core_tercero_id')
                                ->leftJoin('sys_tipos_transacciones', 'sys_tipos_transacciones.id', '=', 'inv_movimientos.core_tipo_transaccion_id')
                                ->leftJoin('inv_motivos','inv_motivos.id','=','inv_movimientos.inv_motivo_id')
                                ->where( $array_wheres )
                                ->entreFechasHorasReporteMovimientos($fecha_inicial, $fecha_final, $hora_inicio, $hora_finalizacion)
                                ->select('inv_movimientos.core_tipo_doc_app_id',
                                        'inv_movimientos.fecha',
                                        'inv_movimientos.hora_inicio',
                                        'inv_movimientos.hora_finalizacion',
                                        'inv_movimientos.created_at',
                                        'inv_doc_encabezados.created_at AS documento_created_at',
                                        DB::raw(self::fechaHoraEfectivaInventarioSql() . ' AS fecha_hora_efectiva'),
                                        'inv_movimientos.turno_operativo_id',
                                        'kardex_turno_operativo.cerrado_en AS turno_cerrado_en',
                                        DB::raw(self::fechaHoraTurnoAjusteOrigenSql() . ' AS turno_origen_ajuste_cerrado_en'),
                                        'inv_motivos.movimiento',
                                        'inv_movimientos.inv_doc_encabezado_id',
                                        'inv_movimientos.inv_producto_id',
                                        'inv_movimientos.cantidad',
                                        'inv_movimientos.costo_unitario',
                                        'inv_movimientos.costo_total',
                                        'inv_movimientos.core_tipo_transaccion_id',
                                        'inv_movimientos.consecutivo',
                                        'inv_doc_encabezados.id AS documento_id',
                                        DB::raw('CONCAT(core_tipos_docs_apps.prefijo," ",inv_doc_encabezados.consecutivo) AS documento'),
                                        DB::raw('CONCAT(core_terceros.nombre1," ",core_terceros.otros_nombres," ",core_terceros.apellido1," ",core_terceros.apellido2," ",core_terceros.razon_social) AS tercero'),
                                        'sys_tipos_transacciones.core_modelo_id')
                                ->ordenCronologicoKardex()
                                ->get();
    }

    /**
     * Orden operacional del kardex.
     *
     * Los ajustes creados después del cierre conservan el turno del hecho que
     * corrigen, por lo que deben quedar antes de los movimientos del turno
     * siguiente. Los movimientos tradicionales o administrativos sin turno
     * usan la fecha del movimiento y la hora de creación del documento.
     */
    public function scopeOrdenCronologicoKardex($query)
    {
        return $query
            ->leftJoin('core_turnos_operativos AS kardex_turno_operativo', function ($join) {
                $join->on('kardex_turno_operativo.id', '=', 'inv_movimientos.turno_operativo_id')
                    ->on('kardex_turno_operativo.core_empresa_id', '=', 'inv_movimientos.core_empresa_id');
            })
            ->orderByRaw(self::fechaHoraOrdenKardexSql() . ' ASC')
            ->orderBy('inv_movimientos.created_at', 'ASC')
            ->orderBy('inv_movimientos.id', 'ASC');
    }

    /**
     * Recuperación histórica inequívoca para ajustes creados antes de persistir
     * correctamente turno_operativo_id. La subconsulta escalar evita que una
     * relación huérfana multiplique las filas del kardex.
     */
    protected static function fechaHoraTurnoAjusteOrigenSql()
    {
        return '(SELECT ' . self::fechaHoraDentroTurnoSql('turno_origen') . ' '
            . 'FROM inv_documentos_relacionados relacion_origen '
            . 'INNER JOIN inv_doc_encabezados inventario_fisico_origen '
            . 'ON inventario_fisico_origen.id = relacion_origen.inv_doc_encabezado_origen_id '
            . 'AND inventario_fisico_origen.core_tipo_transaccion_id = '
            . InvDocumentoRelacionado::TIPO_TRANSACCION_INVENTARIO_FISICO . ' '
            . 'INNER JOIN core_turnos_operativos turno_origen '
            . 'ON turno_origen.id = inventario_fisico_origen.turno_operativo_id '
            . 'AND turno_origen.core_empresa_id = inventario_fisico_origen.core_empresa_id '
            . 'WHERE relacion_origen.inv_doc_encabezado_relacionado_id = inv_movimientos.inv_doc_encabezado_id '
            . "AND relacion_origen.tipo_relacion = '" . InvDocumentoRelacionado::TIPO_IF_AJUSTE . "' "
            . 'AND inventario_fisico_origen.core_empresa_id = inv_movimientos.core_empresa_id '
            . 'ORDER BY relacion_origen.id DESC LIMIT 1)';
    }

    /** Los límites del turno son inclusivos y pueden abarcar varios días. */
    protected static function fechaHoraDentroTurnoSql($alias)
    {
        return 'CASE WHEN inv_movimientos.created_at BETWEEN ' . $alias . '.abierto_en '
            . 'AND ' . $alias . '.cerrado_en THEN inv_movimientos.created_at '
            . 'ELSE ' . $alias . '.cerrado_en END';
    }

    /** Conserva created_at dentro del turno; fuera del rango utiliza su cierre. */
    public static function fechaHoraEfectivaInventarioSql($sinTurnoSql = null)
    {
        $sinTurnoSql = $sinTurnoSql ?: 'inv_movimientos.created_at';
        return 'CASE WHEN inv_movimientos.turno_operativo_id IS NOT NULL '
            . 'OR inv_movimientos.core_tipo_transaccion_id = 28 THEN COALESCE('
            . '(SELECT ' . self::fechaHoraDentroTurnoSql('turno_ajuste')
            . ' FROM core_turnos_operativos turno_ajuste '
            . 'WHERE turno_ajuste.id = inv_movimientos.turno_operativo_id '
            . 'AND turno_ajuste.core_empresa_id = inv_movimientos.core_empresa_id), '
            . 'CASE WHEN inv_movimientos.core_tipo_transaccion_id = 28 THEN '
            . self::fechaHoraTurnoAjusteOrigenSql() . ' ELSE NULL END, ' . $sinTurnoSql . ') '
            . 'ELSE ' . $sinTurnoSql . ' END';
    }

    /** Mantiene los rangos explícitos para movimientos sin turno. */
    public static function fechaHoraReporteMovimientosSql($inicio = false)
    {
        $horas = $inicio
            ? 'inv_movimientos.hora_inicio, inv_movimientos.hora_finalizacion'
            : 'inv_movimientos.hora_finalizacion, inv_movimientos.hora_inicio';

        $creacion = 'TIMESTAMP(inv_movimientos.fecha, TIME(' . self::fechaHoraCreacionDocumentoSql() . '))';
        $sinTurno = "CASE WHEN COALESCE(inv_movimientos.hora_inicio, '00:00:00') = '00:00:00' "
            . "AND COALESCE(inv_movimientos.hora_finalizacion, '00:00:00') = '00:00:00' THEN "
            . $creacion . ' ELSE COALESCE('
            . 'TIMESTAMP(inv_movimientos.fecha, COALESCE(' . $horas . ')), '
            . $creacion . ') END';

        // Los ajustes sin turno también usan la fecha documental; los ajustes
        // vinculados a un IF con turno conservan la recuperación de su cierre.
        return self::fechaHoraEfectivaInventarioSql($sinTurno);
    }

    /** Opción de presentación: no modifica fechas, horas ni cortes de existencias. */
    public static function fechaHoraOrdenKardexSql()
    {
        $normal = self::fechaHoraReporteMovimientosSql(false);
        if (!(int)config('inventarios.kardex_fecha_posterior_al_final_dia', 0)) {
            return $normal;
        }
        $sinTurno = 'CASE WHEN inv_movimientos.fecha > DATE(' . self::fechaHoraCreacionDocumentoSql() . ') '
            . "THEN TIMESTAMP(inv_movimientos.fecha, '23:59:59') ELSE " . $normal . ' END';
        // El turno directo o recuperado desde el IF conserva su cronología.
        return self::fechaHoraEfectivaInventarioSql($sinTurno);
    }

    /** La edición puede recrear los movimientos sin cambiar la creación del documento. */
    public static function fechaHoraCreacionDocumentoSql()
    {
        return 'COALESCE((SELECT documento_kardex.created_at FROM inv_doc_encabezados documento_kardex '
            . 'WHERE documento_kardex.id = inv_movimientos.inv_doc_encabezado_id '
            . 'AND documento_kardex.core_empresa_id = inv_movimientos.core_empresa_id), inv_movimientos.created_at)';
    }

    public static function get_movimiento_transacciones_ventas( $fecha_inicial, $fecha_final )
    {
        /*              MOTIVOS DE INVENTARIOS
            ID  Desccrpcion                         Transacción asociada        Movimiento
            17  Remisión de ventas                  Remisión de ventas          salida
            15  Devolución en ventas                Devolución en ventas        entrada
            10  Ventas Estándar                     Venta                       salida
        */

        return InvMovimiento::leftJoin('inv_doc_encabezados','inv_doc_encabezados.id','=','inv_movimientos.inv_doc_encabezado_id')
                            ->whereIn( 'inv_movimientos.inv_motivo_id', [ 10, 15, 17] )
                            ->whereBetween('inv_doc_encabezados.fecha', [ $fecha_inicial, $fecha_final ] )
                            ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id)
                            ->get();
    }

    public static function get_existencia_producto($producto_id, $bodega_id, $fecha_corte, $hora_inicio = null, $hora_finalizacion = null, $usarCierreTurnoInventarioFisico = false)
    {
        $fecha_corte = \Carbon\Carbon::parse( $fecha_corte )->format('Y-m-d');

        $array_wheres = [
            ['inv_movimientos.core_empresa_id', '=', Auth::user()->empresa_id],
            ['inv_movimientos.inv_producto_id', '=', $producto_id]
        ]; // Todos

        if((int)$bodega_id != 0)
        {
            $array_wheres = array_merge( $array_wheres, [
                ['inv_movimientos.inv_bodega_id', '=', $bodega_id]
            ]);
        }

        $query = InvMovimiento::where( $array_wheres );

        if ($usarCierreTurnoInventarioFisico) {
            $query->hastaCierreTurnoInventarioFisico($fecha_corte, $hora_inicio, $hora_finalizacion);
        } else {
            $query->hastaFechaHora($fecha_corte, $hora_inicio, $hora_finalizacion);
        }

        return $query->select(
                            DB::raw('sum(inv_movimientos.cantidad) as Cantidad'),
                            DB::raw('sum(inv_movimientos.costo_total) as Costo')
                        )
                    ->get()[0];
    }

    public static function get_existencia_actual( $producto_id, $bodega_id, $fecha_corte )
    {
        $fecha_corte = \Carbon\Carbon::parse( $fecha_corte )->format('Y-m-d');
        
        $existencia_actual = InvMovimiento::where('inv_bodega_id','=',$bodega_id)
                                ->where('inv_producto_id','=',$producto_id)
                                ->where('inv_movimientos.core_empresa_id', Auth::user()->empresa_id)
                                ->where('fecha','<=',$fecha_corte)
                                ->sum('cantidad');

        if ( $existencia_actual == null )
        {
            $existencia_actual = 0;
        }

        return round( $existencia_actual, 2);
    }

    // Retorna un objeto o un valor null
    public static function validar_saldo_movimientos_posteriores( $bodega_id, $producto_id, $fecha, $cantidad_nueva, $saldo_a_la_fecha, $tipo_movimiento, $cantidad_anterior = null)
    {
        // El tipo_movimiento debe indicar el movimiento de la transacción que se está haciendo

        if ( $tipo_movimiento == 'entrada' )
        {
            return [null, null];
        }

        if ( $saldo_a_la_fecha == 'no')
        {
            // La cantidad anterior se debe tener en cuenta para el cálculo del saldo a la fecha
            if ( is_null($cantidad_anterior) )
            {
                $cantidad_anterior = 0;
            }

            $saldo_a_la_fecha = InvMovimiento::get_existencia_actual( $producto_id, $bodega_id, $fecha );
            if ($tipo_movimiento == 'entrada')
            {
                $saldo_a_la_fecha = $saldo_a_la_fecha - $cantidad_anterior + $cantidad_nueva;
            }else{
                // Si es 'salida'
                $saldo_a_la_fecha = $saldo_a_la_fecha + $cantidad_anterior - $cantidad_nueva;
            }

            if ( $saldo_a_la_fecha < 0 )
            {
                return [ (object)[ 'id' => 0], [$saldo_a_la_fecha] ];
            }
        }

        // Cuando se envía un saldo_a_la_fecha, ya viene sumada o restada la nueva_cantidad
        $saldo_anterior =  (float)$saldo_a_la_fecha;
        $vec_saldo[0] = (float)$saldo_a_la_fecha;


        // Se empieza a validar desde la FECHA SIGUIENTE a la fecha de la línea que se está modificando
        $movimiento_posterior = InvMovimiento::get_movimiento($producto_id, $bodega_id, date( "Y-m-d", strtotime($fecha."+ 1 days") ), '2050-12-31' );

        
        $saldo_linea = 0; // validador

        $k = 1;
        
        foreach ($movimiento_posterior as $linea_movimiento)
        {/**/
            $saldo_linea = $saldo_anterior + $linea_movimiento->cantidad; // $linea_movimiento->cantidad puede ser + ó -

            $vec_saldo[$k] = $saldo_linea;//.' / '.$linea_movimiento->cantidad;
            
            $k++;
            if ( $saldo_linea < 0 )
            {
                //return $linea_movimiento;
                return [$linea_movimiento,$vec_saldo];
            }
            $saldo_anterior = $saldo_linea;
        }

        return [null, null];
    }

    // Valida que no haya saldos negativos en moviminetos posteriores para CADA LÍNEA de registro de un documento de inventarios
    // Se usa cuando se va a anular un documento o cuando se vaya cambiar la fecha, al hacer notas creditos, entre otras transacciones, 
    // WARNING!!!! Falta la validación cuando se vaya a cambiar de fecha
    public static function validar_saldo_movimientos_posteriores_todas_lineas( $inv_doc_encabezado, $nueva_fecha, $operacion, $tipo_movimiento )
    {
        if ((int)config('ventas.permitir_inventarios_negativos')) {
            return 0;
        }

        // Para anulación, todos los registros, se asume: NUEVA CANTIDAD = 0
        $lineas_documento = InvDocRegistro::where('inv_doc_encabezado_id', $inv_doc_encabezado->id)->get();
        $conta = 1;
        foreach ($lineas_documento as $linea)
        {            
            if ( $linea->item->tipo == 'servicio' )
            {
                continue;
            }

            $motivo_movimiento = $linea->motivo->movimiento;

            if ( $tipo_movimiento == 'segun_motivo' )
            {
                // Al anular se intercambian los tipos de movimientos
                if ( $operacion == 'anular' )
                {
                    if ( $motivo_movimiento == 'entrada')
                    {
                        $motivo_movimiento = 'salida';
                    }else{
                        $motivo_movimiento = 'entrada';
                    }
                }

            }

            $linea_saldo_negativo = InvMovimiento::validar_saldo_movimientos_posteriores( $linea->inv_bodega_id, $linea->inv_producto_id, $inv_doc_encabezado->fecha, $linea->cantidad, 'no', $motivo_movimiento);
            
            if ( $linea_saldo_negativo[0] != null )
            {
                if ( $linea_saldo_negativo[0]->id == 0)
                {
                    return 'Saldo negativo a la fecha.'.' Producto: '.InvProducto::find($linea->inv_producto_id)->descripcion.', Saldo: '.end($linea_saldo_negativo[1]);
                }
                
                $doc_inventario = InvDocEncabezado::get_registro_impresion( $linea_saldo_negativo[0]->inv_doc_encabezado_id );
                return 'La transacción arroja saldos negativos en movimentos posteriores. Fecha: '.$doc_inventario->fecha.', Documento: '.$doc_inventario->documento_transaccion_prefijo_consecutivo.', Saldo: '.end($linea_saldo_negativo[1]);
            }

            $conta++;

        }

        return 0;
    }

    /*
        Esta función obtiene el saldo de una fecha, excluyendo o como si no hubiese existido una cantidad específica correspondiente a una línea de los movimientos de esa fecha.
    */
    public static function get_saldo_original_a_la_fecha( $producto_id, $bodega_id, $fecha, $cantidad_linea, $tipo_movimiento)
    {
        if ( $tipo_movimiento == 'entrada' )
        {
            /*
              Como es un movimiento de entrada de inventario
              Para el saldo_original_a_la_fecha de la línea a editar se usa la fórmula:
              $saldo_original_a_la_fecha = $saldo_un_dia_antes + $saldo_a_la_fecha_movimiento - $cantidad_linea_editar;

              $saldo_original_a_la_fecha: es el saldo a la fecha como si no hubiese existido la línea que se está editando.
              $saldo_a_la_fecha_movimiento: es el saldo teniendo en cuenta todas las transacciones de la fecha (incluida la cantidad de la línea a excluir, por eso se le resta)
            */
            //$saldo_un_dia_antes = InvMovimiento::get_existencia_actual( $producto_id, $bodega_id, date( "Y-m-d", strtotime($fecha."- 1 days") ) );

            //$saldo_original_a_la_fecha = $saldo_un_dia_antes + InvMovimiento::get_existencia_actual( $producto_id, $bodega_id, $fecha ) - $cantidad_linea;
              $saldo_original_a_la_fecha = $cantidad_linea - InvMovimiento::get_existencia_actual( $producto_id, $bodega_id, $fecha );
        }else{
            /*
              El valor devuelto por get_existencia_actual() ya tiene incluido la cantidad de la factura. Por tanto, como el movimiento de ventas es de salida, se le suma nuevamente la cantidad de la factura a la existencia actual para obtener el saldo_original_a_la_fecha.
              $saldo_original_a_la_fecha: es el saldo a la fecha como si no hubiese existido la línea que se está editando.
            */
            $saldo_original_a_la_fecha = InvMovimiento::get_existencia_actual( $producto_id, $bodega_id, $fecha ) + $cantidad_linea;
        }

        return $saldo_original_a_la_fecha;
    }


    // ***********   NUEVO: AGOSTO DE 2021    ***********

    public static function get_cantidad_existencia_item( $item_id, $bodega_id, $fecha_corte )
    {
        $array_wheres = [
                            [ 'core_empresa_id', '=', Auth::user()->empresa_id ],
                            [ 'inv_producto_id', '=', $item_id ],
                            [ 'inv_bodega_id', '=', $bodega_id ],
                            [ 'fecha', '<=', $fecha_corte ]
                        ];
        
        $existencia_actual = InvMovimiento::where( $array_wheres )->sum('cantidad');

        if ( is_null($existencia_actual) )
        {
            $existencia_actual = 0;
        }

        return $existencia_actual;
    }
}
