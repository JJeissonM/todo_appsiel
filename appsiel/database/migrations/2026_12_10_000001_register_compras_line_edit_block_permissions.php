<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

class RegisterComprasLineEditBlockPermissions extends Migration
{
    protected function permisos()
    {
        return [
            'compras_bloquear_edicion_lineas_contado'=>'Permitir edición de líneas de facturas de compras de contado',
            'compras_bloquear_edicion_lineas_credito'=>'Permitir edición de líneas de facturas de compras a crédito',
        ];
    }

    public function up()
    {
        if (!Schema::hasTable('permissions')) return;
        $now = date('Y-m-d H:i:s');
        foreach ($this->permisos() as $name=>$descripcion) {
            $id = DB::table('permissions')->where('name',$name)->value('id');
            $data = ['core_app_id'=>9,'modelo_id'=>159,'descripcion'=>$descripcion,'url'=>'web',
                'parent'=>0,'orden'=>99,'enabled'=>0,'fa_icon'=>'lock','updated_at'=>$now];
            if ($id) {
                DB::table('permissions')->where('id',$id)->update($data);
            } else {
                $data['name'] = $name;
                $data['created_at'] = $now;
                if (Schema::hasColumn('permissions','guard_name')) $data['guard_name'] = 'web';
                DB::table('permissions')->insert($data);
            }
        }
        // No se asignan automáticamente: la edición requiere el permiso correspondiente.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        if (!Schema::hasTable('permissions')) return;
        $ids = DB::table('permissions')->whereIn('name',array_keys($this->permisos()))->lists('id');
        foreach (['role_has_permissions','user_has_permissions'] as $table) {
            if (Schema::hasTable($table)) DB::table($table)->whereIn('permission_id',$ids)->delete();
        }
        DB::table('permissions')->whereIn('id',$ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
