<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AllowNullFooterColors extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('pw_footer')) return;
        DB::statement('ALTER TABLE pw_footer MODIFY background VARCHAR(20) NULL DEFAULT NULL, MODIFY background2 VARCHAR(20) NULL DEFAULT NULL, MODIFY color VARCHAR(20) NULL DEFAULT NULL');
    }

    public function down()
    {
        if (!Schema::hasTable('pw_footer')) return;
        foreach (array('background','background2','color') as $field) DB::table('pw_footer')->whereNull($field)->update(array($field=>''));
        DB::statement('ALTER TABLE pw_footer MODIFY background VARCHAR(20) NOT NULL, MODIFY background2 VARCHAR(20) NOT NULL, MODIFY color VARCHAR(20) NOT NULL');
    }
}
