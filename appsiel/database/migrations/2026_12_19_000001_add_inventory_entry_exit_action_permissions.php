<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AddInventoryEntryExitActionPermissions extends Migration
{
    public function up()
    {
        foreach (['entradas' => 248, 'salidas' => 249] as $type => $model) {
            foreach (['editar', 'anular'] as $action) {
                $permission = Permission::firstOrNew(['name' => 'inventarios.' . $type . '.' . $action]);
                $permission->core_app_id = 8;
                $permission->modelo_id = $model;
                $permission->descripcion = ucfirst($action) . ' ' . $type . ' de almacén';
                $permission->url = '';
                $permission->parent = 0;
                $permission->orden = 0;
                $permission->enabled = 0;
                $permission->fa_icon = $action === 'editar' ? 'fa fa-edit' : 'fa fa-close';
                $permission->save();
                foreach (Role::whereIn('name', ['SuperAdmin', 'Administrador'])->get() as $role) {
                    $role->givePermissionTo($permission);
                }
            }
        }
    }

    public function down()
    {
        foreach (['entradas', 'salidas'] as $type) {
            foreach (['editar', 'anular'] as $action) {
                $permission = Permission::where('name', 'inventarios.' . $type . '.' . $action)->first();
                if ($permission) {
                    $permission->delete();
                }
            }
        }
    }
}
