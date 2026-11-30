<?php

namespace App\FacturacionElectronica\Services;

use App\Ventas\VtasDocEncabezado;

class CreditNoteLimitService
{
    /** Al guardar se ejecuta dentro de la transacción que bloquea la factura padre. */
    public function validate($invoice, $note)
    {
        if (!$invoice || !$note || (int)$note->ventas_doc_relacionado_id !== (int)$invoice->id
            || (int)$note->core_empresa_id !== (int)$invoice->core_empresa_id) {
            throw new \InvalidArgumentException('La nota crédito no corresponde a la factura indicada.');
        }

        $previous = VtasDocEncabezado::where('core_empresa_id', $invoice->core_empresa_id)
            ->where('ventas_doc_relacionado_id', $invoice->id)
            ->where('core_tipo_transaccion_id', 53)
            ->where('id', '<>', $note->id)
            ->where('estado', '<>', 'Anulado')
            ->get(['valor_total']);

        // El total de la nota ya incorpora los ajustes; no sumarlos dos veces.
        $credited = 0;
        foreach ($previous as $other) {
            $credited += (int)round(abs((float)$other->valor_total) * 100);
        }
        $total = (int)round(((float)$invoice->valor_total + (float)$invoice->valor_ajuste_al_peso
            + (float)$invoice->valor_total_bolsas) * 100);
        $requested = (int)round(abs((float)$note->valor_total) * 100);
        if ($requested + $credited > $total) {
            throw new \InvalidArgumentException('Las notas crédito superan el total de la factura. Total factura: $'
                . number_format($total / 100, 2, ',', '.') . '; otras notas: $'
                . number_format($credited / 100, 2, ',', '.') . '; disponible: $'
                . number_format(max(0, $total - $credited) / 100, 2, ',', '.') . '; esta nota: $'
                . number_format($requested / 100, 2, ',', '.') . '. Revise las notas antes de continuar.');
        }
    }
}
