<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPeriodoCausadoPrevistoToNomLibroVacaciones extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('nom_libro_vacaciones')) { return; }
        foreach (['periodo_causado_previsto_desde', 'periodo_causado_previsto_hasta'] as $campo) {
            if (!Schema::hasColumn('nom_libro_vacaciones', $campo)) {
                Schema::table('nom_libro_vacaciones', function (Blueprint $table) use ($campo) {
                    $table->date($campo)->nullable();
                });
            }
        }
    }

    public function down()
    {
        if (!Schema::hasTable('nom_libro_vacaciones')) { return; }
        foreach (['periodo_causado_previsto_desde', 'periodo_causado_previsto_hasta'] as $campo) {
            if (Schema::hasColumn('nom_libro_vacaciones', $campo)) {
                Schema::table('nom_libro_vacaciones', function (Blueprint $table) use ($campo) {
                    $table->dropColumn($campo);
                });
            }
        }
    }
}
