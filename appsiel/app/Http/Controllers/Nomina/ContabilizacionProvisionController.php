<?php

namespace App\Http\Controllers\Nomina;

use Illuminate\Http\Request;
use App\Http\Controllers\Core\TransaccionController;


// Modelos
use App\Core\TipoDocApp;

use App\Nomina\Services\ContabilizacionProvisionNomina;
use Illuminate\Support\Facades\View;
use App\Nomina\Services\ValidacionContabilizacionMensual;
use App\Nomina\Services\PeriodoPrestaciones;

class ContabilizacionProvisionController extends TransaccionController
{
    public function contabilizar(Request $request)
    {
        try {
            ValidacionContabilizacionMensual::contabilizar($request);
            if ((string)$request->complemento === '1') { return $this->contabilizar_complementos($request); }
            if ($request->nom_contrato_ids) { throw new \InvalidArgumentException('Active el modo complemento para procesar contratos específicos.'); }
            $servicio = new ContabilizacionProvisionNomina($request->fecha_final_promedios, $request->core_tipo_doc_app_id);
            $proceso = $servicio->get_estado($request->fecha_final_promedios);
            if ($request->almacenar_registros) {
                $encabezado = $servicio->contabilizar();
                return View::make('nomina.procesos.incluir.resultado_contabilizacion_provision_contabilizado',
                    ['encabezado_doc' => $encabezado, 'accion' => 'validar'])->render();
            }
            if ($proceso) {
                $encabezado = $servicio->get_document_header($proceso->core_tipo_transaccion_id,
                    $proceso->core_tipo_doc_app_id, $proceso->consecutivo);
                if (!$encabezado) { throw new \RuntimeException('El período tiene proceso sin encabezado. Requiere revisión.'); }
                $servicio->validar_documento_existente($encabezado);
                return View::make('nomina.procesos.incluir.resultado_contabilizacion_provision_contabilizado',
                    ['encabezado_doc' => $encabezado, 'accion' => 'validar'])->render();
            }
            $tipo = TipoDocApp::find((int)$request->core_tipo_doc_app_id);
            if (!$tipo) { throw new \RuntimeException('Tipo de documento inexistente.'); }
            $lineas = $servicio->get_lineas_html_movimiento_contable();
            return View::make('nomina.procesos.incluir.resultado_contabilizacion_provision', [
                'encabezado_doc' => (object)['fecha' => $servicio->fecha_final_promedios,
                    'tipo_documento_app' => (object)['prefijo' => $tipo->prefijo], 'consecutivo' => 0, 'descripcion' => ''],
                'lineas_tabla' => $lineas, 'valor_debito_total' => $servicio->valor_debito_total,
                'valor_credito_total' => $servicio->valor_credito_total, 'contabilizado' => false
            ])->render();
        } catch (\RuntimeException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        } catch (\InvalidArgumentException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        }
    }

    protected function contabilizar_complementos(Request $request)
    {
        $ids = \App\Nomina\Services\ComplementosProvision::contratos($request->nom_contrato_ids);
        return PeriodoPrestaciones::ejecutar(function () use ($request, $ids) {
            $vista = '';
            foreach ($ids as $id) {
                $servicio = new \App\Nomina\Services\ContabilizacionComplementoProvision(
                    $request->fecha_final_promedios, $request->core_tipo_doc_app_id, $id);
                $encabezado = $request->almacenar_registros ? $servicio->contabilizar() : $servicio->documento_contabilizado();
                if ($encabezado) {
                    $vista .= View::make('nomina.procesos.incluir.resultado_contabilizacion_provision_contabilizado',
                        ['encabezado_doc'=>$encabezado,'accion'=>'validar'])->render();
                } else {
                    $lineas = $servicio->get_lineas_html_movimiento_contable();
                    $tipo = TipoDocApp::findOrFail($request->core_tipo_doc_app_id);
                    $vista .= View::make('nomina.procesos.incluir.resultado_contabilizacion_provision', [
                        'encabezado_doc'=>(object)['fecha'=>$servicio->fecha_final_promedios,
                            'tipo_documento_app'=>(object)['prefijo'=>$tipo->prefijo],'consecutivo'=>0,
                            'descripcion'=>'Complemento del contrato #'.$id.': únicamente diferencias'],
                        'lineas_tabla'=>$lineas,'valor_debito_total'=>$servicio->valor_debito_total,
                        'valor_credito_total'=>$servicio->valor_credito_total,'contabilizado'=>false])->render();
                }
            }
            return $vista;
        });
    }

    public function retirar(Request $request, $fecha_final_promedios = null)
    {
        $fechaSeleccionada = null;
        try {
            $resultado_retiro = PeriodoPrestaciones::ejecutar(function () use ($request, $fecha_final_promedios, &$fechaSeleccionada) {
                $proceso = ValidacionContabilizacionMensual::retirar($request, 'provision_prestaciones_sociales', $fecha_final_promedios);
                $fechaSeleccionada = $proceso->fecha;
                if ($proceso->proceso_contabilizado === \App\Nomina\Services\ContabilizacionComplementoProvision::PROCESO) {
                    return \App\Nomina\Services\ContabilizacionComplementoProvision::retirar_complemento($proceso);
                }
                $servicio = new ContabilizacionProvisionNomina(0, 0);
                return $servicio->retirar_contabilizacion($proceso->fecha, $proceso->id);
            });
        } catch (\RuntimeException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        } catch (\InvalidArgumentException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        }
        $fecha_final_promedios = $fechaSeleccionada;

        $mensaje = 'El documento contable fue retirado exitosamente.';
        $clase = 'success';

        if( $resultado_retiro <> 'ok' )
        {
            $mensaje = $resultado_retiro;
            $clase = 'warning';
        }

        $encabezado_doc = (object)[ 
                                    'fecha' => $fecha_final_promedios,
                                    'tipo_documento_app' => (object)[ 'prefijo' => ''],
                                    'consecutivo' => 0,
                                    'descripcion' => ''
                                ];

        return ($resultado_retiro === 'ok' ? '<span data-proceso-retirado="true" hidden></span>' : '') . View::make( 'nomina.procesos.incluir.resultado_contabilizacion_provision_contabilizado', [ 'encabezado_doc' => $encabezado_doc, 'accion' => 'retirar', 'mensaje' => $mensaje, 'clase' => $clase ] )->render();
    }    
}
