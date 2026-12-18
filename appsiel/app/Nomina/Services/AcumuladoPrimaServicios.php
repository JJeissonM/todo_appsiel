<?php

namespace App\Nomina\Services;

use App\Nomina\LibroVacacion;
use App\Nomina\NomDocRegistro;
use App\Nomina\ParametroLiquidacionPrestacionesSociales;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/** Imputa la remuneración del descanso a su disfrute, sin modificar pagos ni libros. */
class AcumuladoPrimaServicios
{
    public static function habilitado()
    {
        return (string)config('nomina.prima_vacaciones_por_disfrute', '1') !== '0';
    }

    public function calcular($empleado, array $conceptos, $desde, $hasta)
    {
        if ($desde > $hasta) {
            throw new \InvalidArgumentException('El intervalo de acumulación de prima está invertido.');
        }

        $parametro = ParametroLiquidacionPrestacionesSociales::where('concepto_prestacion', 'vacaciones')
            ->where('grupo_empleado_id', $empleado->grupo_empleado_id)->first();
        $principal = $parametro ? (int)$parametro->nom_concepto_id : 0;
        $noHabiles = (int)config('nomina.concepto_vacaciones_dias_no_habiles');
        $conceptosVacaciones = array_values(array_intersect($conceptos, array_filter([$principal, $noHabiles])));
        $registros = NomDocRegistro::with('encabezado_documento')
            ->where('nom_contrato_id', $empleado->id)->whereIn('nom_concepto_id', $conceptos)
            ->whereBetween('fecha', [$desde, $hasta])->get();

        // Incluye anticipos pagados antes del semestre y excluye referencias todavía no pagadas.
        $libros = collect();
        $tieneLibro = $conceptosVacaciones && Schema::hasTable('nom_libro_vacaciones');
        if ($tieneLibro) {
            $libros = LibroVacacion::where('nom_contrato_id', $empleado->id)
                ->where('nom_doc_encabezado_id', '>', 0)
                ->where('periodo_disfrute_vacacion_desde', '<=', $hasta)
                ->where('periodo_disfrute_vacacion_hasta', '>=', $desde)->get();
        }
        $pagos = collect();
        if (!$libros->isEmpty()) {
            $pagos = NomDocRegistro::with('encabezado_documento')
                ->where('nom_contrato_id', $empleado->id)->whereIn('nom_concepto_id', $conceptosVacaciones)
                ->whereIn('nom_doc_encabezado_id', $libros->pluck('nom_doc_encabezado_id')->toArray())
                ->where('fecha', '<=', $hasta)->get();
        }
        $total = 0;
        foreach ($registros as $registro) {
            if (!$this->vigente($registro)) { continue; }
            if (in_array((int)$registro->nom_concepto_id, $conceptosVacaciones)) {
                if ($this->esCompensacionFinal($registro) || abs($this->neto($registro)) < 0.01) { continue; }
                // Un pago fuera del disfrute también debe poder identificarse, aunque aporte cero.
                $libro = $this->libroDelPago($registro, $libros);
                if (!$libro && $tieneLibro) {
                    $libro = LibroVacacion::where('nom_contrato_id', $empleado->id)
                        ->where('nom_doc_encabezado_id', $registro->nom_doc_encabezado_id)
                        ->where('novedad_tnl_id', $registro->novedad_tnl_id)->first();
                }
                $this->validarLibro($libro, $registro);
                continue;
            }
            $total += $this->neto($registro);
        }

        $calendario = new CalendarioLaboralColombia();
        $pagosPorDocumento = $pagos->groupBy('nom_doc_encabezado_id');
        foreach ($libros as $libro) {
            if (!isset($pagosPorDocumento[$libro->nom_doc_encabezado_id])) { continue; }
            $dias = null;
            foreach ($pagosPorDocumento[$libro->nom_doc_encabezado_id] as $pago) {
                if (!$this->corresponde($pago, $libro) || !$this->vigente($pago)
                    || $this->esCompensacionFinal($pago) || abs($this->neto($pago)) < 0.01) { continue; }
                $this->validarLibro($libro, $pago);
                if ($dias === null) {
                    $dias = $this->diasPorClase($libro, $desde, $hasta,
                        $parametro && (int)$parametro->sabado_es_dia_habil === 1, $calendario);
                }
                if ((int)$pago->nom_concepto_id === $principal) {
                    $valor = $this->neto($pago);
                    // En pagos mixtos la compensación no remunera días de descanso del semestre.
                    if ((float)$libro->dias_compensados > 0) {
                        $compensacion = round($empleado->salario_para_fecha($pago->fecha) / 30
                            * (float)$libro->dias_compensados, 0);
                        $valor -= ($valor < 0 ? -1 : 1) * $compensacion;
                    }
                    $unidades = $this->diasDisfrutados($libro);
                    $total += $unidades > 0 ? $valor / $unidades * $dias['habiles'] : 0;
                } else {
                    $unidades = (float)$libro->dias_no_habiles;
                    $total += $unidades > 0 ? $this->neto($pago) / $unidades * $dias['no_habiles'] : 0;
                }
            }
        }
        return $total;
    }

