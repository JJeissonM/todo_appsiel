<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AllowNullNavigationTextColor extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('pw_navegacion')) return;
        DB::statement('ALTER TABLE pw_navegacion MODIFY color VARCHAR(255) NULL DEFAULT NULL');
    }

    public function down()
    {
        if (!Schema::hasTable('pw_navegacion')) return;
        DB::table('pw_navegacion')->whereNull('color')->update(array('color'=>''));
        DB::statement('ALTER TABLE pw_navegacion MODIFY color VARCHAR(255) NOT NULL');
    }
}
