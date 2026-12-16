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
}