    private function diasPorClase($libro, $desde, $hasta, $sabadoHabil, $calendario)
    {
        $dias = ['habiles' => 0, 'no_habiles' => 0];
        $inicio = $libro->periodo_disfrute_vacacion_desde;
        $fin = $libro->periodo_disfrute_vacacion_hasta;
        $calendarioGuardado = ['habiles' => 0, 'no_habiles' => 0];
        for ($fecha = Carbon::parse($inicio)->startOfDay(); $fecha->format('Y-m-d') <= $fin; $fecha->addDay()) {
            $noHabil = $fecha->isSunday() || (!$sabadoHabil && $fecha->isSaturday())
                || $calendario->esFestivo($fecha->format('Y-m-d'));
            $clase = $noHabil ? 'no_habiles' : 'habiles';
            $calendarioGuardado[$clase]++;
            // La base de prestaciones usa meses de 30 días, sin cambiar el descanso real.
            $dia = $fecha->format('Y-m-d');
            if ($dia < $desde || $dia > $hasta || $fecha->day === 31) { continue; }
            $peso = $fecha->month === 2 && $fecha->isLastOfMonth() ? 31 - $fecha->day : 1;
            $dias[$clase] += $peso;
        }
        if ($calendarioGuardado['habiles'] != $this->diasDisfrutados($libro)
            || $calendarioGuardado['no_habiles'] != (float)$libro->dias_no_habiles) {
            throw new \RuntimeException('Contrato #'.$libro->nom_contrato_id.': los días del libro de vacaciones #'
                .$libro->id.' no coinciden con su calendario. Concilie el soporte antes de calcular la prima.');
        }
        return $dias;
    }

    private function diasDisfrutados($libro)
    {
        if ((float)$libro->dias_disfrutados + (float)$libro->dias_compensados <= 0) {
            return (float)$libro->dias_pagados;
        }
        return (float)$libro->dias_disfrutados;
    }

    private function corresponde($pago, $libro)
    {
        return (int)$pago->nom_doc_encabezado_id === (int)$libro->nom_doc_encabezado_id
            && (int)$pago->novedad_tnl_id === (int)$libro->novedad_tnl_id;
    }

    private function libroDelPago($pago, $libros)
    {
        foreach ($libros as $libro) { if ($this->corresponde($pago, $libro)) { return $libro; } }
        return null;
    }

    private function validarLibro($libro, $pago)
    {
        if ($libro && (float)$libro->dias_disfrutados === 0.0 && (float)$libro->dias_compensados > 0
            && (float)$libro->dias_no_habiles === 0.0) { return; }
        if (!$libro || (int)$libro->novedad_tnl_id <= 0
            || $libro->periodo_disfrute_vacacion_desde < '1900-01-01'
            || $libro->periodo_disfrute_vacacion_hasta < $libro->periodo_disfrute_vacacion_desde) {
            throw new \RuntimeException('Contrato #'.$pago->nom_contrato_id.', documento #'
                .$pago->nom_doc_encabezado_id.': complete el libro y las fechas de disfrute de vacaciones antes de calcular la prima.');
        }
    }

    private function vigente($registro)
    {
        return $registro->encabezado_documento
            && $registro->encabezado_documento->estado !== 'Anulado' && $registro->estado !== 'Anulado';
    }

    private function esCompensacionFinal($registro)
    {
        return $registro->encabezado_documento->tipo_liquidacion === 'terminacion_contrato';
    }

    private function neto($registro)
    {
        return (float)$registro->valor_devengo - (float)$registro->valor_deduccion;
    }
}
