<?php

use App\PaginaWeb\Services\HotelWebsiteInstaller;
use App\PaginaWeb\Services\WidgetService;
use App\PaginaWeb\Services\SectionCatalog;
use App\PaginaWeb\HotelSite;
use App\web\Pagina;
use App\web\Widget;
use App\web\Aboutus;
use App\web\Configuraciones;
use Illuminate\Support\Facades\DB;

class HotelWebsiteCmsSectionsTest extends TestCase
{
    private $backups = array();

    protected function setUp()
    {
        parent::setUp();
        DB::beginTransaction();
        $this->backups = glob(storage_path('app/cms-backups/before-cms-sections-*.json'));
    }

    protected function tearDown()
    {
        DB::rollBack();
        foreach (array_diff(glob(storage_path('app/cms-backups/before-cms-sections-*.json')), $this->backups) as $path) unlink($path);
        parent::tearDown();
    }

    private function installFresh()
    {
        foreach (Pagina::where('template','hotel')->get() as $page) {
            foreach ($page->widgets as $widget) (new WidgetService)->delete($widget);
            $page->delete();
        }
        return (new HotelWebsiteInstaller)->install(HotelSite::firstOrFail()->empresa_id);
    }

    private function admin()
    {
        $user = App\User::create(array('empresa_id'=>HotelSite::firstOrFail()->empresa_id,'name'=>'Prueba editor hotel', 'email'=>str_random(12).'@example.invalid','password'=>bcrypt('test')));
        $user->assignRole('Administrador');
        $this->actingAs($user);
    }

    public function test_instalacion_usa_secciones_nativas_y_editores_existentes()
    {
        $this->installFresh();
        $this->assertEquals(0, Widget::whereIn('pagina_id', Pagina::where('template','hotel')->lists('id')->all())->whereIn('seccion_id', App\web\Seccion::where('codigo','html')->lists('id')->all())->count());
        foreach (Pagina::where('template','hotel')->get() as $page) $this->get('/'.$page->slug)->assertResponseOk();
        $this->admin();
        foreach (Widget::with('seccion')->whereIn('pagina_id', Pagina::where('template','hotel')->lists('id')->all())->get() as $widget) {
            $this->get('/seccion/'.$widget->id.'?id=10');
            if ($this->response->getStatusCode() === 302) $this->get($this->response->headers->get('Location'));
            $this->assertResponseOk();
        }
        $this->get('/aboutus/create/'.Aboutus::firstOrFail()->widget_id.'?id=10')->assertResponseOk();
    }

    public function test_edicion_de_seccion_se_refleja_y_seeder_no_la_sobrescribe()
    {
        $site = $this->installFresh();
        $record = Aboutus::firstOrFail();
        $this->admin();
        $data = $record->getAttributes();
        unset($data['id'], $data['created_at'], $data['updated_at']);
        $data['titulo'] = 'Nuestra presentación editada';
        $data['variables_url'] = '?id=10';
        $this->put('/aboutus/updated/'.$record->id,$data)->assertResponseStatus(302);
        $before = Widget::count();
        (new HotelWebsiteInstaller)->install($site->empresa_id);
        $this->assertEquals($before,Widget::count());
        $this->get('/'.$record->widget->pagina->slug)->assertResponseOk();
        $this->assertContains('Nuestra presentación editada',html_entity_decode($this->response->getContent(), ENT_QUOTES, 'UTF-8'));
    }

    public function test_colores_se_guardan_sin_fuentes_y_se_aplican_a_pagina_y_comprobante()
    {
        $site = $this->installFresh();
        $this->admin();
        $config = Configuraciones::firstOrFail();
        $font = App\web\Fuente::create(array('font'=>'Fuente de prueba', 'path'=>'fonts/prueba'));
        $configured = App\web\Configuracionfuente::create(array('configuracion_id'=>$config->id,'fuente_id'=>$font->id));
        $this->put('/cofiguraciones/'.$config->id,array('color_primario'=>'#112233','color_segundario'=>'#445566','color_terciario'=>'#778899'))->assertResponseStatus(302);
        $this->assertNotNull(App\web\Configuracionfuente::find($configured->id));
        $this->get('/sitio-habitaciones')->assertResponseOk();
        foreach (array('--ink:#112233','--accent:#445566','--sand:#778899') as $color) $this->assertContains($color,$this->response->getContent());
        $this->put('/cofiguraciones/'.$config->id,array('color_primario'=>'invalid','color_segundario'=>'#445566','color_terciario'=>'#778899'))->assertResponseStatus(302);
        $this->assertSessionHasErrors('color_primario');
        $this->assertEquals('#112233',Configuraciones::find($config->id)->color_primario);
        $booking = (new App\PaginaWeb\Services\PublicHotelBookingService)->book($site, array(
            'arrival'=>'2040-06-10','departure'=>'2040-06-12','guests'=>1,
            'room_id'=>App\Hotel\HotelRoom::where('empresa_id',$site->empresa_id)->where('is_active',1)->firstOrFail()->id,
            'guest_name'=>'Prueba tema','email'=>'theme@example.invalid','phone'=>'3000000000'), str_repeat('4',64));
        $this->withSession(array('hotel_booking_receipt'=>array('site_id'=>$site->id,'reference'=>$booking->reference)));
        $this->get('/hotel-online/'.$site->booking_slug.'/confirmacion/'.$booking->reference)->assertResponseOk();
        $this->assertContains('--ink:#112233', $this->response->getContent());
    }

