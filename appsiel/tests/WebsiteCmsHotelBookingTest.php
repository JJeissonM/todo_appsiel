<?php

use App\PaginaWeb\HotelSite;
use App\PaginaWeb\PublicHotelReservation;
use App\PaginaWeb\Services\SectionCatalog;
use App\PaginaWeb\Services\PageService;
use App\PaginaWeb\Services\PublicHotelBookingService;
use App\PaginaWeb\Services\HotelWebsiteInstaller;
use App\Hotel\HotelReservation;
use App\Hotel\HotelRoom;
use App\web\Pagina;
use App\web\Seccion;
use Illuminate\Support\Facades\DB;

class WebsiteCmsHotelBookingTest extends TestCase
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

    private function site()
    {
        return HotelSite::where('is_active', 1)->firstOrFail();
    }

    private function input()
    {
        $room = HotelRoom::where('empresa_id', $this->site()->empresa_id)->where('is_active', 1)->orderBy('id')->firstOrFail();
        return array('arrival' => '2035-06-10', 'departure' => '2035-06-12', 'guests' => 1,
            'room_id' => $room->id, 'guest_name' => 'Prueba CMS transaccional', 'email' => 'cms-test@example.invalid',
            'phone' => '3000000000', 'notes' => 'Prueba con rollback');
    }

    public function test_catalogo_no_depende_del_nombre_y_respeta_desactivacion()
    {
        $section = Seccion::where('codigo', 'html')->firstOrFail();
        $section->nombre = 'Contenido editorial renombrado';
        $section->save();
        $catalog = new SectionCatalog;
        $this->assertInstanceOf('App\Http\Controllers\web\services\CustomHtmlComponent', $catalog->make($section, 1));
        $section->is_active = 0; $section->save();
        $this->assertFalse($catalog->make($section, 1));
        $this->assertFalse($catalog->available()->contains('id', $section->id));
    }

    public function test_exportacion_de_catalogo_respeta_busqueda_con_comillas()
    {
        $sql=Seccion::sqlString("' OR 1=1 -- ?");
        $this->assertEquals(array(),DB::select($sql));
        $this->assertContains('Nombre',Seccion::sqlString(''));
    }

    public function test_favicon_se_almacena_y_sirve_por_ruta_segura()
    {
        $page=Pagina::where('slug','sitio-nosotros')->firstOrFail();
        $temporary=tempnam(sys_get_temp_dir(),'cms-favicon-');
        file_put_contents($temporary,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j5ZkAAAAASUVORK5CYII='));
        $file=new Symfony\Component\HttpFoundation\File\UploadedFile($temporary,'imagen.php.png','image/png',null,null,true);
        try {
            (new PageService)->favicon($page,$file);
            $this->assertRegExp('#^cms-media/[A-Za-z0-9]{40}\\.png$#',$page->favicon);
            $this->get('/'.$page->favicon)->assertResponseOk();
            $this->assertSame('nosniff',$this->response->headers->get('X-Content-Type-Options'));
            $this->get('/cms-media/archivo.php')->assertResponseStatus(404);
        } finally {
            if ($page->favicon && is_file(storage_path('app/'.$page->favicon))) unlink(storage_path('app/'.$page->favicon));
            if (is_file($temporary)) unlink($temporary);
        }
    }

    public function test_codigo_de_componente_arbitrario_es_rechazado()
    {
        $section = Seccion::where('codigo', 'html')->firstOrFail();
        $section->codigo = 'App\\User';
        $this->setExpectedException('Illuminate\Validation\ValidationException');
        $section->save();
    }

    public function test_reordenar_y_eliminar_bloques_no_deja_contenido_huerfano()
    {
        $page=(new PageService)->save(array('titulo'=>'Prueba de bloques','descripcion'=>'Prueba','estado'=>'Activa','pagina_inicio'=>0));
        $service=new App\PaginaWeb\Services\WidgetService;
        $section=Seccion::where('codigo','html')->firstOrFail();
        $first=$service->add($page->id,$section);$second=$service->add($page->id,$section);
        $content=App\web\CustomHtml::create(array('widget_id'=>$first->id,'contenido'=>'Prueba','estilos'=>'','scripts'=>'','links'=>'','parametros'=>''));
        $service->move($second,1);
        $this->assertEquals($second->id,App\web\Widget::where('pagina_id',$page->id)->orderBy('orden')->first()->id);
        $this->assertTrue($service->delete($first));
        $this->assertNull(App\web\CustomHtml::find($content->id));
    }

    public function test_slug_unico_estable_y_portada_unica()
    {
        $service = new PageService;
        $data = array('titulo'=>'Auditoría CMS','descripcion'=>'Prueba','pagina_inicio'=>1,'estado'=>'Activa','template'=>'hotel');
        $first = $service->save($data);
        $second = $service->save($data);
        $this->assertNotEquals($first->slug, $second->slug);
        $slug = $second->slug;
        $second = $service->save(array_merge($data, array('titulo'=>'Título corregido')), $second);
        $this->assertSame($slug, $second->slug);
        $this->assertEquals(1, Pagina::where('pagina_inicio',1)->count());
    }

    public function test_administracion_y_crud_cms_exigen_login_incluso_con_solo_url_id_modelo()
    {
        $this->get('/pagina/administrar')->assertRedirectedTo('/login');
        $this->get('/paginas')->assertRedirectedTo('/login');
        $model = DB::table('sys_modelos')->where('name_space','App\\PaginaWeb\\HotelSite')->value('id');
        $this->post('/web', array('url_id_modelo'=>$model,'name'=>'Ataque'))->assertRedirectedTo('/login');
    }

    public function test_crud_interno_de_reservas_no_es_accesible_con_solo_el_id_del_cuerpo()
    {
        $model=DB::table('sys_modelos')->where('name_space','App\\Hotel\\HotelReservation')->value('id');
        $before=HotelReservation::count();
        $this->post('/web',array('url_id_modelo'=>$model,'empresa_id'=>1,'status'=>'ANULADA'))->assertRedirectedTo('/login');
        $this->assertEquals($before,HotelReservation::count());
    }

    public function test_usuario_sin_permiso_no_administra_cms()
    {
        $user = App\User::create(array('empresa_id'=>1,'name'=>'CMS sin permiso','email'=>str_random(12).'@example.invalid','password'=>bcrypt('test')));
        $this->actingAs($user)->get('/paginas')->assertResponseStatus(403);
    }

    private function admin()
    {
        $user = App\User::create(array('empresa_id'=>1,'name'=>'CMS administrador','email'=>str_random(12).'@example.invalid','password'=>bcrypt('test')));
        $user->assignRole('Administrador');
        return $user;
    }

    public function test_administrador_abre_catalogos_genericos_y_editor_de_bloques()
    {
        $this->actingAs($this->admin());
        foreach (array('App\\web\\Seccion','App\\PaginaWeb\\HotelSite','App\\PaginaWeb\\HotelBookingSection','App\\PaginaWeb\\PublicHotelReservation') as $namespace) {
            $id=DB::table('sys_modelos')->where('name_space',$namespace)->value('id');
            $this->get('/web?id=10&id_modelo='.$id)->assertResponseOk();
            if ($namespace !== 'App\\PaginaWeb\\PublicHotelReservation') $this->get('/web/create?id=10&id_modelo='.$id)->assertResponseOk();
        }
        $page=Pagina::where('slug','sitio-reservas')->firstOrFail();
        $this->get('/pagina/addSeccion/'.$page->id.'?id=10')->assertResponseOk();
        $this->assertContains('Reservas hoteleras Online',$this->response->getContent());
        $this->get('/pagina/administrar?id=10')->assertResponseOk();
    }

    public function test_reserva_por_http_completa_el_flujo_y_la_confirmacion_es_privada()
    {
        \Mail::shouldReceive('send')->once()->andReturn(null);
        \Mail::shouldReceive('failures')->once()->andReturn(array());
        $token=str_repeat('9',64);
        $site=$this->site();
        $before=HotelReservation::count();
        $this->withSession(array('hotel_booking_tokens'=>array($token=>array('site_id'=>$site->id,'expires'=>time()+60,'terms_hash'=>hash('sha256',$site->terms)))));
        $input=array_merge($this->input(),array('terms'=>1,'website'=>'','booking_token'=>$token));
        $this->post('/hotel-online/'.$site->booking_slug.'/reservar',$input)->assertResponseStatus(302);
        $this->assertEquals($before+1,HotelReservation::count());
        $booking=PublicHotelReservation::where('request_key',(new PublicHotelBookingService)->requestKey($token))->firstOrFail();
        $this->assertRegExp('/^[A-Z0-9]{5}$/', $booking->reference);
        $this->get('/hotel-online/'.$site->booking_slug.'/confirmacion/'.$booking->reference)->assertResponseOk();
        $this->assertContains('no-store',$this->response->headers->get('Cache-Control'));
        $this->assertContains('Tu reserva quedó registrada',$this->response->getContent());
        $this->assertContains($booking->reference, $this->response->getContent());
    }

    public function test_colision_de_referencia_reintenta_sin_duplicar_clientes_ni_reservas()
    {
        $service = $this->getMockBuilder(PublicHotelBookingService::class)->setMethods(array('generateReference'))->getMock();
        $service->expects($this->exactly(3))->method('generateReference')
            ->will($this->onConsecutiveCalls('ABCDE', 'ABCDE', 'FG234'));
        $clients = App\Ventas\Cliente::count();
        $reservations = HotelReservation::count();
        $first = $service->book($this->site(), $this->input(), str_repeat('1', 64));
        $input = array_merge($this->input(), array('arrival'=>'2035-07-10', 'departure'=>'2035-07-12'));
        $second = $service->book($this->site(), $input, str_repeat('2', 64));
        $this->assertSame('ABCDE', $first->reference);
        $this->assertSame('FG234', $second->reference);
        $this->assertEquals($clients + 2, App\Ventas\Cliente::count());
        $this->assertEquals($reservations + 2, HotelReservation::count());
        $this->assertContains('Reserva web FG234.', $second->reservation->notes);
        $repeated = $service->book($this->site(), $input, str_repeat('2', 64));
        $this->assertEquals($second->id, $repeated->id);
        $this->assertSame('FG234', $repeated->reference);
    }

    public function test_referencias_anteriores_siguen_abriendo_su_confirmacion()
    {
        $booking = (new PublicHotelBookingService)->book($this->site(), $this->input(), str_repeat('3', 64));
        $booking->reference = strtoupper(bin2hex(random_bytes(16)));
        $booking->save();
        $this->withSession(array('hotel_booking_receipt'=>array('site_id'=>$booking->site_id, 'reference'=>$booking->reference)));
        $this->get('/hotel-online/'.$this->site()->booking_slug.'/confirmacion/'.$booking->reference)->assertResponseOk();
        $this->assertContains($booking->reference, $this->response->getContent());
    }

    public function test_error_de_correo_conserva_reserva_y_puede_reintentarse_sin_duplicar_envio()
    {
        $booking=(new PublicHotelBookingService)->book($this->site(),$this->input(),str_repeat('8',64));
        $notification=new App\PaginaWeb\Services\BookingNotificationService;
        \Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('SMTP no disponible'));
        $this->assertFalse($notification->send($booking));
        $this->assertSame('ACTIVA',$booking->reservation->status);
        $this->assertSame('FAILED',PublicHotelReservation::find($booking->id)->notification_status);
        \Mail::shouldReceive('send')->once()->andReturn(null);
        \Mail::shouldReceive('failures')->once()->andReturn(array());
        $this->assertTrue($notification->send($booking));
        $this->assertTrue($notification->send($booking));
        $this->assertSame('SENT',PublicHotelReservation::find($booking->id)->notification_status);
    }

    public function test_datos_de_reserva_web_solo_se_consultan_por_su_empresa()
    {
        $booking=(new PublicHotelBookingService)->book($this->site(),$this->input(),str_repeat('7',64));
        $modelId=DB::table('sys_modelos')->where('name_space','App\\PaginaWeb\\PublicHotelReservation')->value('id');
        $admin=$this->admin();
        $this->actingAs($admin)->get('/web/'.$booking->id.'?id=10&id_modelo='.$modelId)->assertResponseOk();
        $this->get('/web/'.$booking->id.'/edit?id=10&id_modelo='.$modelId)->assertResponseStatus(405);
        $admin->empresa_id=999999;
        $this->actingAs($admin)->get('/web/'.$booking->id.'?id=10&id_modelo='.$modelId)->assertResponseStatus(403);
    }

    public function test_apagar_aplicacion_web_cierra_las_reservas_publicas()
    {
        DB::table('sys_aplicaciones')->where('app','pagina_web')->update(array('estado'=>'Inactivo'));
        $this->get('/sitio-reservas')->assertResponseStatus(404);
        $this->get('/hotel-online/'.$this->site()->booking_slug.'/disponibilidad?arrival=2035-06-10&departure=2035-06-12&guests=1')->assertResponseStatus(404);
    }

    public function test_cms_no_bloquea_rutas_de_otras_aplicaciones()
    {
        $user=$this->admin();
        // El guardia del CMS no exige su permiso a un usuario que consulta hotel.
        $this->actingAs($user)->get('/hotel/rooms')->assertResponseOk();
    }

    public function test_portada_publica_y_pagina_inactiva_o_inexistente()
    {
        $this->get('/')->assertResponseOk();
        $this->get('/sitio-reservas')->assertResponseOk();
        $this->get('/cms-pagina-inexistente')->assertResponseStatus(404);
        Pagina::where('slug','sitio-reservas')->update(array('estado'=>'Inactiva'));
        $this->get('/sitio-reservas')->assertResponseStatus(404);
        $this->get('/hotel-online/'.$this->site()->booking_slug.'/disponibilidad?arrival=2035-06-10&departure=2035-06-12&guests=1')->assertResponseStatus(404);
    }

    public function test_enlace_anterior_de_inicio_redirige_a_la_portada_publicada()
    {
        $this->get('/sitio-inicio')->assertResponseStatus(301);
        $this->assertRedirectedTo('/');
        $this->get('/')->assertResponseOk();
        $this->get('/sitio-inicio-hotel')->assertResponseOk();
    }

    public function test_enlace_anterior_no_redirige_si_no_hay_portada_publicada()
    {
        Pagina::where('pagina_inicio', 1)->update(array('estado'=>'Inactiva'));
        $this->get('/sitio-inicio')->assertResponseStatus(404);
    }

    public function test_pagina_existente_con_slug_inicio_conserva_contenido_y_estado()
    {
        $page = Pagina::where('slug', 'sitio-nosotros')->firstOrFail();
        $page->slug = 'sitio-inicio';
        $page->save();
        $this->get('/sitio-inicio')->assertResponseOk();
        $this->assertContains($page->titulo, $this->response->getContent());
        $page->estado = 'Inactiva';
        $page->save();
        $this->get('/sitio-inicio')->assertResponseStatus(404);
    }

    public function test_fechas_aplican_horarios_sin_agregar_noche_a_la_salida()
    {
        $site = $this->site();
        $site->check_in_time='15:00'; $site->check_out_time='12:00';
        $period = (new PublicHotelBookingService)->period($site,$this->input());
        $this->assertSame(array('2035-06-10 15:00:00','2035-06-12 12:00:00',2), $period);
    }

    public function test_no_permite_fechas_pasadas()
    {
        $this->setExpectedException('DomainException');
        (new PublicHotelBookingService)->period($this->site(),array('arrival'=>'2000-01-01','departure'=>'2000-01-02'));
    }

    public function test_reserva_web_es_idempotente_y_no_acepta_campos_internos()
    {
        $service = new PublicHotelBookingService;
        $input = array_merge($this->input(), array('empresa_id'=>999999,'status'=>'ANULADA','created_by'=>1,'cliente_id'=>1));
        $token = str_repeat('a',64);
        $before = HotelReservation::count();
        $booking = $service->book($this->site(),$input,$token);
        $repeated = $service->book($this->site(),$input,$token);
        $this->assertEquals($booking->id,$repeated->id);
        $this->assertEquals($before+1,HotelReservation::count());
        $this->assertEquals($this->site()->empresa_id,$booking->reservation->empresa_id);
        $this->assertSame('ACTIVA',$booking->reservation->status);
        $this->assertNull($booking->reservation->created_by);
        $this->assertNotEquals(1,$booking->reservation->cliente_id);
        $this->assertSame('hotel-online',$booking->reservation->cliente->tercero->creado_por);
        $this->assertNotEmpty($booking->accepted_terms);
    }

    public function test_segunda_reserva_solapada_se_rechaza_sin_crear_otro_cliente()
    {
        $service = new PublicHotelBookingService;
        $service->book($this->site(),$this->input(),str_repeat('b',64));
        $before = App\Ventas\Cliente::count();
        try {
            $service->book($this->site(),$this->input(),str_repeat('c',64));
            $this->fail('Debió rechazar la reserva duplicada.');
        } catch (DomainException $e) {
            $this->assertEquals($before,App\Ventas\Cliente::count());
            $this->assertContains('ocuparse',$e->getMessage());
        }
    }

    public function test_habitacion_ajena_o_capacidad_insuficiente_es_rechazada()
    {
        $input=$this->input(); $input['room_id']=999999;
        $this->setExpectedException('DomainException');
        (new PublicHotelBookingService)->book($this->site(),$input,str_repeat('d',64));
    }

    public function test_formulario_sin_token_valido_no_crea_reservas()
    {
        $before = HotelReservation::count();
        $input=array_merge($this->input(),array('terms'=>1,'website'=>'','booking_token'=>str_repeat('e',64)));
        $this->post('/hotel-online/'.$this->site()->booking_slug.'/reservar',$input)->assertResponseStatus(302);
        $this->assertEquals($before,HotelReservation::count());
        $this->assertSessionHasErrors('booking');
    }

    public function test_formulario_rechaza_sin_consentimiento_y_honeypot()
    {
        $input=array_merge($this->input(),array('terms'=>0,'website'=>'spam','booking_token'=>str_repeat('f',64)));
        $this->post('/hotel-online/'.$this->site()->booking_slug.'/reservar',$input)->assertResponseStatus(302);
        $this->assertSessionHasErrors(array('terms','website'));
    }

    public function test_confirmacion_no_puede_consultarse_sin_sesion_que_reservo()
    {
        $this->get('/hotel-online/'.$this->site()->booking_slug.'/confirmacion/'.str_repeat('A',32))->assertResponseStatus(404);
    }

    public function test_instalacion_no_omite_ni_reemplaza_paginas_de_otro_sitio()
    {
        Pagina::where('slug','sitio-reservas')->update(array('template'=>'legacy'));
        $this->setExpectedException('RuntimeException');
        (new HotelWebsiteInstaller)->install($this->site()->empresa_id);
    }

    public function test_instalacion_repetida_conserva_edicion_y_no_duplica_paginas()
    {
        $page=Pagina::where('slug','sitio-nosotros')->firstOrFail();
        $page->titulo='Nuestra historia editada';$page->save();
        $before=Pagina::count();
        (new HotelWebsiteInstaller)->install($this->site()->empresa_id);
        $this->assertEquals($before,Pagina::count());
        $this->assertSame('Nuestra historia editada',Pagina::find($page->id)->titulo);
    }
}
