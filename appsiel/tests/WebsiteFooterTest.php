<?php

use Illuminate\Support\Facades\DB;

class WebsiteFooterTest extends TestCase
{
    protected function setUp()
    {
        parent::setUp();
        DB::beginTransaction();
        $user = App\User::create(array('empresa_id'=>1,'name'=>'Prueba pie CMS','email'=>str_random(12).'@example.invalid','password'=>bcrypt('test')));
        $user->assignRole('Administrador');
        $this->actingAs($user);
    }

    protected function tearDown()
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_categoria_del_pie_devuelve_sus_enlaces()
    {
        $category = App\web\CategoriaFooter::with('enlaces')->firstOrFail();
        $this->get('/footer/'.$category->id.'/categorias')->assertResponseOk();
        $data = json_decode($this->response->getContent(),true);
        $this->assertEquals('ok',$data['status']);
        $this->assertEquals($category->texto,$data['categoria']['texto']);
        $this->assertCount($category->enlaces->count(),$data['enlaces']);
    }

    public function test_categoria_ajena_a_ids_de_aplicacion_permite_editar_y_administrar_enlaces()
    {
        $category = App\web\CategoriaFooter::create(array('id'=>987654,'footer_id'=>App\web\Footer::firstOrFail()->id,'texto'=>'Enlaces de prueba'));
        $link = App\web\EnlaceFooter::create(array('categoria_id'=>$category->id,'texto'=>'Contacto','enlace'=>'/sitio-contacto','icono'=>''));
        $this->get('/footer/'.$category->id.'/categorias')->assertResponseOk();
        $data = json_decode($this->response->getContent(),true);
        $this->assertEquals($link->id,$data['enlaces'][0]['id']);
        $this->put('/footer/edit/categoria/'.$category->id,array('texto'=>'Información actualizada'))->assertResponseStatus(302);
        $this->assertEquals('Información actualizada',App\web\CategoriaFooter::find($category->id)->texto);
        $this->get('/footer/categoria/eliminar/enlace/'.$link->id)->assertResponseOk();
        $this->assertEquals('ok',json_decode($this->response->getContent(),true)['estado']);
        $this->assertNull(App\web\EnlaceFooter::find($link->id));
        $this->get('/footer/eliminar/seccion/'.$category->id)->assertResponseOk();
        $this->assertNull(App\web\CategoriaFooter::find($category->id));
    }

    public function test_categoria_inexistente_devuelve_error_explicito()
    {
        $this->get('/footer/99999999/categorias')->assertResponseOk();
        $this->assertEquals('error',json_decode($this->response->getContent(),true)['status']);
    }

    public function test_enlaces_del_editor_exigen_sesion()
    {
        Auth::logout();
        $category = App\web\CategoriaFooter::firstOrFail();
        $this->get('/footer/'.$category->id.'/categorias')->assertRedirectedTo('/login');
    }

    public function test_colores_vacios_se_guardan_null_y_se_muestran_como_sin_color()
    {
        $footer = App\web\Footer::firstOrFail();
        $data = array_except($footer->getAttributes(),array('id','created_at','updated_at'));
        foreach (array('background','background2','color') as $field) $data[$field] = '';
        $this->put('/footer/'.$footer->id,$data)->assertResponseStatus(302);
        $this->assertSessionHas('flash_message');
        $footer = App\web\Footer::find($footer->id);
        foreach (array('background','background2','color') as $field) $this->assertNull($footer->$field);
        $this->get('/footer?id=10&id_modelo=0')->assertResponseOk();
        $document = new DOMDocument;
        @$document->loadHTML($this->response->getContent());
        $xpath = new DOMXPath($document);
        foreach (array('background','background2','color') as $field) {
            $this->assertEquals(1,$xpath->query('//input[@id="footer_'.$field.'"][@disabled]')->length);
            $this->assertEquals(1,$xpath->query('//input[@data-color-input="footer_'.$field.'"][@checked]')->length);
        }
        $this->assertContains('background: transparent; color: inherit;', $this->response->getContent());
        $this->get('/sitio-inicio-hotel')->assertResponseOk();
        $this->assertContains('.hotel-footer{background:transparent;color:inherit}', $this->response->getContent());
    }

    public function test_un_solo_color_de_fondo_se_muestra_solido_y_se_puede_restaurar_degradado()
    {
        $footer = App\web\Footer::firstOrFail();
        $this->put('/footer/'.$footer->id,array('ubicacion'=>$footer->ubicacion,'background'=>'#123456','background2'=>null,'color'=>'#ffffff'))->assertResponseStatus(302);
        $this->get('/sitio-inicio-hotel')->assertResponseOk();
        $this->assertContains('.hotel-footer{background:#123456;color:#ffffff}', $this->response->getContent());
        $this->put('/footer/'.$footer->id,array('ubicacion'=>$footer->ubicacion,'background2'=>'#abcdef'))->assertResponseStatus(302);
        $this->get('/sitio-inicio-hotel')->assertResponseOk();
        $this->assertContains('linear-gradient(90deg,#123456,#abcdef)', $this->response->getContent());
    }

    public function test_crear_pie_con_colores_null()
    {
        $data = array_except(App\web\Footer::firstOrFail()->getAttributes(),array('id','created_at','updated_at'));
        foreach (array('background','background2','color') as $field) $data[$field] = null;
        $count = App\web\Footer::count();
        $this->post('/footer',$data)->assertResponseStatus(302);
        $this->assertSessionHas('flash_message');
        $this->assertEquals($count+1,App\web\Footer::count());
        $record = App\web\Footer::orderBy('id','desc')->firstOrFail();
        foreach (array('background','background2','color') as $field) $this->assertNull($record->$field);
    }

    public function test_color_invalido_no_modifica_el_pie()
    {
        $footer = App\web\Footer::firstOrFail();
        $this->put('/footer/'.$footer->id,array('background'=>'invalid'))->assertResponseStatus(302);
        $this->assertSessionHasErrors('background');
        $this->assertEquals($footer->getAttributes(),App\web\Footer::find($footer->id)->getAttributes());
    }
}
