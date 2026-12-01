<?php

namespace App\Nomina\Services;

class CierreSemestralPrima
{
    const OBSERVACION = 'CIERRE SEMESTRAL DE PRIMA.';

    public static function corresponde($fecha, $prestacion)
    {
        return $prestacion === 'prima_legal' && in_array(substr($fecha, 5, 2), ['06', '12'], true)
            && substr(PeriodoPrestaciones::cierre($fecha), 8, 2) === '30';
    }

    public static function calcular($anterior, $pagado, $ordinario)
    {
        $anterior = round($anterior, 0);
        $pagado = round($pagado, 0);
        $ordinario = round($ordinario, 0);
        if ($pagado < 0 || ($pagado == 0 && $anterior + $ordinario != 0)) {
            throw new \RuntimeException('La prima tiene saldo pendiente y no registra pago verificable para cerrar el semestre. Revise la liquidación; no se eliminará la obligación.');
        }
        $mensual = $pagado - $anterior;
        $ajuste = $mensual - $ordinario;
        return [
            'valor_consolidado_mes' => $mensual, 'valor_pagado_mes' => $pagado,
            'valor_acumulado' => 0, 'dias_acumulados' => 0,
            'observacion' => self::OBSERVACION . ' Provisión ordinaria: ' . $ordinario
                . '. Ajuste de provisión: ' . $ajuste . '. Valor liquidado en nomina: ' . $pagado
                . '. Provisión neta del mes: ' . $mensual . '. Saldo final: 0.'
        ];
    }

    public static function es_reversion_valida($fila)
    {
        return static::corresponde($fila->fecha_fin_mes, $fila->tipo_prestacion)
            && strpos((string)$fila->observacion, static::OBSERVACION) === 0
            && (float)$fila->valor_consolidado_mes < 0 && (float)$fila->valor_pagado_mes >= 0
            && (float)$fila->valor_acumulado === 0.0
            && abs($fila->valor_acumulado_mes_anterior + $fila->valor_consolidado_mes - $fila->valor_pagado_mes) < 0.001;
    }
}
