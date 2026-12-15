<?php

use Illuminate\Database\Migrations\Migration;

class RegisterWebsiteCms extends Migration
{
    public function up()
    {
        if (\Schema::hasColumn('pw_seccion', 'codigo')) app(\App\PaginaWeb\Services\CmsInstallationService::class)->install();
    }

    public function down()
    {
        // Los metadatos pueden contener personalizaciones administrativas.
        // Se conservan para no eliminar permisos compartidos ni campos de usuario.
    }
}
