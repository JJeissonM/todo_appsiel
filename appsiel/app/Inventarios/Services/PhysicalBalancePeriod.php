<?php

namespace App\Inventarios\Services;

use App\Inventarios\InvMovimiento;
use Carbon\Carbon;

class PhysicalBalancePeriod
{
    public static function range($document, $shift)
    {
        if (!(int)$document->turno_operativo_id) {
            return null;
        }
        if (!$shift || (int)$shift->core_empresa_id !== (int)$document->core_empresa_id
            || (int)$shift->id !== (int)$document->turno_operativo_id
            || !$shift->abierto_en || !$shift->cerrado_en) {
            throw new \InvalidArgumentException('El balance requiere un turno asociado válido y cerrado. No se puede sustituir por un balance diario.');
        }
        $opening = Carbon::parse($shift->abierto_en);
        $closing = Carbon::parse($shift->cerrado_en);
        if ($closing->lt($opening)) {
            throw new \InvalidArgumentException('El cierre del turno es anterior a su apertura. Revise las fechas del turno.');
        }
        return ['opening_at' => $opening->format('Y-m-d H:i:s'),
            'closing_at' => $closing->format('Y-m-d H:i:s'),
            'opening_date' => $opening->format('Y-m-d'),
            'closing_date' => $closing->format('Y-m-d')];
    }

    public static function before($query, $date, $range)
    {
        return $range
            ? $query->whereRaw(InvMovimiento::fechaHoraReporteMovimientosSql() . ' < ?', [$range['opening_at']])
            : $query->where('inv_movimientos.fecha', '<', $date);
    }

    public static function during($query, $date, $range, array $adjustments)
    {
        return $query->where(function ($query) use ($date, $range, $adjustments) {
            if ($range) {
                $query->whereRaw(InvMovimiento::fechaHoraReporteMovimientosSql() . ' BETWEEN ? AND ?',
                    [$range['opening_at'], $range['closing_at']]);
            } else {
                $query->where('inv_movimientos.fecha', '=', $date);
            }
            if (!empty($adjustments)) {
                $query->orWhereIn('inv_movimientos.inv_doc_encabezado_id', $adjustments);
            }
        });
    }
}
