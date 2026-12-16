<?php

use Illuminate\Database\Migrations\Migration;

class RegisterWebsiteCms extends Migration
{
    public function up()
    {
        foreach (array('pw_seccion','pw_paginas','pw_hotel_sites','pw_hotel_booking_sections','pw_hotel_bookings','sys_aplicaciones','sys_modelos','sys_campos','sys_modelo_tiene_campos','permissions','roles','role_has_permissions','user_has_permissions') as $table) {
            if (!\Schema::hasTable($table)) return;
        }
        if (\Schema::hasColumn('pw_seccion', 'codigo')) app(\App\PaginaWeb\Services\CmsInstallationService::class)->install();
    }

    public function down()
    {
        // Los metadatos pueden contener personalizaciones administrativas.
        // Se conservan para no eliminar permisos compartidos ni campos de usuario.
    }
}
