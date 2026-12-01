<?php
    $proceso_contabilizado = App\Nomina\ContabilizacionProceso::where([
        'core_empresa_id' => Illuminate\Support\Facades\Auth::user()->empresa_id,
        'core_tipo_transaccion_id' => $encabezado_doc->core_tipo_transaccion_id,
        'core_tipo_doc_app_id' => $encabezado_doc->core_tipo_doc_app_id,
        'consecutivo' => $encabezado_doc->consecutivo, 'estado' => 'Activo'
    ])->first();
?>
@if($proceso_contabilizado)
    <span hidden data-proceso-contabilizado="{{ $proceso_contabilizado->id }}"
          data-etiqueta="{{ $encabezado_doc->tipo_documento_app->prefijo }} {{ $encabezado_doc->consecutivo }} — {{ $proceso_contabilizado->fecha }}"></span>
@endif
