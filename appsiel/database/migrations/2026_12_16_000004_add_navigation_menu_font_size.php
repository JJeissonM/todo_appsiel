<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddNavigationMenuFontSize extends Migration
{
    public function up()
    {
        Schema::table('pw_navegacion', function (Blueprint $table) {
            $table->unsignedSmallInteger('menu_font_size')->nullable();
        });
    }

    public function down()
    {
        Schema::table('pw_navegacion', function (Blueprint $table) {
            $table->dropColumn('menu_font_size');
        });
    }
}
