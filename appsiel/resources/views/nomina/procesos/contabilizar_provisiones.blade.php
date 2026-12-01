@extends('core.procesos.layout')

@section('titulo', 'Contabilización de provisiones de prestaciones sociales')

@section('detalles')
    <p>Este proceso contabiliza las provisiones del mes con las cuentas configuradas para cada prestación y grupo de empleados.</p>
    <p class="text-info">El proceso genera un documento de contabilidad (nota contable).</p>
    <p>Use la columna izquierda para previsualizar o contabilizar y la derecha para retirar un documento ya contabilizado.</p>
@endsection

@section('formulario')
    @include('nomina.procesos.incluir.formulario_contabilizacion_mensual', [
        'url_contabilizar' => 'nom_contabilizar_provision_nomina',
        'url_retirar' => 'nom_retirar_contabilizacion_provision_nomina',
        'proceso' => 'provision_prestaciones_sociales'
    ])

    {{ Form::bsBtnExcel('contabilizacion_documento_nomina') }}
    {{ Form::bsBtnPdf('contabilizacion_documento_nomina') }}
@endsection

@section('javascripts')
    @include('nomina.procesos.incluir.scripts_contabilizacion_mensual')
@endsection
