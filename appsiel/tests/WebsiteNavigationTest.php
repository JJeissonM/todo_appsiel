<?php

use Illuminate\Support\Facades\DB;
use App\web\Configuraciones;
use App\web\Configuracionfuente;
use App\web\Fuente;

class WebsiteNavigationTest extends TestCase
{
    private $temporaryFiles = array();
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
        foreach ($this->temporaryFiles as $path) if (is_file($path)) unlink($path);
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
        App\web\Navegacion::orderBy('id')->first()->update(array('configuracionfuente_id'=>null));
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

    private function logoFile($valid = true)
    {
        $path = tempnam(sys_get_temp_dir(), 'cms-nav-logo-');
        $this->temporaryFiles[] = $path;
        file_put_contents($path, $valid ? base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8ioAAAAASUVORK5CYII=') : '<?php echo "invalid";');
        return new Illuminate\Http\UploadedFile($path, $valid ? 'logo.png' : 'logo.php', $valid ? 'image/png' : 'text/plain', null, null, true);
    }

    public function test_crear_navegacion_con_logo_lo_almacena_en_cms_media()
    {
        $this->call('POST', '/navegacion/store', $this->navigationData(), array(), array('imagen_logo'=>$this->logoFile()));
        $nav = App\web\Navegacion::orderBy('id','desc')->firstOrFail();
        $logo = json_decode($nav->logo, true);
        if (strpos($logo['imagen_logo'],'cms-media/') === 0) $this->temporaryFiles[] = storage_path('app/'.$logo['imagen_logo']);
        $this->assertResponseStatus(302);
        $this->assertSessionHas('flash_message');
        $this->assertRegExp('#^cms-media/[A-Za-z0-9]{40}\.png$#', $logo['imagen_logo']);
        $this->assertFileExists(storage_path('app/'.$logo['imagen_logo']));
        $this->get('/'.$logo['imagen_logo'])->assertResponseOk();
        $this->assertEquals('image/png',$this->response->headers->get('Content-Type'));
    }

    public function test_actualizar_logo_no_depende_de_permisos_en_img_logos()
    {
        $nav = App\web\Navegacion::firstOrFail();
        $data = $this->navigationData();
        $data['altura_logo'] = 65;
        $this->call('PUT', '/navegacion/'.$nav->id, $data, array(), array('imagen_logo'=>$this->logoFile()));
        $logo = json_decode(App\web\Navegacion::find($nav->id)->logo, true);
        if (strpos($logo['imagen_logo'],'cms-media/') === 0) $this->temporaryFiles[] = storage_path('app/'.$logo['imagen_logo']);
        $this->assertResponseStatus(302);
        $this->assertRegExp('#^cms-media/[A-Za-z0-9]{40}\.png$#', $logo['imagen_logo']);
        $this->assertEquals(65,$logo['altura_logo']);
        $this->get('/navegacion/create?id=10')->assertResponseOk();
        $this->assertContains(asset($logo['imagen_logo']), $this->response->getContent());
        $this->get('/sitio-inicio-hotel')->assertResponseOk();
        $this->assertContains(asset($logo['imagen_logo']), $this->response->getContent());
    }

    public function test_logo_invalido_no_modifica_la_configuracion()
    {
        $nav = App\web\Navegacion::firstOrFail();
        $before = $nav->getAttributes();
        $this->call('PUT', '/navegacion/'.$nav->id, $this->navigationData(), array(), array('imagen_logo'=>$this->logoFile(false)));
        $this->assertResponseStatus(302);
        $this->assertSessionHasErrors('imagen_logo');
        $this->assertEquals($before,App\web\Navegacion::find($nav->id)->getAttributes());
    }

    public function test_segundo_color_vacio_se_guarda_null_y_muestra_fondo_solido()
    {
        $nav = App\web\Navegacion::firstOrFail();
        $data = $this->navigationData();
        $data['background'] = array('#123456', '');
        $this->put('/navegacion/'.$nav->id, $data)->assertResponseStatus(302);
        $this->assertSessionHas('flash_message');
        $background = json_decode(App\web\Navegacion::find($nav->id)->background, true);
        $this->assertSame(array('background_0'=>'#123456','background_1'=>null), $background);
        $this->get('/sitio-inicio-hotel')->assertResponseOk();
        $this->assertContains('.hotel-header{background:#123456;', $this->response->getContent());
        $this->get('/navegacion/create?id=10')->assertResponseOk();
        $document = new DOMDocument;
        @$document->loadHTML($this->response->getContent());
        $xpath = new DOMXPath($document);
        $this->assertEquals(1, $xpath->query('//input[@id="background2"][@disabled]')->length);
        $this->assertEquals(1, $xpath->query('//input[@data-color-input="background2"][@checked]')->length);
    }

    public function test_colores_null_permiten_fondo_transparente_y_texto_heredado()
    {
        $nav = App\web\Navegacion::firstOrFail();
        $data = $this->navigationData();
        $data['background'] = array(null, null);
        $data['color'] = null;
        $this->put('/navegacion/'.$nav->id, $data)->assertResponseStatus(302);
        $this->assertSessionHas('flash_message');
        $nav = App\web\Navegacion::find($nav->id);
        $this->assertNull($nav->color);
        $this->assertSame(array('background_0'=>null,'background_1'=>null), json_decode($nav->background,true));
        $this->get('/sitio-inicio-hotel')->assertResponseOk();
        $this->assertContains('.hotel-header{background:transparent;color:inherit}', $this->response->getContent());
        $this->get('/navegacion/create?id=10')->assertResponseOk();
        $this->assertContains('background-color: transparent', $this->response->getContent());
    }

    public function test_color_definido_invalido_se_rechaza()
    {
        $nav = App\web\Navegacion::firstOrFail();
        $data = $this->navigationData();
        $data['background'] = array('#123456', 'invalid');
        $this->put('/navegacion/'.$nav->id, $data)->assertResponseStatus(302);
        $this->assertSessionHasErrors('background.1');
        $this->assertSame($nav->background, App\web\Navegacion::find($nav->id)->background);
    }

    public function test_tamano_del_menu_se_guarda_y_aplica_en_vista_previa_y_sitio()
    {
        $nav = App\web\Navegacion::firstOrFail();
        $this->put('/navegacion/'.$nav->id, array_merge($this->navigationData(), array('menu_font_size'=>22)))->assertResponseStatus(302);
        $this->assertSessionHas('flash_message');
        $this->assertEquals(22, App\web\Navegacion::find($nav->id)->menu_font_size);
        $this->get('/navegacion/create?id=10')->assertResponseOk();
        $this->assertContains('font-size: 22px !important;', $this->response->getContent());
        $document = new DOMDocument;
        @$document->loadHTML($this->response->getContent());
        $xpath = new DOMXPath($document);
        $this->assertEquals(1, $xpath->query('//input[@name="menu_font_size"][@value="22"]')->length);
        $this->get('/sitio-habitaciones')->assertResponseOk();
        $this->assertContains('.hotel-header nav{font-size:22px}', $this->response->getContent());
    }

    public function test_tamano_vacio_restaura_predeterminado_y_omitirlo_conserva_valor()
    {
        $nav = App\web\Navegacion::firstOrFail();
        $nav->menu_font_size = 22;
        $nav->save();
        $this->put('/navegacion/'.$nav->id, $this->navigationData())->assertResponseStatus(302);
        $this->assertEquals(22, App\web\Navegacion::find($nav->id)->menu_font_size);
        $this->put('/navegacion/'.$nav->id, array_merge($this->navigationData(), array('menu_font_size'=>'')))->assertResponseStatus(302);
        $this->assertNull(App\web\Navegacion::find($nav->id)->menu_font_size);
        $this->get('/sitio-habitaciones')->assertResponseOk();
        $this->assertNotContains('.hotel-header nav{font-size:', $this->response->getContent());
    }

    public function test_tamano_invalido_no_modifica_la_navegacion()
    {
        $nav = App\web\Navegacion::firstOrFail();
        foreach (array(9, 49, 'grande', '18.5') as $value) {
            $this->put('/navegacion/'.$nav->id, array_merge($this->navigationData(), array('menu_font_size'=>$value)))->assertResponseStatus(302);
            $this->assertSessionHasErrors('menu_font_size');
            $this->assertEquals($nav->getAttributes(), App\web\Navegacion::find($nav->id)->getAttributes());
        }
    }
}
