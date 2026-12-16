<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNomProvisionesComplementos extends Migration
{
    public function up()
    {
        if (Schema::hasTable('nom_provisiones_complementos')) { return; }
        Schema::create('nom_provisiones_complementos', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->increments('id');
            $table->unsignedInteger('core_empresa_id');
            $table->unsignedInteger('nom_contrato_id');
            $table->date('fecha_fin_mes');
            $table->string('estado', 30);
            $table->text('datos_anteriores');
            $table->text('datos_nuevos');
            $table->string('motivo', 500);
            $table->unsignedInteger('contabilizacion_proceso_id')->nullable()->index();
            $table->string('creado_por');
            $table->string('modificado_por')->nullable();
            $table->timestamps();
            $table->index(['core_empresa_id','nom_contrato_id','fecha_fin_mes'], 'nom_prov_comp_periodo');
        });
    }

    public function down()
    {
        // Conservar la trazabilidad de los ajustes y sus comprobantes.
    }
}
