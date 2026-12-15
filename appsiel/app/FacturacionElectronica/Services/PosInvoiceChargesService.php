<?php

namespace App\FacturacionElectronica\Services;

use App\Ventas\VtasDocEncabezado;
use App\Ventas\VtasDocRegistro;
use App\VentasPos\FacturaPos;
use App\VentasPos\Services\TipService;
use App\VentasPos\Services\DatafonoService;
use App\VentasPos\Services\PaymentReconciliationService;

class PosInvoiceChargesService
{
    /** Cargos globales de DATAICO: base_amount es el importe, discount define el signo.
     * https://portaldelcliente.dataico.com/es/knowledge/error-api-response-3
     */
    public function getCharges($invoice)
    {
        $pos = $this->findPosInvoice($invoice);
        $adjustment = round((float)$invoice->valor_ajuste_al_peso, 2);
        $bags = round((float)$invoice->valor_total_bolsas, 2);
        if (abs($bags) >= 0.01 && config('facturacion_electronica.proveedor_tecnologico_default') !== 'OSEI') {
            throw new \UnexpectedValueException('El cobro de bolsas debe representarse con su impuesto en las líneas electrónicas.');
        }
        if (!$pos) {
            if ($adjustment != 0 || $bags != 0) {
                throw new \UnexpectedValueException('No se encontró la factura POS de origen para verificar los cargos de bolsas y/o el ajuste al peso.');
            }
            return [];
        }

        $tip = round((new TipService())->get_tip_amount($pos), 2);
        $fee = round((new DatafonoService())->get_datafono_amount($pos), 2);
        $charges = [];
        foreach (['BOLSAS' => $bags, 'PROPINA' => $tip, 'COMISION DATAFONO' => $fee, 'REDONDEO' => $adjustment] as $reason => $amount) {
            if ($amount != 0) {
                $charges[] = ['reason' => $reason, 'base_amount' => abs($amount), 'discount' => $amount < 0];
            }
        }
        if ($charges && !in_array(config('facturacion_electronica.proveedor_tecnologico_default'), ['DATAICO', 'OSEI'])) {
            throw new \UnexpectedValueException('Los cargos y redondeos POS requieren un formato de envío implementado para el proveedor electrónico seleccionado.');
        }
        if ($pos->forma_pago === 'contado') {
            $lines = json_decode((string)$pos->lineas_registros_medios_recaudos, true);
            $paid = (new PaymentReconciliationService())->sumar_recaudos(is_array($lines) ? $lines : []);
            $payable = round((float)$invoice->valor_total + $bags + $tip + $fee + $adjustment, 2);
            if (round(abs($paid - $payable), 2) > 0.01) {
                throw new \UnexpectedValueException('Los medios de pago no coinciden con productos, propina, comisión y redondeo de la factura electrónica.');
            }
        }
        return $charges;
    }

    public function getOseiGlobalAllowanceCharge($invoice)
    {
        $charges = $this->getCharges($invoice);
        $net = 0;
        $reasons = [];
        foreach ($charges as $charge) {
            $signed = $charge['base_amount'] * ($charge['discount'] ? -1 : 1);
            $net += $signed;
            $reasons[] = $charge['reason'] . ': ' . number_format($signed, 2, '.', '');
        }
        $net = round($net, 2);
        if ($net == 0) { return null; }
        // OSEI admite un único objeto; los descuentos de línea ya están en items.
        return [
            'type' => $net < 0 ? 'discount' : 'charge',
            'reason' => implode('; ', $reasons),
            'amount' => abs($net),
            'base_amount' => round(abs((float)$invoice->valor_total), 2)
        ];
    }

    /**
     * Cargo global de la factura que debe reversar una nota crédito, o null.
     * Lo lleva completo la nota que termina de devolver la factura, igual que el
     * ajuste al peso y las bolsas; una devolución parcial no lo lleva.
     *
     * @param float|null $payable total con el que OSEI envió la factura a la DIAN
     */
    public function getOseiGlobalForCreditNote($note, $invoice, $payable)
    {
        $lines_total = (float)$invoice->valor_total;
        // Sin el total, OSEI aún no aplica el cargo. Si es igual al de las líneas, la factura salió sin él.
        if ($payable === null || abs((float)$payable - $lines_total) < 0.01) {
            return null;
        }
        if (!$this->completesInvoiceReturn($note, $invoice)) {
            return null;
        }

        $global = $this->getOseiGlobalAllowanceCharge($invoice);
        if ($global === null) {
            return null;
        }

        // OSEI redondea por línea: se compara por cercanía, no por igualdad.
        $signed = $global['amount'] * ($global['type'] === 'discount' ? -1 : 1);
        $sent_with_global = abs($payable - $lines_total - $signed) < abs($payable - $lines_total);

        return $sent_with_global ? $global : null;
    }

    private function completesInvoiceReturn($note, $invoice)
    {
        foreach (VtasDocRegistro::where('vtas_doc_encabezado_id', $invoice->id)->get() as $line) {
            if ((float)$line->cantidad_devuelta + 0.000001 < (float)$line->cantidad) {
                return false;
            }
        }

        // Al reenviar una nota parcial anterior, el cargo es de la última.
        return !VtasDocEncabezado::where('core_empresa_id', $invoice->core_empresa_id)
            ->where('ventas_doc_relacionado_id', $invoice->id)
            ->where('core_tipo_transaccion_id', 53)
            ->where('estado', '<>', 'Anulado')
            ->where('id', '>', $note->id)
            ->exists();
    }

    protected function findPosInvoice($invoice)
    {
        // Las conversiones antiguas pueden no tener el enlace explícito al POS.
        // La identidad completa evita confundir IDs de tablas distintas.
        $query = FacturaPos::where('core_empresa_id', $invoice->core_empresa_id)
            ->where('core_tipo_transaccion_id', $invoice->core_tipo_transaccion_id)
            ->where('core_tipo_doc_app_id', $invoice->core_tipo_doc_app_id)
            ->where('consecutivo', $invoice->consecutivo);

        if ((int)$invoice->ventas_doc_relacionado_id) {
            // Un enlace explícito incorrecto no se sustituye silenciosamente.
            return $query->where('id', (int)$invoice->ventas_doc_relacionado_id)->first();
        }

        $candidates = $query->take(2)->get();
        if ($candidates->count() > 1) {
            throw new \UnexpectedValueException('Existe más de una factura POS con la identidad de la factura electrónica. Revise la relación antes de enviar.');
        }

        return $candidates->first();
    }
}
