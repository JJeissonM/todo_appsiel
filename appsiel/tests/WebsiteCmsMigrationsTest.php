<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WebsiteCmsMigrationsTest extends TestCase
{
    private $originalConnection;
    private $database;

    protected function setUp()
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        if (!app()->environment(array('local','testing')) || DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requiere MySQL local/de pruebas y permiso para crear una base temporal.');
        }
        $this->database = 'cms_migrations_test_' . strtolower(str_random(12));
        try {
            DB::statement('CREATE DATABASE `' . $this->database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->database = null;
            if (isset($e->errorInfo[1]) && in_array((int)$e->errorInfo[1],array(1044,1045,1227))) {
                $this->markTestSkipped('El usuario de pruebas no tiene permiso para crear una base temporal.');
            }
            throw $e;
        }
        $settings = config('database.connections.' . $this->originalConnection);
        $settings['database'] = $this->database;
        $settings['prefix'] = '';
        config(array('database.connections.cms_migrations_test'=>$settings));
        DB::setDefaultConnection('cms_migrations_test');
        Schema::clearResolvedInstance('db.schema');
        app()->forgetInstance('db.schema');
    }

    protected function tearDown()
    {
        DB::setDefaultConnection($this->originalConnection);
        Schema::clearResolvedInstance('db.schema');
        app()->forgetInstance('db.schema');
        DB::purge('cms_migrations_test');
        if ($this->database) DB::statement('DROP DATABASE `' . $this->database . '`');
        parent::tearDown();
    }

    private function migrations()
    {
        $names = array(
            '2026_12_15_000001_modernize_website_cms'=>'ModernizeWebsiteCms',
            '2026_12_15_000002_create_website_hotel_booking_tables'=>'CreateWebsiteHotelBookingTables',
            '2026_12_15_000003_register_website_cms'=>'RegisterWebsiteCms',
            '2026_12_15_000004_add_website_booking_notifications'=>'AddWebsiteBookingNotifications',
            '2026_12_16_000001_reorganize_website_menu'=>'ReorganizeWebsiteMenu',
            '2026_12_16_000002_allow_global_website_navigation'=>'AllowGlobalWebsiteNavigation',
            '2026_12_16_000003_allow_null_navigation_text_color'=>'AllowNullNavigationTextColor',
            '2026_12_16_000004_add_navigation_menu_font_size'=>'AddNavigationMenuFontSize',
            '2026_12_16_000005_allow_null_footer_colors'=>'AllowNullFooterColors',
        );
        $migrations = array();
        foreach ($names as $file=>$class) {
            require_once database_path('migrations/' . $file . '.php');
            $migrations[] = new $class;
        }
        return $migrations;
    }

    public function test_migrar_y_revertir_sin_tablas_del_cms_no_crea_tablas_ni_falla()
    {
        $migrations = $this->migrations();
        foreach ($migrations as $migration) $migration->up();
        $this->assertCount(0, DB::select('SHOW TABLES'));
        foreach (array_reverse($migrations) as $migration) $migration->down();
        $this->assertCount(0, DB::select('SHOW TABLES'));
    }

    public function test_migraciones_sobre_cms_existente_conservan_datos_y_se_revierten()
    {
        Schema::create('pw_seccion', function (Blueprint $table) { $table->increments('id'); $table->string('nombre'); });
        Schema::create('pw_paginas', function (Blueprint $table) {
            $table->increments('id'); $table->string('titulo'); $table->string('slug'); $table->boolean('pagina_inicio')->default(0);
        });
        Schema::create('pw_widget', function (Blueprint $table) { $table->increments('id'); });
        Schema::create('pw_navegacion', function (Blueprint $table) {
            $table->increments('id'); $table->integer('widget_id')->unsigned(); $table->string('color');
        });
        Schema::create('pw_footer', function (Blueprint $table) {
            $table->increments('id'); $table->string('background',20); $table->string('background2',20); $table->string('color',20);
        });
        DB::table('pw_seccion')->insert(array('nombre'=>'Slider'));
        DB::table('pw_paginas')->insert(array('titulo'=>'Inicio','slug'=>'sitio-inicio','pagina_inicio'=>1));
        DB::table('pw_navegacion')->insert(array('widget_id'=>1,'color'=>'#123456'));
        DB::table('pw_footer')->insert(array('background'=>'#123456','background2'=>'#abcdef','color'=>'#ffffff'));
        $migrations = $this->migrations();
        foreach ($migrations as $migration) $migration->up();
        $this->assertSame('slider',DB::table('pw_seccion')->value('codigo'));
        $this->assertSame('sitio-inicio',DB::table('pw_paginas')->value('slug'));
        $this->assertTrue(Schema::hasColumn('pw_navegacion','menu_font_size'));
        $this->assertTrue(Schema::hasColumn('pw_hotel_bookings','notification_status'));
        DB::table('pw_navegacion')->update(array('color'=>null));
        DB::table('pw_footer')->update(array('background'=>null,'background2'=>null,'color'=>null));
        $this->assertNull(DB::table('pw_navegacion')->value('color'));
        $this->assertNull(DB::table('pw_footer')->value('background'));
        foreach (array_reverse($migrations) as $migration) $migration->down();
        $this->assertFalse(Schema::hasColumn('pw_navegacion','menu_font_size'));
        $this->assertFalse(Schema::hasTable('pw_hotel_bookings'));
        $this->assertEquals(1,DB::table('pw_paginas')->count());
        $this->assertSame('Slider',DB::table('pw_seccion')->value('nombre'));
    }

    public function test_ajustes_de_notificaciones_y_menu_no_fallan_si_la_columna_ya_existe()
    {
        $this->migrations();
        Schema::create('pw_hotel_bookings',function(Blueprint $table){$table->increments('id');});
        Schema::create('pw_navegacion',function(Blueprint $table){$table->increments('id');});
        foreach (array(new AddWebsiteBookingNotifications,new AddNavigationMenuFontSize) as $migration) {
            $migration->up();
            $migration->up();
            $migration->down();
            $migration->down();
        }
        $this->assertFalse(Schema::hasColumn('pw_hotel_bookings','notification_status'));
        $this->assertFalse(Schema::hasColumn('pw_navegacion','menu_font_size'));
    }
}
