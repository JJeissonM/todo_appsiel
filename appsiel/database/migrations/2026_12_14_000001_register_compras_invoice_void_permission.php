<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

class RegisterComprasInvoiceVoidPermission extends Migration
{
    const PERMISSION_NAME = 'compras_anular_facturas';

    public function up()
    {
        if (!Schema::hasTable('permissions')) return;
        $now = date('Y-m-d H:i:s');
        $id = DB::table('permissions')->where('name',self::PERMISSION_NAME)->value('id');
        $data = ['core_app_id'=>9,'modelo_id'=>159,'descripcion'=>'Anular facturas de compras','url'=>'web',
            'parent'=>0,'orden'=>100,'enabled'=>0,'fa_icon'=>'close','updated_at'=>$now];
        if ($id) {
            DB::table('permissions')->where('id',$id)->update($data);
        } else {
            $data['name'] = self::PERMISSION_NAME;
            $data['created_at'] = $now;
            if (Schema::hasColumn('permissions','guard_name')) $data['guard_name'] = 'web';
            $id = DB::table('permissions')->insertGetId($data);
        }
        if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $roles = DB::table('roles')->whereIn('name',['SuperAdmin','Administrador'])->get();
            foreach ($roles as $role) {
                $pivot = ['role_id'=>$role->id,'permission_id'=>$id];
                if (DB::table('role_has_permissions')->where($pivot)->exists()) continue;
                if (Schema::hasColumn('role_has_permissions','orden')) $pivot['orden'] = 0;
                DB::table('role_has_permissions')->insert($pivot);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        if (!Schema::hasTable('permissions')) return;
        $ids = DB::table('permissions')->where('name',self::PERMISSION_NAME)->lists('id');
        foreach (['role_has_permissions','user_has_permissions'] as $table) {
            if (Schema::hasTable($table)) DB::table($table)->whereIn('permission_id',$ids)->delete();
        }
        DB::table('permissions')->whereIn('id',$ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
