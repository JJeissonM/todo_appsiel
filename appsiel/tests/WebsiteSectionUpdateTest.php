<?php

use App\web\Seccion;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;

class WebsiteSectionUpdateTest extends TestCase
{
    private $section;
    private $modelId;
    private $files = array();

    protected function setUp()
    {
        parent::setUp();
        DB::beginTransaction();
        $user = App\User::create(array('empresa_id'=>1, 'name'=>'Prueba secciones', 'email'=>str_random(12).'@example.invalid', 'password'=>bcrypt('test')));
        $user->assignRole('Administrador');
        $this->actingAs($user);
        $this->section = Seccion::where('codigo', 'slider')->firstOrFail();
        $this->modelId = DB::table('sys_modelos')->where('name_space', 'App\\web\\Seccion')->value('id');
    }

    protected function tearDown()
    {
        DB::rollBack();
        foreach ($this->files as $file) if (is_file($file)) unlink($file);
        parent::tearDown();
    }

    private function submit(array $changes = array(), array $files = array())
    {
        $data = array_only($this->section->getAttributes(), array('nombre','descripcion','codigo','tipo','is_active','orden'));
        $data = array_merge($data, array('url_id'=>10, 'url_id_modelo'=>$this->modelId, 'url_id_transaccion'=>''), $changes);
        $this->call('PUT', '/web/'.$this->section->id.'?id=10&id_modelo='.$this->modelId, $data, array(), $files,
            array('HTTP_REFERER'=>'http://localhost/web/'.$this->section->id.'/edit?id=10&id_modelo='.$this->modelId));
    }

    public function test_actualizar_sin_imagen_conserva_vista_previa()
    {
        $this->submit(array('nombre'=>'Slider actualizado'));
        $this->assertResponseStatus(302);
        $record = Seccion::findOrFail($this->section->id);
        $this->assertEquals('Slider actualizado', $record->nombre);
        $this->assertEquals($this->section->preview, $record->preview);
    }

    public function test_orden_invalido_regresa_al_formulario_con_error_sin_guardar()
    {
        $this->submit(array('orden'=>-1, 'nombre'=>'No guardar'));
        $this->assertResponseStatus(302);
        $this->assertSessionHasErrors('orden');
        $this->assertEquals($this->section->nombre, Seccion::findOrFail($this->section->id)->nombre);
        $this->assertEquals('No guardar', session()->getOldInput('nombre'));
    }

    public function test_actualizar_seccion_sin_vista_previa_opcional()
    {
        DB::table('pw_seccion')->where('id', $this->section->id)->update(array('preview'=>null));
        $this->submit(array('nombre'=>'Sin vista previa'));
        $this->assertResponseStatus(302);
        $record = Seccion::findOrFail($this->section->id);
        $this->assertEquals('Sin vista previa', $record->nombre);
        $this->assertEmpty($record->preview);
    }

    public function test_componente_duplicado_muestra_error_de_validacion()
    {
        $code = Seccion::where('id', '<>', $this->section->id)->value('codigo');
        $this->submit(array('codigo'=>$code));
        $this->assertResponseStatus(302);
        $this->assertSessionHasErrors('codigo');
        $this->assertEquals($this->section->codigo, Seccion::findOrFail($this->section->id)->codigo);
    }

    public function test_imagen_subida_se_guarda_y_se_muestra_en_el_formulario()
    {
        $temp = tempnam(sys_get_temp_dir(), 'cms-preview-');
        $this->files[] = $temp;
        file_put_contents($temp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8ioAAAAASUVORK5CYII='));
        $this->submit(array('nombre'=>'Con nueva imagen'), array('preview'=>new UploadedFile($temp, 'vista.png', 'image/png', null, null, true)));
        $record = Seccion::findOrFail($this->section->id);
        if (strpos($record->preview, 'cms-media/') === 0) $this->files[] = storage_path('app/'.$record->preview);
        $this->assertResponseStatus(302);
        $this->assertRegExp('#^cms-media/[A-Za-z0-9]{40}\.png$#', $record->preview);
        $this->assertFileExists(storage_path('app/'.$record->preview));
        $this->assertEquals('Con nueva imagen', $record->nombre);
        $this->get('/'.$record->preview)->assertResponseOk();
        $this->get('/web/'.$record->id.'/edit?id=10&id_modelo='.$this->modelId)->assertResponseOk();
        $this->assertContains(asset($record->preview), $this->response->getContent());
        $this->get('/web/'.$record->id.'?id=10&id_modelo='.$this->modelId)->assertResponseOk();
        $this->assertContains(asset($record->preview), $this->response->getContent());
    }

    public function test_archivo_invalido_no_modifica_la_seccion()
    {
        $temp = tempnam(sys_get_temp_dir(), 'cms-invalid-');
        $this->files[] = $temp;
        file_put_contents($temp, '<?php echo "invalid";');
        $this->submit(array('nombre'=>'No guardar'), array('preview'=>new UploadedFile($temp, 'preview.php', 'text/plain', null, null, true)));
        $this->assertResponseStatus(302);
        $this->assertSessionHasErrors('preview');
        $this->assertEquals($this->section->nombre, Seccion::findOrFail($this->section->id)->nombre);
        $this->assertEquals($this->section->preview, Seccion::findOrFail($this->section->id)->preview);
    }
}
