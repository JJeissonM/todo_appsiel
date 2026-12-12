<?php

namespace App\Inventarios\Services;

class PhysicalBalancePresentation
{
    public static function prepare(array $balance)
    {
        $columns = [];
        $used = [];
        foreach (['entradas', 'salidas'] as $type) {
            foreach ($balance['motivos_' . $type] as $reason) {
                $visible = false;
                foreach ($balance['items'] as $item) {
                    $values = $item->{$type . '_por_motivo'};
                    // No ocultar un motivo por compensaciones entre productos.
                    if ((float)($values[$reason->id] ?? 0) != 0.0) {
                        $visible = true;
                        break;
                    }
                }
                if (!$visible) {
                    continue;
                }
                preg_match_all('/[\p{L}\p{N}]+/u', $reason->descripcion, $words);
                $initials = '';
                foreach ($words[0] as $word) {
                    $initials .= mb_substr($word, 0, 1, 'UTF-8');
                }
                $initials = mb_strtoupper($initials ?: 'M', 'UTF-8');
                $label = $initials;
                $suffix = 2;
                while (isset($used[$label])) {
                    $label = $initials . $suffix++;
                }
                $used[$label] = true;
                $columns[] = (object)['id' => $reason->id, 'descripcion' => $reason->descripcion,
                    'tipo' => $type, 'sigla' => $label];
            }
        }
        // Anchura acotada incluso si todos los motivos tienen cantidades.
        return ['columns' => $columns, 'blocks' => empty($columns) ? [[]] : array_chunk($columns, 5)];
    }
}