    public function test_conversion_respalda_html_conserva_reservas_y_no_duplica_secciones()
    {
        $site = $this->installFresh();
        $page = Pagina::where('slug','sitio-nosotros')->firstOrFail();
        foreach ($page->widgets as $widget) (new WidgetService)->delete($widget);
        $widget = (new WidgetService)->add($page->id, App\web\Seccion::where('codigo','html')->firstOrFail());
        App\web\CustomHtml::create(array('widget_id'=>$widget->id,'contenido'=>'Contenido anterior respaldado','estilos'=>'','scripts'=>'','links'=>'','parametros'=>''));
        $before = array(App\Hotel\HotelReservation::count(), App\PaginaWeb\PublicHotelReservation::count());
        ob_start();
        try { (new HotelWebsiteInstaller)->install($site->empresa_id, false, true); } finally { ob_end_clean(); }
        $paths = array_values(array_diff(glob(storage_path('app/cms-backups/before-cms-sections-*.json')), $this->backups));
        $this->assertCount(1, $paths);
        $this->assertContains('Contenido anterior respaldado', file_get_contents($paths[0]));
        $this->assertEquals($before, array(App\Hotel\HotelReservation::count(), App\PaginaWeb\PublicHotelReservation::count()));
        $this->assertEquals($page->id, Pagina::where('slug','sitio-nosotros')->value('id'));
        $this->assertNull(App\web\CustomHtml::where('widget_id',$widget->id)->first());
        $count = Widget::count();
        ob_start();
        try { (new HotelWebsiteInstaller)->install($site->empresa_id, false, true); } finally { ob_end_clean(); }
        $this->assertEquals($count, Widget::count());
        $this->get('/sitio-nosotros')->assertResponseOk();
    }

    public function test_editores_de_items_contacto_y_politicas_publican_los_cambios()
    {
        $this->installFresh();
        $this->admin();
        $item = App\web\Servicio::firstOrFail()->itemservicios()->firstOrFail();
        $this->put('/servicios/updated/item/'.$item->id, array('titulo'=>'Habitacion editada','descripcion'=>'Capacidad revisada',
            'disposicion'=>'ICONO','icono'=>'fa fa-bed','url'=>'/sitio-reservas','widget_id'=>$item->servicio->widget_id,'variables_url'=>'?id=10'))->assertResponseStatus(302);
        $this->get('/'.$item->servicio->widget->pagina->slug)->assertResponseOk();
        $this->assertContains('Capacidad revisada',$this->response->getContent());
        $contact = App\web\Contactenos::firstOrFail();
        $this->put('/contactenos/updated/'.$contact->id, array_merge($contact->getAttributes(),array('telefono'=>'3001234567','variables_url'=>'?id=10')))->assertResponseStatus(302);
        $this->get('/sitio-contacto')->assertResponseOk();
        $this->assertContains('3001234567',$this->response->getContent());
        $question = App\web\Preguntasfrecuentes::firstOrFail()->itempreguntas()->firstOrFail();
        $this->post('/preguntas/modificar/pregunta',array('itempregunta_id'=>$question->id,'pregunta'=>'Politica editada',
            'respuesta'=>'Condiciones actualizadas','widget_id'=>App\web\Preguntasfrecuentes::find($question->pregunta_id)->widget_id,'variables_url'=>'?id=10'))->assertResponseStatus(302);
        $this->get('/sitio-politicas-de-reserva')->assertResponseOk();
        $this->assertContains('Condiciones actualizadas',$this->response->getContent());
    }

    public function test_instalador_conserva_personalizacion_de_campos_del_cms()
    {
        $site = $this->installFresh();
        $field = DB::table('sys_campos')->where('descripcion','Vista previa de sección CMS')->where('name','preview')->first();
        DB::table('sys_campos')->where('id',$field->id)->update(array('tipo'=>'imagen','atributos'=>'{"class":"custom-preview"}'));
        (new HotelWebsiteInstaller)->install($site->empresa_id);
        $field = DB::table('sys_campos')->where('id',$field->id)->first();
        $this->assertSame('imagen',$field->tipo);
        $this->assertSame('{"class":"custom-preview"}',$field->atributos);
    }

    public function test_presentacion_legacy_conserva_su_componente_original()
    {
        $this->installFresh();
        $widget = Aboutus::firstOrFail()->widget;
        $widget->pagina->update(array('template'=>'legacy'));
        $this->assertInstanceOf('App\Http\Controllers\web\services\AboutComponent',(new SectionCatalog)->make($widget->seccion,$widget->id));
    }
}
