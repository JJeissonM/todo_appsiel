<?php

namespace App\Nomina\Services;

use App\Core\TipoDocApp;
use App\Nomina\ContabilizacionProceso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ValidacionContabilizacionMensual
{
    public static function contabilizar(Request $request)
    {
        $validacion = Validator::make($request->all(), [
            'fecha_final_promedios' => 'required|date_format:Y-m-d',
            'core_tipo_doc_app_id' => 'required|integer|min:1',
            'almacenar_registros' => 'required|in:0,1'
        ]);
        if ($validacion->fails()) {
            throw new \InvalidArgumentException('Seleccione la fecha de cierre, el tipo de documento y la opción de contabilización.');
        }
        if ($request->has('contabilizacion_proceso_id')) {
            throw new \InvalidArgumentException('La selección para retirar no pertenece al formulario de contabilización.');
        }
        PeriodoPrestaciones::cierre($request->fecha_final_promedios);
        $tipo = TipoDocApp::find((int)$request->core_tipo_doc_app_id);
        if (!$tipo || $tipo->estado !== 'Activo' || !DB::table('core_transaccion_tiene_documento')
            ->where('core_tipo_transaccion_id', 9)->where('core_tipo_doc_id', $tipo->id)->exists()) {
            throw new \InvalidArgumentException('Seleccione un tipo de documento contable activo permitido para este proceso.');
        }
    }

    public static function retirar(Request $request, $proceso, $fechaRuta = null)
    {
        $validacion = Validator::make($request->all(), ['contabilizacion_proceso_id' => 'required|integer|min:1']);
        if ($validacion->fails()) {
            throw new \InvalidArgumentException('Seleccione el documento contabilizado que desea retirar.');
        }
        foreach (['fecha_final_promedios', 'core_tipo_doc_app_id', 'almacenar_registros'] as $campo) {
            if ($request->has($campo)) {
                throw new \InvalidArgumentException('El retiro debe enviarse desde su propio formulario.');
            }
        }
        $registro = ContabilizacionProceso::where('id', (int)$request->contabilizacion_proceso_id)
            ->where('core_empresa_id', PeriodoPrestaciones::empresa())
            ->whereIn('proceso_contabilizado', $proceso === 'provision_prestaciones_sociales'
                ? [$proceso, ContabilizacionComplementoProvision::PROCESO] : [$proceso])->where('estado', 'Activo')->first();
        if (!$registro) {
            throw new \InvalidArgumentException('El documento seleccionado no está contabilizado para este proceso y empresa. Actualice la página.');
        }
        if ($fechaRuta !== null && $fechaRuta !== $registro->fecha) {
            throw new \InvalidArgumentException('La fecha no corresponde al documento seleccionado para retirar.');
        }
        $header = DB::table('contab_doc_encabezados')->where([
            'core_empresa_id' => $registro->core_empresa_id,
            'core_tipo_transaccion_id' => $registro->core_tipo_transaccion_id,
            'core_tipo_doc_app_id' => $registro->core_tipo_doc_app_id,
            'consecutivo' => $registro->consecutivo, 'estado' => 'Activo'
        ])->first();
        if (!$header) {
            throw new \InvalidArgumentException('El documento seleccionado no tiene un comprobante contable activo. Requiere revisión.');
        }
        return $registro;
    }
}
