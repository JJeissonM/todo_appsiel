<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReorganizeWebsiteMenu extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('sys_aplicaciones')) return;
        $appId = DB::table('sys_aplicaciones')->where('app', 'pagina_web')->value('id');
        if ($appId) app(\App\PaginaWeb\Services\CmsMenuService::class)->install($appId);
    }

    public function down()
    {
        $appId = DB::table('sys_aplicaciones')->where('app', 'pagina_web')->value('id');
        if (!$appId) return;
        DB::transaction(function () use ($appId) {
            $groups = DB::table('permissions')->where('core_app_id',$appId)
                ->whereIn('name',array('pagina_web.structure','pagina_web.hotels'))->lists('id');
            DB::table('permissions')->where('core_app_id',$appId)->whereIn('parent',$groups)->update(array('parent'=>0));
            DB::table('permissions')->whereIn('id',$groups)->update(array('enabled'=>0));
            DB::table('permissions')->where('core_app_id',$appId)
                ->whereIn('name',array('pagina_web.manage','pagina_web.sections'))->update(array('enabled'=>1));
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
