<?php

use Illuminate\Support\Facades\DB;
use App\web\Configuraciones;
use App\web\Configuracionfuente;
use App\web\Fuente;

class WebsiteNavigationTest extends TestCase
{
    protected function setUp()
    {
        parent::setUp();
        DB::beginTransaction();
        $user = App\User::create(array('empresa_id'=>1,'name'=>'Prueba navegación','email'=>str_random(12).'@example.invalid','password'=>bcrypt('test')));
        $user->assignRole('Administrador');
        $this->actingAs($user);
    }

    protected function tearDown()
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_navegacion_sin_fuentes_configuradas_muestra_selector_predeterminado()
    {
        if (Configuracionfuente::count() > 0) $this->markTestSkipped('Este escenario requiere el sitio instalado sin fuentes seleccionadas.');
        $this->get('/navegacion/create?id=10&id_modelo=0')->assertResponseOk();
        $this->assertContains('Predeterminada (sans-serif)', $this->response->getContent());
        $document = new DOMDocument;
        @$document->loadHTML($this->response->getContent());
        $xpath = new DOMXPath($document);
        $this->assertEquals(1, $xpath->query('//select[@name="configuracionfuente_id"][@disabled]')->length);
    }

    public function test_navegacion_existente_sin_fuente_muestra_vista_previa()
    {
        $widget = App\web\Widget::firstOrFail();
        $nav = App\web\Navegacion::create(array(
            'widget_id'=>$widget->id,'color'=>'#ffffff','alpha'=>10,'fixed'=>0,'configuracionfuente_id'=>0,
            'background'=>json_encode(array('background_0'=>'#574696','background_1'=>'#42A3DC')),
            'logo'=>json_encode(array('imagen_logo'=>'','altura_logo'=>50,'anchura_logo'=>80)),
        ));
        $this->get('/navegacion/create?id=10&id_modelo=0')->assertResponseOk();
        $html = $this->response->getContent();
        $this->assertContains('Vista Previa del Menú de Navegación', $html);
        $this->assertContains('sans-serif', $html);
    }

    public function test_navegacion_con_fuentes_configuradas_muestra_opciones_disponibles()
    {
        $configuration = Configuraciones::first();
        if (!$configuration) $configuration = Configuraciones::create(array('color_primario'=>'#574696','color_segundario'=>'#42A3DC','color_terciario'=>'#50B794'));
        $source = Fuente::create(array('font'=>'Fuente de prueba CMS','path'=>'fonts/prueba'));
        $configured = Configuracionfuente::create(array('fuente_id'=>$source->id,'configuracion_id'=>$configuration->id));
        $this->get('/navegacion/create?id=10&id_modelo=0')->assertResponseOk();
        $this->assertContains('value="'.$configured->id.'">Fuente de prueba CMS</option>', $this->response->getContent());
    }

    private function navigationData()
    {
        return array(
            'background'=>array('#574696', '#42A3DC'), 'color'=>'#ffffff',
            'altura_logo'=>50, 'anchura_logo'=>80, 'alpha'=>10,
        );
    }

    public function test_guardar_navegacion_sin_logo_y_sin_fuente()
    {
        $count = App\web\Navegacion::count();
        $this->post('/navegacion/store', $this->navigationData())->assertResponseStatus(302);
        $this->assertSessionHas('flash_message');
        $this->assertEquals($count + 1, App\web\Navegacion::count());
        $nav = App\web\Navegacion::orderBy('id', 'desc')->firstOrFail();
        $logo = json_decode($nav->logo, true);
        $this->assertSame('', $logo['imagen_logo']);
        $this->assertEquals(50, $logo['altura_logo']);
        $this->assertEquals(80, $logo['anchura_logo']);
        $this->assertEquals(0, $nav->fixed);
        $this->assertNull($nav->widget_id);
        $this->assertEquals(array('background_0'=>'#574696', 'background_1'=>'#42A3DC'), json_decode($nav->background, true));
    }

    public function test_actualizar_navegacion_sin_subir_logo_conserva_el_existente()
    {
        $data = $this->navigationData();
        $data['fixed'] = 'on';
        $this->post('/navegacion/store', $data)->assertResponseStatus(302);
        $nav = App\web\Navegacion::orderBy('id', 'desc')->firstOrFail();
        $nav->widget_id = App\web\Widget::firstOrFail()->id;
        $nav->logo = json_encode(array('imagen_logo'=>'img/logos/existente.png', 'altura_logo'=>50, 'anchura_logo'=>80));
        $nav->save();
        $widgetId = $nav->widget_id;
        $data['altura_logo'] = 70;
        $this->put('/navegacion/'.$nav->id, $data)->assertResponseStatus(302);
        $this->assertSessionHas('flash_message');
        $nav = App\web\Navegacion::findOrFail($nav->id);
        $logo = json_decode($nav->logo, true);
        $this->assertSame('img/logos/existente.png', $logo['imagen_logo']);
        $this->assertEquals(70, $logo['altura_logo']);
        $this->assertEquals(1, $nav->fixed);
        $this->assertEquals($widgetId, $nav->widget_id);
    }
}
