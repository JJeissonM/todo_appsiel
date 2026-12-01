@extends('core.procesos.layout')

@section('titulo', 'Contabilización de planilla integrada')

@section('detalles')
    <p>Este proceso contabiliza los aportes de la PILA con las cuentas configuradas para la empresa.</p>
    <p class="text-info">El proceso genera un documento de contabilidad (nota contable).</p>
    <p>Use la columna izquierda para previsualizar o contabilizar y la derecha para retirar un documento ya contabilizado.</p>
@endsection

@section('formulario')
    @include('nomina.procesos.incluir.formulario_contabilizacion_mensual', [
        'url_contabilizar' => 'nom_contabilizar_pila',
        'url_retirar' => 'nom_retirar_contabilizacion_pila',
        'proceso' => 'planilla_integrada'
    ])
@endsection

@section('javascripts')
    @include('nomina.procesos.incluir.scripts_contabilizacion_mensual')
@endsection
