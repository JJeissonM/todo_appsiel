<?php

namespace App\Nomina\Services;

use App\Nomina\DiaFestivo;

/** Festivos nacionales (CST 177, leyes 51 de 1983 y 2578 de 2026) más fechas locales. */
class CalendarioLaboralColombia
{
    private $anios = [];

    public function esFestivo($fecha)
    {
        $anio = (int)substr($fecha, 0, 4);
        if (!isset($this->anios[$anio])) {
            $fechas = $this->nacionales($anio);
            foreach (DiaFestivo::whereBetween('fecha', [$anio.'-01-01', $anio.'-12-31'])->get(['fecha']) as $festivo) {
                $fechas[$festivo->fecha] = true;
            }
            $this->anios[$anio] = $fechas;
        }
        return isset($this->anios[$anio][$fecha]);
    }

    public function nacionales($anio)
    {
        return array_fill_keys(array_keys($this->nacionalesConDescripcion($anio)), true);
    }

    public function nacionalesConDescripcion($anio)
    {
        // Algoritmo gregoriano de Pascua; evita depender de la extensión calendar.
        $a = $anio % 19; $b = intdiv($anio, 100); $c = $anio % 100;
        $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3); $h = (19*$a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4); $k = $c % 4;
        $l = (32 + 2*$e + 2*$i - $h - $k) % 7;
        $m = intdiv($a + 11*$h + 22*$l, 451);
        $mes = intdiv($h + $l - 7*$m + 114, 31);
        $dia = (($h + $l - 7*$m + 114) % 31) + 1;
        $pascua = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $anio, $mes, $dia));
        $fechas = [];
        foreach (['01-01'=>'Año Nuevo','05-01'=>'Día del Trabajo','07-20'=>'Independencia de Colombia',
            '08-07'=>'Batalla de Boyacá','12-08'=>'Inmaculada Concepción','12-25'=>'Navidad'] as $fija=>$nombre) {
            $fechas[$anio.'-'.$fija] = $nombre;
        }
        $trasladables = ['01-06'=>'Epifanía del Señor','03-19'=>'San José','06-29'=>'San Pedro y San Pablo',
            '08-15'=>'Asunción de la Virgen','10-12'=>'Día de la Diversidad Étnica y Cultural',
            '11-01'=>'Todos los Santos','11-11'=>'Independencia de Cartagena'];
        // Ley 2578 de 2026, art. 6. Traslado confirmado por Circular MINTIC 23/2026.
        // https://normograma.mintic.gov.co/mintic/compilacion/docs/circular_mintic_0023_2026.htm
        if ($anio >= 2026) { $trasladables['07-09'] = 'Nuestra Señora del Rosario de Chiquinquirá'; }
        foreach ($trasladables as $trasladable=>$nombre) {
            $fecha = new \DateTimeImmutable($anio.'-'.$trasladable);
            $fecha = $fecha->modify('+'.((8-(int)$fecha->format('N')) % 7).' days');
            $clave = $fecha->format('Y-m-d');
            $fechas[$clave] = isset($fechas[$clave]) ? $fechas[$clave].' / '.$nombre : $nombre;
        }
        foreach ([-3=>'Jueves Santo',-2=>'Viernes Santo',43=>'Ascensión del Señor',
            64=>'Corpus Christi',71=>'Sagrado Corazón de Jesús'] as $offset=>$nombre) {
            $clave = $pascua->modify(sprintf('%+d days', $offset))->format('Y-m-d');
            $fechas[$clave] = isset($fechas[$clave]) ? $fechas[$clave].' / '.$nombre : $nombre;
        }
        ksort($fechas);
        return $fechas;
    }
}
