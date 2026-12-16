<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class AllowNullNavigationTextColor extends Migration
{
    public function up()
    {
        DB::statement('ALTER TABLE pw_navegacion MODIFY color VARCHAR(255) NULL DEFAULT NULL');
    }

    public function down()
    {
        DB::table('pw_navegacion')->whereNull('color')->update(array('color'=>''));
        DB::statement('ALTER TABLE pw_navegacion MODIFY color VARCHAR(255) NOT NULL');
    }
}
