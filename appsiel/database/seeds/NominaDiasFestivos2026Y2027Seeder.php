<?php

use App\Nomina\Services\CalendarioLaboralColombia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NominaDiasFestivos2026Y2027Seeder extends Seeder
{
    public function run()
    {
        // La estructura pertenece a las migraciones; no crear tablas desde el seeder.
        if (!Schema::hasTable('nom_dias_festivos')) {
            if (isset($this->command)) {
                $this->command->warn('Seeder omitido: no existe la tabla nom_dias_festivos.');
            }
            return;
        }

        $calendario = new CalendarioLaboralColombia();
        $festivos = $calendario->nacionalesConDescripcion(2026)
            + $calendario->nacionalesConDescripcion(2027);
        $timestamps = [];
        foreach (['created_at', 'updated_at'] as $columna) {
            if (Schema::hasColumn('nom_dias_festivos', $columna)) {
                $timestamps[$columna] = date('Y-m-d H:i:s');
            }
        }

        DB::transaction(function () use ($festivos, $timestamps) {
            $existentes = [];
            foreach (DB::table('nom_dias_festivos')->whereBetween('fecha', ['2026-01-01', '2027-12-31'])->get(['fecha']) as $fila) {
                $existentes[$fila->fecha] = true;
            }
            $faltantes = [];
            foreach ($festivos as $fecha=>$observacion) {
                if (!isset($existentes[$fecha])) {
                    $faltantes[] = ['fecha'=>$fecha, 'observacion'=>$observacion] + $timestamps;
                }
            }
            if ($faltantes) { DB::table('nom_dias_festivos')->insert($faltantes); }
        });
    }
}
