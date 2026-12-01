<?php

namespace App\Nomina\Services;

use App\Core\Services\DocumentSequenceTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PeriodoPrestaciones
{
    public static function limites($fecha)
    {
        $date = \DateTime::createFromFormat('!Y-m-d', $fecha);
        if (!$date || $date->format('Y-m-d') !== $fecha) {
            throw new \InvalidArgumentException('Fecha de prestaciones inválida.');
        }
        return [$date->format('Y-m-01'), $date->format('Y-m-t')];
    }

    public static function cierre($fecha)
    {
        $limites = static::limites($fecha);
        $dia = min(30, (int)substr($limites[1], 8, 2));
        // Se acepta tanto el cierre comercial como el último día calendario.
        $cierre = substr($limites[0], 0, 8) . sprintf('%02d', $dia);
        if ($fecha !== $cierre && $fecha !== $limites[1]) {
            throw new \InvalidArgumentException('Seleccione el cierre del mes (día 30 o último día calendario).');
        }
        return $cierre;
    }

    public static function anterior($fecha)
    {
        $limites = static::limites($fecha);
        $date = new \DateTime($limites[0]);
        $date->modify('-1 month');
        return static::limites($date->format('Y-m-d'));
    }

    public static function empresa()
    {
        if (!Auth::user() || !(int)Auth::user()->empresa_id) {
            throw new \RuntimeException('Se requiere una empresa autenticada.');
        }
        return (int)Auth::user()->empresa_id;
    }

    public static function ejecutar(\Closure $operation)
    {
        // El mismo bloqueo protege generación, contabilización y retiro, incluso
        // cuando aún no existe una fila del período que pueda bloquearse.
        $empresa = static::empresa();
        return DocumentSequenceTransaction::run(function () use ($operation, $empresa) {
            $row = DB::table('core_empresas')->where('id', $empresa)->lockForUpdate()->first();
            if (!$row) {
                throw new \RuntimeException('Empresa inexistente.');
            }
            return $operation();
        });
    }
}
