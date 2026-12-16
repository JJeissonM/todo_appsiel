<?php

use App\PaginaWeb\Services\CmsMenuService;
use App\Core\Menu;
use Illuminate\Support\Facades\DB;

class WebsiteCmsMenuTest extends TestCase
{
    protected function setUp()
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown()
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_menu_agrupa_sin_duplicados_y_conserva_permisos_ocultos()
    {
        $appId=DB::table('sys_aplicaciones')->where('app','pagina_web')->value('id');
        $service=new CmsMenuService;
        $service->install($appId);
        $service->install($appId);
        $root=array();
        foreach (Menu::menus($appId) as $item) if ($item['parent']==0) $root[$item['name']]=$item;
        $this->assertSame(array('pw_paginas','pw_barra_de_navegacion','pw_pie_de_pagina'),array_column($root['pagina_web.structure']['submenu'],'name'));
        $this->assertSame(array('pagina_web.hotel_sites','pagina_web.booking_sections','pagina_web.bookings'),array_column($root['pagina_web.hotels']['submenu'],'name'));
        foreach (array('pagina_web.manage','pagina_web.sections') as $name) {
            $this->assertArrayNotHasKey($name,$root);
            $this->assertNotNull(DB::table('permissions')->where('name',$name)->first());
        }
        $this->assertEquals(1,DB::table('permissions')->where('name','pagina_web.structure')->count());
        $this->assertEquals(1,DB::table('permissions')->where('name','pagina_web.hotels')->count());
    }

    public function test_usuario_con_un_hijo_recibe_el_padre_sin_otros_permisos_hijos()
    {
        $user=App\User::create(array('empresa_id'=>1,'name'=>'Prueba menú CMS','email'=>str_random(12).'@example.invalid','password'=>bcrypt('test')));
        $user->givePermissionTo('pagina_web.bookings');
        $appId=DB::table('sys_aplicaciones')->where('app','pagina_web')->value('id');
        (new CmsMenuService)->install($appId);
        $parentId=DB::table('permissions')->where('name','pagina_web.hotels')->value('id');
        $this->assertEquals(1,DB::table('user_has_permissions')->where('user_id',$user->id)->where('permission_id',$parentId)->count());
        $otherIds=DB::table('permissions')->whereIn('name',array('pagina_web.hotel_sites','pagina_web.booking_sections'))->lists('id');
        $this->assertEquals(0,DB::table('user_has_permissions')->where('user_id',$user->id)->whereIn('permission_id',$otherIds)->count());
    }
}
