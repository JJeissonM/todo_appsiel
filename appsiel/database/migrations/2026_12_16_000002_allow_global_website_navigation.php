<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AllowGlobalWebsiteNavigation extends Migration
{
    public function up()
    {
        if (Schema::hasTable('pw_navegacion')) {
            // El formulario administra un menú global; conserva las asociaciones anteriores.
            DB::statement('ALTER TABLE pw_navegacion MODIFY widget_id INT UNSIGNED NULL DEFAULT NULL');
        }
    }

    public function down()
    {
        if (!Schema::hasTable('pw_navegacion')) return;
        if (DB::table('pw_navegacion')->whereNull('widget_id')->exists()) {
            throw new \RuntimeException('Asocie las navegaciones globales a un bloque antes de revertir esta migración.');
        }
        DB::statement('ALTER TABLE pw_navegacion MODIFY widget_id INT UNSIGNED NOT NULL');
    }
}
