<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\PaginaWeb\Services\SectionCatalog;

class ModernizeWebsiteCms extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('pw_seccion') || !Schema::hasTable('pw_paginas')) {
            return;
        }
        Schema::table('pw_seccion', function (Blueprint $table) {
            $table->string('codigo', 60)->nullable()->unique();
            $table->boolean('is_active')->default(1);
            $table->integer('orden')->default(0);
        });
        foreach (SectionCatalog::definitions() as $code => $definition) {
            $names = array($definition[0]);
            if ($code === 'team') $names[] = 'Team';
            DB::table('pw_seccion')->whereIn('nombre', $names)->update(array('codigo' => $code));
        }
        // Normaliza los duplicados anteriores antes de agregar la restricción.
        $used = array();
        foreach (DB::table('pw_paginas')->orderBy('id')->get() as $page) {
            $base = $page->slug ?: 'sitio-' . (str_slug($page->titulo) ?: 'pagina');
            $slug = $base;
            $suffix = 2;
            while (isset($used[$slug])) $slug = $base . '-' . $suffix++;
            $used[$slug] = true;
            DB::table('pw_paginas')->where('id', $page->id)->update(array('slug' => $slug));
        }
        Schema::table('pw_paginas', function (Blueprint $table) {
            $table->text('meta_description')->nullable();
            $table->string('template', 30)->default('legacy');
            $table->unique('slug');
        });
        // Conserva una única portada sin eliminar contenido histórico.
        $home = DB::table('pw_paginas')->where('pagina_inicio', 1)->orderBy('id')->first();
        if ($home) DB::table('pw_paginas')->where('id', '<>', $home->id)->update(array('pagina_inicio' => 0));
    }

    public function down()
    {
        if (!Schema::hasTable('pw_seccion') || !Schema::hasTable('pw_paginas')) return;
        Schema::table('pw_paginas', function (Blueprint $table) {
            $table->dropUnique('pw_paginas_slug_unique');
            $table->dropColumn(array('meta_description', 'template'));
        });
        Schema::table('pw_seccion', function (Blueprint $table) {
            $table->dropUnique('pw_seccion_codigo_unique');
            $table->dropColumn(array('codigo', 'is_active', 'orden'));
        });
    }
}
