<?php

namespace App\Http\Controllers\Nomina;

use Illuminate\Http\Request;

use App\Http\Controllers\Core\TransaccionController;

// Modelos
use App\Core\TipoDocApp;

use App\Nomina\Services\ContabilizacionPilaNomina;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use App\Nomina\Services\ValidacionContabilizacionMensual;
use App\Nomina\Services\PeriodoPrestaciones;

class ContabilizacionPilaController extends TransaccionController
{
    public function contabilizar(Request $request)
    {
        try {
            ValidacionContabilizacionMensual::contabilizar($request);
            $operation = function () use ($request) { return $this->procesar_contabilizacion($request); };
            return (int)$request->almacenar_registros === 1 ? PeriodoPrestaciones::ejecutar($operation) : $operation();
        } catch (\RuntimeException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        } catch (\InvalidArgumentException $error) {
            return '<div class="alert alert-danger">' . e($error->getMessage()) . '</div>';
        }
    }

    protected function procesar_contabilizacion(Request $request)
    {
        $servicio_contabilizacion = new ContabilizacionPilaNomina( $request->fecha_final_promedios, $request->core_tipo_doc_app_id );

        $contab_proceso = $servicio_contabilizacion->get_estado( $request->fecha_final_promedios );

        if (  $contab_proceso != null )
        {

            $encabezado_doc = $servicio_contabilizacion->get_document_header( $contab_proceso->core_tipo_transaccion_id, $contab_proceso->core_tipo_doc_app_id, $contab_proceso->consecutivo );
            if (!$encabezado_doc || $encabezado_doc->estado !== 'Activo') {
                throw new \RuntimeException('El período tiene una contabilización inconsistente. Requiere revisión.');
            }

            return View::make( 'nomina.procesos.incluir.resultado_contabilizacion_pila_contabilizado', [ 'encabezado_doc' => $encabezado_doc, 'accion' => 'validar' ] )->render();
        }

        $consecutivo = 0;
        $tipo_documento_app = TipoDocApp::find( (int)$request->core_tipo_doc_app_id );
        $encabezado_doc = (object)[ 
                                    'fecha' => $request->fecha_final_promedios,
                                    'tipo_documento_app' => (object)[ 'prefijo' => $tipo_documento_app->prefijo],
                                    'consecutivo' => $consecutivo,
                                    'descripcion' => ''
                                ];

        $lineas_html_movimiento_contable = $servicio_contabilizacion->get_lineas_html_movimiento_contable();

        if ($request->almacenar_registros && !$servicio_contabilizacion->movimiento_contabilizar->count()) {
            throw new \RuntimeException('No hay aportes pendientes de PILA para contabilizar en el mes seleccionado.');
        }

        if ( $request->almacenar_registros && !empty( $servicio_contabilizacion->movimiento_contabilizar->first() ) )
        {
            foreach ($servicio_contabilizacion->movimiento_contabilizar as $linea) {
                if ($linea->error) { throw new \RuntimeException('Corrija los errores de la previsualización antes de contabilizar la PILA.'); }
            }
            if (abs($servicio_contabilizacion->valor_debito_total - $servicio_contabilizacion->valor_credito_total) > 0.001) {
                throw new \RuntimeException('El comprobante de PILA no está balanceado.');
            }
            $consecutivo = TipoDocApp::reservar_consecutivo( Auth::user()->empresa_id, (int)$request->core_tipo_doc_app_id);

            // Contabilizar
            $encabezado_doc = $servicio_contabilizacion->crear_encabezado_documento_contable( $consecutivo );
            //dd($encabezado_doc);
            $servicio_contabilizacion->almacenar_movimiento_contable( $consecutivo );
        }

        $vista = View::make( 'nomina.procesos.incluir.resultado_contabilizacion_pila', [ 'encabezado_doc' => $encabezado_doc, 'lineas_tabla' => $lineas_html_movimiento_contable, 'valor_debito_total' => $servicio_contabilizacion->valor_debito_total, 'valor_credito_total' => $servicio_contabilizacion->valor_credito_total, 'contabilizado' => $request->almacenar_registros ] )->render();
        
        return $vista;
    }

    public function retirar(Request $request, $fecha_final_promedios = null)
    {
        $fechaSeleccionada = null;
        try {
            $resultado_retiro = PeriodoPrestaciones::ejecutar(function () use ($request, $fecha_final_promedios, &$fechaSeleccionada) {
                $proceso = ValidacionContabilizacionMensual::retirar($request, 'planilla_integrada', $fecha_final_promedios);
                $fechaSeleccionada = $proceso->fecha;
                $servicio = new ContabilizacionPilaNomina(0, 0);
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

        return ($resultado_retiro === 'ok' ? '<span data-proceso-retirado="true" hidden></span>' : '') . View::make( 'nomina.procesos.incluir.resultado_contabilizacion_pila_contabilizado', [ 'encabezado_doc' => $encabezado_doc, 'accion' => 'retirar', 'mensaje' => $mensaje, 'clase' => $clase ] )->render();
    }    
}
