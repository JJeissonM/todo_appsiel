<?php

namespace App\Nomina\Services;

use Illuminate\Support\Facades\DB;

class ConciliacionLibroVacaciones
{
    public static function faltantes($contrato = null, $corte = null)
    {
        $query = DB::table('nom_doc_registros as registro')
            ->join('nom_doc_encabezados as documento', 'documento.id', '=', 'registro.nom_doc_encabezado_id')
            ->join('nom_contratos as contrato', 'contrato.id', '=', 'registro.nom_contrato_id')
            ->join('nom_parametros_liquidacion_prestaciones_sociales as parametro', function ($join) {
                $join->on('parametro.grupo_empleado_id', '=', 'contrato.grupo_empleado_id')
                    ->on('parametro.nom_concepto_id', '=', 'registro.nom_concepto_id');
            })
            ->where('parametro.concepto_prestacion', 'vacaciones')
            ->where('registro.valor_devengo', '>', 1)->where('documento.estado', '<>', 'Anulado')
            ->whereRaw('NOT EXISTS (SELECT 1 FROM nom_libro_vacaciones AS libro WHERE libro.nom_contrato_id = registro.nom_contrato_id AND libro.nom_doc_encabezado_id = documento.id)');
        if ($contrato !== null) { $query->where('registro.nom_contrato_id', $contrato); }
        if ($corte !== null) { $query->where('documento.fecha', '<=', $corte); }
        return $query;
    }

    public static function asegurarHistoria($contrato, $corte)
    {
        if (static::faltantes($contrato, $corte)->exists()) {
            throw new \RuntimeException('Contrato #'.$contrato.': hay pagos de vacaciones sin libro. Concilie los días y períodos soportados antes de compensar al terminar el contrato.');
        }
    }
}
