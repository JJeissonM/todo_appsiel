<?php

namespace App\Nomina\Services;

use App\Nomina\LibroVacacion;
use App\Nomina\ParametroLiquidacionPrestacionesSociales;
use App\Nomina\ModosLiquidacion\Estrategias\PrestacionSocial;

class SaldoVacaciones
{
    public static function pagos($contrato, $corte)
    {
        return LibroVacacion::join('nom_doc_encabezados as pago', 'pago.id', '=', 'nom_libro_vacaciones.nom_doc_encabezado_id')
            ->where('nom_libro_vacaciones.nom_contrato_id', $contrato)
            ->where('nom_libro_vacaciones.nom_doc_encabezado_id', '>', 0)
            ->where('nom_libro_vacaciones.periodo_pagado_hasta', '>', '0000-00-00')
            ->where('pago.fecha', '<=', $corte)->where('pago.estado', '<>', 'Anulado');
    }

    public static function diasPagados($contrato, $corte)
    {
        return (float)static::pagos($contrato, $corte)->sum('nom_libro_vacaciones.dias_pagados');
    }

    public static function causacion($empleado, $corte)
    {
        if ($corte < $empleado->fecha_ingreso) { return 0; }
        $dias = PrestacionSocial::get_dias_reales_laborados($empleado, $empleado->fecha_ingreso, $corte);
        if ((int)$empleado->tipo_cotizante === 22) {
            $dias += $empleado->dias_laborados_adicionales_docentes($empleado->fecha_ingreso, $corte, $dias);
        }
        return $dias;
    }

    public static function pendientes($empleado, $corte)
    {
        $parametro = ParametroLiquidacionPrestacionesSociales::where('grupo_empleado_id', $empleado->grupo_empleado_id)
            ->where('concepto_prestacion', 'vacaciones')->first();
        if (!$parametro) { throw new \RuntimeException('Falta parametrización de vacaciones del contrato #'.$empleado->id); }
        return static::causacion($empleado, $corte) * $parametro->dias_a_liquidar / 360
            - static::diasPagados($empleado->id, $corte);
    }
}
