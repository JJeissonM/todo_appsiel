<?php

namespace App\Nomina\Services;

use App\Nomina\NomContrato;
use App\Nomina\NomDocEncabezado;
use Illuminate\Support\Facades\DB;

/** Un único orden de bloqueos: contratos por ID, luego documento/novedades. */
class OperacionVacaciones
{
    public static function contrato($id, \Closure $operacion)
    {
        return \App\Core\Services\DocumentSequenceTransaction::run(function () use ($id, $operacion) {
            $contrato = NomContrato::where('id', $id)->lockForUpdate()->firstOrFail();
            if (\Illuminate\Support\Facades\Auth::user()
                && (!$contrato->tercero || (int)$contrato->tercero->core_empresa_id !== (int)\Illuminate\Support\Facades\Auth::user()->empresa_id)) {
                throw new \RuntimeException('El contrato no pertenece a la empresa activa.');
            }
            return $operacion();
        });
    }

    public static function documento($id, \Closure $operacion)
    {
        return \App\Core\Services\DocumentSequenceTransaction::run(function () use ($id, $operacion) {
            $documento = NomDocEncabezado::findOrFail($id);
            if (\Illuminate\Support\Facades\Auth::user() && (int)$documento->core_empresa_id !== (int)\Illuminate\Support\Facades\Auth::user()->empresa_id) {
                throw new \RuntimeException('El documento no pertenece a la empresa activa.');
            }
            $ids = [];
            foreach ($documento->empleados as $empleado) { $ids[] = $empleado->id; }
            foreach ($documento->registros_liquidacion as $registro) { $ids[] = $registro->nom_contrato_id; }
            sort($ids, SORT_NUMERIC);
            foreach (array_unique($ids) as $contrato) {
                NomContrato::where('id', $contrato)->lockForUpdate()->firstOrFail();
            }
            NomDocEncabezado::where('id', $id)->lockForUpdate()->firstOrFail();
            return $operacion();
        });
    }

    public static function formulario($namespace, $request, $id, \Closure $operacion)
    {
        $modelo = app($namespace);
        if (!($modelo instanceof \App\Nomina\ProgramacionVacacion) && !($modelo instanceof \App\Nomina\LibroVacacion)) {
            return $operacion();
        }
        $contrato = $id ? $modelo->findOrFail($id)->nom_contrato_id : $request->nom_contrato_id;
        return static::contrato($contrato, function () use ($contrato, $request, $operacion) {
            if ($request->nom_contrato_id && (int)$request->nom_contrato_id !== (int)$contrato) {
                throw new \RuntimeException('No se permite cambiar el contrato de un registro del libro o programación.');
            }
            return $operacion();
        });
    }
}
