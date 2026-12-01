<?php
    $resumen_conceptos = [];
    $resumen_debito = 0;
    $resumen_credito = 0;
    $resumen_errores = 0;
    foreach ($lineas_tabla as $linea_resumen) {
        $concepto_resumen = (string)$linea_resumen->concepto;
        if (!isset($resumen_conceptos[$concepto_resumen])) {
            $resumen_conceptos[$concepto_resumen] = ['debito' => 0, 'credito' => 0, 'errores' => 0];
        }
        $resumen_conceptos[$concepto_resumen]['debito'] += $linea_resumen->valor_debito;
        $resumen_conceptos[$concepto_resumen]['credito'] += $linea_resumen->valor_credito;
        $resumen_conceptos[$concepto_resumen]['errores'] += $linea_resumen->error ? 1 : 0;
        $resumen_debito += $linea_resumen->valor_debito;
        $resumen_credito += $linea_resumen->valor_credito;
        $resumen_errores += $linea_resumen->error ? 1 : 0;
    }
?>
<h4><strong>{{ $titulo_resumen }}</strong></h4>
<div class="table-responsive">
    <table class="table table-striped table-bordered resumen-contabilizacion-mensual">
        <thead>
            <tr>
                <th scope="col">{{ $etiqueta_concepto_resumen }}</th>
                <th scope="col" class="text-right">Débito</th>
                <th scope="col" class="text-right">Crédito</th>
                @if($resumen_errores)
                    <th scope="col" class="text-right">Líneas con error</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($resumen_conceptos as $concepto_resumen => $totales_resumen)
                <tr class="{{ $totales_resumen['errores'] ? 'danger' : '' }}">
                    <td>{{ $concepto_resumen }}</td>
                    <td class="text-right">${{ number_format($totales_resumen['debito'], 0, ',', '.') }}</td>
                    <td class="text-right">${{ number_format($totales_resumen['credito'], 0, ',', '.') }}</td>
                    @if($resumen_errores)
                        <td class="text-right">{{ $totales_resumen['errores'] }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="3">No hay registros para resumir.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th scope="row">Total</th>
                <th class="text-right">${{ number_format($resumen_debito, 0, ',', '.') }}</th>
                <th class="text-right">${{ number_format($resumen_credito, 0, ',', '.') }}</th>
                @if($resumen_errores)
                    <th class="text-right">{{ $resumen_errores }}</th>
                @endif
            </tr>
        </tfoot>
    </table>
</div>
@if($resumen_errores)
    <p class="text-danger">El resumen incluye las líneas con error de la previsualización. Corríjalas antes de contabilizar.</p>
@endif
<h4><strong>Detalle de registros</strong></h4>
