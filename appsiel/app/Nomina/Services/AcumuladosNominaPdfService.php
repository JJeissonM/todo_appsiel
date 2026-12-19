<?php

namespace App\Nomina\Services;

use Illuminate\Support\Facades\Auth;

class AcumuladosNominaPdfService
{
    public static function cacheKey($reporteId)
    {
        return 'pdf_acumulados_nomina_'.Auth::user()->empresa_id.'_'.Auth::id().'_'.$reporteId;
    }

    public function preparar(array $datos)
    {
        $conceptos = [];
        $ceros = ['devengo'=>0.0, 'deduccion'=>0.0, 'horas'=>0.0];
        $totales = [];
        foreach ($datos['conceptos'] as $concepto) {
            $id = 'concepto_'.$concepto->id;
            $conceptos[] = ['id'=>$id,'codigo'=>$concepto->abreviatura,'nombre'=>$concepto->descripcion];
            $totales[$id] = $ceros;
        }
        $indice = $datos['movimientos']->keyBy(function ($movimiento) {
            return $movimiento->core_tercero_id.'-concepto_'.$movimiento->nom_concepto_id;
        });
        $filas = [];
        foreach ($datos['empleados'] as $empleado) {
            $fila = [
                'identificacion'=>$empleado->tercero ? $empleado->tercero->numero_identificacion : '',
                'empleado'=>$empleado->tercero ? $empleado->tercero->descripcion : 'Sin tercero',
                'grupo'=>$empleado->grupo_empleado ? $empleado->grupo_empleado->descripcion : '',
                'cargo'=>$empleado->cargo ? $empleado->cargo->descripcion : '',
                'celdas'=>[],
            ];
            $suma = $ceros;
            foreach ($conceptos as $concepto) {
                $movimiento = $indice->get($empleado->core_tercero_id.'-'.$concepto['id']);
                $celda = $movimiento ? ['devengo'=>(float)$movimiento->valor_devengo,
                    'deduccion'=>(float)$movimiento->valor_deduccion,'horas'=>(float)$movimiento->cantidad_horas] : $ceros;
                $fila['celdas'][$concepto['id']] = $celda;
                foreach ($ceros as $campo=>$cero) {
                    $totales[$concepto['id']][$campo] += $celda[$campo];
                    $suma[$campo] += $celda[$campo];
                }
            }
            $fila['celdas'] += $this->resumen($suma);
            $filas[] = $fila;
        }
        $suma = $ceros;
        foreach ($totales as $celda) {
            foreach ($ceros as $campo=>$cero) { $suma[$campo] += $celda[$campo]; }
        }
        return [
            'empresa'=>isset($datos['empresa']) ? $datos['empresa'] : '',
            'grupo'=>$datos['grupo_empleado'] ? $datos['grupo_empleado']->descripcion : '',
            'agrupacion'=>$datos['agrupacion'] ? $datos['agrupacion']->descripcion : '',
            'periodo'=>$datos['documento_nomina']
                ? $datos['documento_nomina']->descripcion.' · '.$datos['documento_nomina']->fecha
                : 'Desde: '.$datos['fecha_desde'].' · Hasta: '.$datos['fecha_hasta'],
            'detalla'=>(bool)$datos['detalla_empleados'],
            'modo'=>$datos['valores_a_mostrar'],
            'conceptos'=>$conceptos,'filas'=>$filas,'totales'=>$totales + $this->resumen($suma),
        ];
    }

    private function resumen($suma)
    {
        return [
            'devengos'=>['devengo'=>$suma['devengo'],'deduccion'=>0,'horas'=>$suma['horas']],
            'deducciones'=>['devengo'=>0,'deduccion'=>$suma['deduccion'],'horas'=>$suma['horas']],
            'neto'=>$suma,
        ];
    }

    public function distribuir(array $datos, $papel, $orientacion)
    {
        $anchos = ['letter'=>612, 'a4'=>595.28, 'folio'=>612, 'legal'=>612];
        $altos = ['letter'=>792, 'a4'=>841.89, 'folio'=>936, 'legal'=>1008];
        $papel = strtolower($papel);
        if (!isset($anchos[$papel])) { $papel = 'letter'; }
        $horizontal = strtolower($orientacion) === 'landscape';
        $ancho = ($horizontal ? $altos[$papel] : $anchos[$papel]) - 56;
        // No se repite una columna de grupo si todos pertenecen al filtro indicado arriba.
        $identidad = $datos['grupo'] !== '' ? [140, 95] : [130, 80, 85];
        $anchoNumero = 74;
        foreach (array_merge(array_column($datos['filas'], 'celdas'), [$datos['totales']]) as $celdas) {
            foreach ($celdas as $celda) {
                $valores = $datos['modo'] === 'solo_cantidades' ? [$celda['horas']]
                    : [$celda['devengo'], $celda['deduccion'], $celda['devengo']-$celda['deduccion']];
                if ($datos['modo'] === 'valores_y_cantidades') { $valores[] = $celda['horas']; }
                foreach ($valores as $valor) {
                    $texto = number_format($valor, 2, ',', '.');
                    $anchoNumero = max($anchoNumero, strlen($texto) * 5 + 12);
                }
            }
        }
        $capacidad = max(1, (int)floor(($ancho - array_sum($identidad)) / $anchoNumero));
        $columnas = $datos['conceptos'];
        $resumen = [
            ['id'=>'devengos','codigo'=>'','nombre'=>'Devengos'],
            ['id'=>'deducciones','codigo'=>'','nombre'=>'Deducciones'],
            ['id'=>'neto','codigo'=>'','nombre'=>'Neto'],
        ];
        // Los tres totales permanecen juntos siempre que el ancho lo permita.
        $bloques = array_chunk($columnas, $capacidad);
        if (!$bloques) { $bloques = [[]]; }
        $ultimo = count($bloques) - 1;
        if (count($bloques[$ultimo]) + 3 <= $capacidad) {
            $bloques[$ultimo] = array_merge($bloques[$ultimo], $resumen);
        } else {
            foreach (array_chunk($resumen, $capacidad) as $parte) { $bloques[] = $parte; }
        }
        $columnasResumen = $datos['modo'] === 'solo_cantidades' ? 1 : ($datos['modo'] === 'solo_valores' ? 3 : 4);
        $anchoDescripcion = max(80, $ancho - $anchoNumero * $columnasResumen);
        $fuenteResumen = min(8, 8 * ($ancho - $anchoDescripcion) / ($columnasResumen * $anchoNumero));
        return array_merge($datos, ['anchoDescripcion'=>$anchoDescripcion,'fuenteResumen'=>$fuenteResumen,'bloques'=>$bloques,'identidad'=>$identidad,'ancho'=>$ancho,
            'anchoNumero'=>$anchoNumero,'papel'=>$papel,'orientacion'=>$horizontal ? 'landscape' : 'portrait']);
    }

    public function generar(array $datos, $papel, $orientacion)
    {
        $reporte = $this->distribuir($datos, $papel, $orientacion);
        $pdf = app('dompdf.wrapper')->loadHTML(view('nomina.reportes.listado_acumulados_pdf', $reporte)->render())
            ->setPaper($reporte['papel'], $reporte['orientacion']);
        $pdf->getDomPDF()->getOptions()->setLogOutputFile(null);
        $pdf->output();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $canvas->page_text(28, $canvas->get_height()-22, 'Acumulados de nómina · Página {PAGE_NUM} de {PAGE_COUNT}',
            null, 8, [0.35,0.39,0.43]);
        return $pdf->output();
    }
}
