<?php
    $contratos_complemento = [];
    foreach (App\Nomina\NomContrato::join('core_terceros as tercero', 'tercero.id', '=', 'nom_contratos.core_tercero_id')
        ->where('tercero.core_empresa_id', Auth::user()->empresa_id)
        ->orderBy('tercero.descripcion')->orderBy('nom_contratos.id')
        ->get(['nom_contratos.id','nom_contratos.fecha_ingreso','tercero.descripcion','tercero.numero_identificacion']) as $contrato) {
        $contratos_complemento[$contrato->id] = $contrato->descripcion.' / '.$contrato->numero_identificacion.' — Contrato #'.$contrato->id.' ('.$contrato->fecha_ingreso.')';
    }
?>
<div class="form-group">
    <label for="complemento">Alcance del proceso:</label>
    {{ Form::select('complemento', [0=>'Proceso general del mes',1=>'Complemento por empleados (nómina pendiente o ajuste)'], 0, ['id'=>'complemento','class'=>'form-control']) }}
</div>
<div id="seleccion_complemento" style="display:none">
    <div class="form-group">
        <label for="nom_contrato_ids">*Empleados / contratos:</label>
        {{ Form::select('nom_contrato_ids[]', $contratos_complemento, null, ['multiple','id'=>'nom_contrato_ids','class'=>'form-control','size'=>8,'disabled']) }}
        <small class="help-block">Puede seleccionar varios contratos. Se incluyen contratos retirados.</small>
    </div>
    @if(!empty($pedir_motivo_complemento))
        <div class="form-group">
            <label for="motivo_complemento">*Motivo del complemento:</label>
            {{ Form::text('motivo_complemento', null, ['id'=>'motivo_complemento','class'=>'form-control','maxlength'=>500,'disabled']) }}
        </div>
        <p>Se recalculará el mes seleccionado y los meses posteriores existentes de estos contratos. Los nuevos saldos quedarán pendientes hasta contabilizar cada mes en orden.</p>
    @else
        <p>Genera un comprobante complementario por contrato con las diferencias preparadas. Los comprobantes existentes se conservan.</p>
    @endif
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var selector = document.getElementById('complemento');
    function actualizarComplemento() {
        var activo = selector.value === '1';
        document.getElementById('seleccion_complemento').style.display = activo ? '' : 'none';
        ['nom_contrato_ids','motivo_complemento'].forEach(function (id) {
            var campo = document.getElementById(id);
            if (campo) { campo.disabled = !activo; campo.required = activo; }
        });
        // Este botón retira el proceso general, no una selección de empleados.
        if (document.getElementById('formulario_inicial')) {
            document.getElementById('btn_retirar').disabled = activo;
        }
    }
    selector.addEventListener('change', actualizarComplemento);
    actualizarComplemento();
});
</script>
