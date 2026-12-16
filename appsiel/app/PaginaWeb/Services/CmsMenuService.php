<?php

namespace App\PaginaWeb\Services;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

class CmsMenuService
{
    public function install($appId)
    {
        DB::transaction(function () use ($appId) {
            $this->group($appId, 'pagina_web.structure', 'Estructura', 1, array(
                'pw_paginas', 'pw_barra_de_navegacion', 'pw_pie_de_pagina',
            ));
            $this->group($appId, 'pagina_web.hotels', 'Hoteles', 8, array(
                'pagina_web.hotel_sites', 'pagina_web.booking_sections', 'pagina_web.bookings',
            ));
            // enabled controla visibilidad, no elimina la autorización existente.
            DB::table('permissions')->where('core_app_id', $appId)
                ->whereIn('name', array('pagina_web.manage', 'pagina_web.sections'))
                ->update(array('enabled' => 0));
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function group($appId, $name, $label, $order, array $children)
    {
        $group = Permission::firstOrNew(array('name' => $name));
        $group->fill(array('core_app_id'=>$appId, 'modelo_id'=>0, 'descripcion'=>$label,
            'url'=>'#', 'parent'=>0, 'orden'=>$order, 'enabled'=>1, 'fa_icon'=>'folder-open'));
        $group->save();
        foreach ($children as $index => $child) {
            DB::table('permissions')->where('core_app_id', $appId)->where('name', $child)
                ->update(array('parent'=>$group->id, 'orden'=>$index+1));
        }
        $ids = DB::table('permissions')->where('core_app_id', $appId)->whereIn('name', $children)->lists('id');
        // El padre debe ser visible para quienes ya tienen acceso a sus hijos.
        // No se conceden permisos adicionales sobre las acciones de esos hijos.
        foreach (array('role_has_permissions'=>'role_id', 'user_has_permissions'=>'user_id') as $table => $ownerColumn) {
            $owners = DB::table($table)->whereIn('permission_id', $ids)->distinct()->lists($ownerColumn);
            foreach ($owners as $owner) {
                if (!DB::table($table)->where($ownerColumn, $owner)->where('permission_id', $group->id)->exists()) {
                    DB::table($table)->insert(array($ownerColumn=>$owner, 'permission_id'=>$group->id));
                }
            }
        }
    }
}
