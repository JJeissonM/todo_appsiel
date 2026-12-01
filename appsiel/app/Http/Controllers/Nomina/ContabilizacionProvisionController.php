<?php

namespace App\Http\Controllers\Nomina;

use Illuminate\Http\Request;
use App\Http\Controllers\Core\TransaccionController;


// Modelos
use App\Core\TipoDocApp;

use App\Nomina\Services\ContabilizacionProvisionNomina;
use Illuminate\Support\Facades\View;

class ContabilizacionProvisionController extends TransaccionController
{
    public function contabilizar(Request $request)
    {
        try {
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

    public function retirar( $fecha_final_promedios )
    {
        $servicio_contabilizacion = new ContabilizacionProvisionNomina( 0, 0 );

        try {
            $resultado_retiro = $servicio_contabilizacion->retirar_contabilizacion($fecha_final_promedios);
        } catch (\RuntimeException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        } catch (\InvalidArgumentException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        }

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

        return View::make( 'nomina.procesos.incluir.resultado_contabilizacion_provision_contabilizado', [ 'encabezado_doc' => $encabezado_doc, 'accion' => 'retirar', 'mensaje' => $mensaje, 'clase' => $clase ] )->render();   
    }    
}