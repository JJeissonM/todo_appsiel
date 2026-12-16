<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProtectLibroVacaciones extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('nom_libro_vacaciones')) { return; }
        $duplicados = DB::table('nom_libro_vacaciones')->select('novedad_tnl_id')
            ->where('novedad_tnl_id', '>', 0)->groupBy('novedad_tnl_id')->havingRaw('COUNT(*) > 1')->first();
        if ($duplicados) { throw new RuntimeException('Concilie novedades duplicadas en el libro de vacaciones antes de migrar.'); }
        DB::table('nom_libro_vacaciones')->where('novedad_tnl_id', 0)->update(['novedad_tnl_id'=>null]);
        foreach (['fecha_aviso','soporte_compensacion','soporte_anticipo'] as $campo) {
            if (!Schema::hasColumn('nom_libro_vacaciones', $campo)) {
                Schema::table('nom_libro_vacaciones', function (Blueprint $table) use ($campo) {
                    if ($campo === 'fecha_aviso') { $table->date($campo)->nullable(); }
                    else { $table->string($campo, 500)->nullable(); }
                });
            }
        }
        $indices = [
            'lv_novedad_unica'=>['novedad_tnl_id'],
            'lv_contrato_periodo'=>['nom_contrato_id','periodo_pagado_hasta'],
            'lv_documento_contrato'=>['nom_doc_encabezado_id','nom_contrato_id'],
        ];
        foreach ($indices as $nombre=>$campos) {
            $existe = DB::connection()->getDriverName() === 'sqlite'
                ? DB::select("SELECT name FROM sqlite_master WHERE type='index' AND name=?", [$nombre])
                : DB::select('SHOW INDEX FROM nom_libro_vacaciones WHERE Key_name = ?', [$nombre]);
            if (!$existe) {
                Schema::table('nom_libro_vacaciones', function (Blueprint $table) use ($nombre, $campos) {
                    if ($nombre === 'lv_novedad_unica') { $table->unique($campos, $nombre); }
                    else { $table->index($campos, $nombre); }
                });
            }
        }
        if (!Schema::hasTable('nom_libro_vacaciones_auditoria')) {
            Schema::create('nom_libro_vacaciones_auditoria', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('libro_id')->index();
                $table->unsignedInteger('usuario_id')->nullable();
                $table->string('accion', 30);
                $table->text('antes')->nullable();
                $table->text('despues')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down()
    {
        // El historial laboral y su auditoría se conservan: no borrar evidencia al revertir código.
    }
}
