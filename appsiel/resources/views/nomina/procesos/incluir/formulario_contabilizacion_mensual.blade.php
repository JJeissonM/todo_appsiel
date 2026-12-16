<?php
    $opciones = ['' => 'Seleccione el tipo de documento'];
    $transaccion = App\Sistema\TipoTransaccion::find(9);
    if ($transaccion) {
        foreach ($transaccion->tipos_documentos as $tipo) {
            if ($tipo->estado === 'Activo') {
                $opciones[$tipo->id] = $tipo->prefijo . ' - ' . $tipo->descripcion;
            }
        }
    }
    $contabilizados = App\Nomina\ContabilizacionProceso::opciones_contabilizados($proceso);
    $fecha_cierre = App\Nomina\Services\PeriodoPrestaciones::cierre(date('Y-m-t'));
?>
<style>
    .contabilizacion-mensual-columna { padding: 5px 20px; }
    .contabilizacion-mensual-campo { margin-bottom: 20px; }
    .contabilizacion-mensual-acciones { text-align: center; margin: 25px 0 10px; }
    @media (min-width: 768px) {
        .contabilizacion-mensual-retiro { border-left: 1px solid #ccc; min-height: 350px; }
    }
    @media (max-width: 767px) {
        .contabilizacion-mensual-retiro { border-top: 1px solid #ccc; margin-top: 20px; padding-top: 20px; }
    }
</style>
<div class="row" id="div_formulario">
    <div class="col-sm-6 contabilizacion-mensual-columna">
        <h4>Contabilizar</h4>
        {{ Form::open(['url' => $url_contabilizar, 'id' => 'formulario_contabilizar']) }}
            @if($proceso === 'provision_prestaciones_sociales')
                @include('nomina.procesos.incluir.seleccion_complemento_provisiones')
            @endif
            <div class="contabilizacion-mensual-campo">
                <label for="fecha_final_promedios">*Fecha de cierre del mes:</label>
                {{ Form::date('fecha_final_promedios', $fecha_cierre, ['class' => 'form-control', 'id' => 'fecha_final_promedios', 'required']) }}
                <small class="help-block">Seleccione el día 30 o el último día calendario del mes.</small>
            </div>
            <div class="contabilizacion-mensual-campo">
                <label for="core_tipo_doc_app_id">*Tipo de documento:</label>
                {{ Form::select('core_tipo_doc_app_id', $opciones, null, ['class' => 'form-control', 'id' => 'core_tipo_doc_app_id', 'required']) }}
            </div>
            <div class="contabilizacion-mensual-campo">
                <label for="almacenar_registros">*Opciones de contabilización:</label>
                {{ Form::select('almacenar_registros', [0 => 'Previsualizar', 1 => 'Almacenar registros'], 0, ['class' => 'form-control', 'id' => 'almacenar_registros', 'required']) }}
            </div>
            <div class="contabilizacion-mensual-acciones">
                <button type="submit" class="btn btn-success" id="btn_cargar"><i class="fa fa-calculator"></i> Procesar contabilización</button>
            </div>
        {{ Form::close() }}
    </div>
    <div class="col-sm-6 contabilizacion-mensual-columna contabilizacion-mensual-retiro">
        <h4>Retirar contabilización</h4>
        {{ Form::open(['url' => $url_retirar, 'id' => 'formulario_retirar']) }}
            <div class="contabilizacion-mensual-campo">
                <label for="contabilizacion_proceso_id">*Documento contabilizado a retirar:</label>
                {{ Form::select('contabilizacion_proceso_id', $contabilizados, null, ['class' => 'form-control', 'id' => 'contabilizacion_proceso_id', 'required', 'disabled' => count($contabilizados) <= 1]) }}
                <small class="help-block">El retiro corresponde únicamente al documento seleccionado aquí.</small>
            </div>
            @if(count($contabilizados) <= 1)
                <div class="alert alert-info" id="sin_documentos_retirar">No hay documentos contabilizados de este proceso para retirar.</div>
            @endif
            <div class="contabilizacion-mensual-acciones">
                <button type="submit" class="btn btn-danger" id="btn_retirar" {{ count($contabilizados) <= 1 ? 'disabled' : '' }}><i class="fa fa-trash"></i> Retirar</button>
            </div>
        {{ Form::close() }}
    </div>
</div>
