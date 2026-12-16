<?php

namespace App\Nomina\Services;

class PeriodoCausadoVacaciones
{
    public function fin($desde, $diasReconocidos)
    {
        $inicio = \DateTimeImmutable::createFromFormat('!Y-m-d', $desde);
        if (!$inicio || $inicio->format('Y-m-d') !== $desde || $diasReconocidos <= 0) {
            throw new \InvalidArgumentException('Período o días de vacaciones inválidos.');
        }
        // Distribuir proporcionalmente entre aniversarios; incluye disfrutados y compensados.
        $anios = (int)floor($diasReconocidos / 15);
        $resto = $diasReconocidos - $anios * 15;
        $cursor = $inicio->modify('+'.$anios.' years');
        if ($resto > 0.000001) {
            $siguiente = $inicio->modify('+'.($anios + 1).' years');
            $dias = max(1, (int)round($cursor->diff($siguiente)->days * $resto / 15));
            $cursor = $cursor->modify('+'.$dias.' days');
        }
        return $cursor->modify('-1 day')->format('Y-m-d');
    }
}
