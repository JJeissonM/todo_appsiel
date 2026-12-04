<?php

namespace App\Ventas\Services;

class ProfitabilityReportService
{
    public static function opciones_campo_select()
    {
        $options = ['' => 'Todos'];
        foreach (\App\VentasPos\Pdv::where('core_empresa_id', \Illuminate\Support\Facades\Auth::user()->empresa_id)
            ->orderBy('descripcion')->get() as $pdv) {
            $options[$pdv->id] = $pdv->descripcion;
        }
        return $options;
    }

    public static function filterByPdv($query, $pdvId)
    {
        // Match the entire document identity; EXISTS avoids multiplying sales rows.
        return $query->whereRaw('EXISTS (SELECT 1 FROM vtas_pos_doc_encabezados AS rentabilidad_pdv
            WHERE rentabilidad_pdv.pdv_id = ?
            AND rentabilidad_pdv.core_empresa_id = vtas_movimientos.core_empresa_id
            AND rentabilidad_pdv.core_tipo_transaccion_id = vtas_movimientos.core_tipo_transaccion_id
            AND rentabilidad_pdv.core_tipo_doc_app_id = vtas_movimientos.core_tipo_doc_app_id
            AND rentabilidad_pdv.consecutivo = vtas_movimientos.consecutivo)', [$pdvId]);
    }

    /** Sum each document only once, even when a product has repeated sales lines. */
    public static function sumDocumentCosts(array $costs, $documentIds)
    {
        $total = 0;
        foreach (array_unique($documentIds) as $id) {
            $total += isset($costs[$id]) ? $costs[$id] : 0;
        }
        return -$total;
    }

    public static function inventoryCosts($movement, $group, $from, $to, $company)
    {
        $field = $group === 'core_tercero_id' ? 'core_tercero_id' : 'inv_producto_id';
        $documents = [];
        foreach ($movement as $rows) {
            foreach ($rows as $row) {
                $documents[$row->remision_doc_encabezado_id] = $row->remision_doc_encabezado_id;
            }
        }
        $costs = [];
        foreach (array_chunk(array_values($documents), 1000) as $ids) {
            $rows = \Illuminate\Support\Facades\DB::table('inv_movimientos as m')
                ->join('inv_doc_encabezados as h', 'h.id', '=', 'm.inv_doc_encabezado_id')
                ->where('m.core_empresa_id', $company)
                ->whereIn('m.inv_motivo_id', [10, 15, 17])
                ->whereBetween('h.fecha', [$from, $to])
                ->whereIn('m.inv_doc_encabezado_id', $ids)
                ->select('m.' . $field . ' as group_id', 'm.inv_doc_encabezado_id',
                    \Illuminate\Support\Facades\DB::raw('SUM(m.costo_total) as cost'))
                ->groupBy('m.' . $field, 'm.inv_doc_encabezado_id')->get();
            foreach ($rows as $row) {
                $costs[$row->group_id][$row->inv_doc_encabezado_id] = (float)$row->cost;
            }
        }
        return $costs;
    }

    public static function latestPurchases($productIds, $company)
    {
        $result = [];
        foreach (array_chunk(array_unique($productIds), 1000) as $ids) {
            $latest = \Illuminate\Support\Facades\DB::table('compras_movimientos')
                ->where('core_empresa_id', $company)->whereIn('inv_producto_id', $ids)
                ->select(\Illuminate\Support\Facades\DB::raw('MAX(id) as id'))
                ->groupBy('inv_producto_id')->get();
            $latestIds = array_map(function ($row) { return $row->id; }, $latest);
            if (!$latestIds) { continue; }
            foreach (\Illuminate\Support\Facades\DB::table('compras_movimientos')
                ->whereIn('id', $latestIds)->get(['inv_producto_id', 'base_impuesto', 'cantidad']) as $row) {
                if ((float)$row->cantidad != 0) {
                    $result[$row->inv_producto_id] = $row->base_impuesto / $row->cantidad;
                }
            }
        }
        return $result;
    }

    public static function sortRows(array $rows, $order = null)
    {
        if ($order === 'id' || $order === 'alfabetico') {
            usort($rows, function ($a, $b) use ($order) {
                if ($order === 'alfabetico') {
                    $nameA = \Illuminate\Support\Str::ascii(mb_strtolower($a['orden_nombre'], 'UTF-8'));
                    $nameB = \Illuminate\Support\Str::ascii(mb_strtolower($b['orden_nombre'], 'UTF-8'));
                    $result = strcmp($nameA, $nameB);
                    if ($result !== 0) {
                        return $result;
                    }
                }
                if ($a['orden_id'] == $b['orden_id']) {
                    return 0;
                }
                return $a['orden_id'] < $b['orden_id'] ? -1 : 1;
            });
        } else {
            // Keep the original tie-breaking behavior when no new order is chosen.
            foreach ($rows as &$row) {
                unset($row['orden_id'], $row['orden_nombre']);
            }
            unset($row);
            $prices = array_column($rows, 'precio');
            array_multisort($prices, SORT_DESC, $rows);
        }
        return $rows;
    }
}
