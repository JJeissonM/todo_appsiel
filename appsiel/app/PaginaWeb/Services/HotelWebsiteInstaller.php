<?php

namespace App\PaginaWeb\Services;

use App\Core\Empresa;
use App\Hotel\HotelRoom;
use App\PaginaWeb\HotelSite;
use App\PaginaWeb\HotelBookingSection;
use App\web\Pagina;
use App\web\Seccion;
use App\web\Widget;
use App\web\Aboutus;
use App\web\Servicio;
use App\web\Itemservicio;
use App\web\Contactenos;
use App\web\Preguntasfrecuentes;
use App\web\Itempregunta;
use App\web\Configuraciones;
use App\web\Navegacion;
use App\web\Menunavegacion;
use App\web\Footer;
use App\web\CategoriaFooter;
use App\web\EnlaceFooter;
use Illuminate\Support\Facades\DB;

class HotelWebsiteInstaller
{
    public function install($empresaId, $reset = false, $upgradeCms = false)
    {
        $company = Empresa::findOrFail($empresaId);
        if (!HotelRoom::where('empresa_id', $company->id)->exists()) throw new \RuntimeException('La empresa no tiene habitaciones hoteleras.');
        app(CmsInstallationService::class)->install();
        return DB::transaction(function () use ($company, $reset, $upgradeCms) {
            if ($reset) $this->resetLocalContent();
            $site = HotelSite::where('empresa_id', $company->id)->first();
            if (!$site) $site = HotelSite::create(array(
                'empresa_id' => $company->id, 'name' => $company->descripcion,
                'booking_slug' => str_slug($company->descripcion) ?: 'hotel-' . $company->id,
                'check_in_time' => '15:00', 'check_out_time' => '12:00', 'max_nights' => 30, 'is_active' => 1,
                'terms' => 'La reserva se registra sin cobro en línea. La tarifa y las condiciones comerciales se coordinan directamente con el hotel antes de la llegada. Para modificar o cancelar, comunícate con recepción e indica tu referencia. Al llegar debes presentar el documento de identidad de los huéspedes. Autorizas al hotel a utilizar los datos suministrados para gestionar y atender esta reserva.',
            ));
            $definitions = $this->pages($company);
            if ($upgradeCms && !$reset) $this->backupContent('before-cms-sections');
            foreach ($definitions as $slug => $definition) {
                $existingPage = Pagina::where('slug', $slug)->first();
                if ($existingPage && $existingPage->template !== 'hotel') throw new \RuntimeException('La ruta ' . $slug . ' ya pertenece a otra página. Cambie esa ruta antes de instalar el sitio hotelero.');
                if ($existingPage) {
                    if (!$upgradeCms) continue;
                    $oldWidgets = $existingPage->widgets()->whereIn('seccion_id', Seccion::where('codigo', 'html')->lists('id')->all())->get();
                    if (!count($oldWidgets)) continue;
                    // Una página que ya combina secciones es una composición del gestor.
                    // La conversión automática solo reemplaza páginas enteramente HTML.
                    $legacyCodes = Seccion::whereIn('codigo', array('html','navigation','footer'))->lists('id')->all();
                    if ($existingPage->widgets()->whereNotIn('seccion_id', $legacyCodes)->exists()) continue;
                    foreach ($oldWidgets as $oldWidget) app(WidgetService::class)->delete($oldWidget);
                    $page = $existingPage;
                } else {
                    $page = new Pagina(array('titulo' => $definition[0], 'descripcion' => $company->descripcion,
                        'meta_description' => $definition[1], 'meta_keywords' => 'hotel, reservas, ' . $company->descripcion,
                        'pagina_inicio' => $slug === 'sitio-inicio-hotel' ? 1 : 0, 'estado' => 'Activa', 'template' => 'hotel'));
                    $page->slug = $slug;
                    if ($page->pagina_inicio) Pagina::where('pagina_inicio', 1)->update(array('pagina_inicio' => 0));
                    $page->save();
                }
                foreach ($definition[2] as $block) $this->createBlock($page, $block, $site);
            }
            $this->installGlobals($company, $definitions);
            return $site;
        });
    }

    private function createBlock($page, array $block, $site)
    {
        $section = Seccion::where('codigo', $block[0])->firstOrFail();
        $widget = app(WidgetService::class)->add($page->id, $section);
        $data = array_merge(array('widget_id'=>$widget->id), $block[1]);
        switch ($block[0]) {
            case 'about':
                Aboutus::create(array_merge(array('imagen'=>'', 'disposicion'=>'DEFAULT', 'mostrar_leermas'=>'NO',
                    'mision_icono'=>'', 'vision_icono'=>'', 'valor_icono'=>'', 'resenia_icono'=>'',
                    'tipo_fondo'=>'COLOR', 'fondo'=>'', 'configuracionfuente_id'=>null), $data));
                break;
            case 'services':
                $service = Servicio::create(array_merge(array('disposicion'=>'ICONO','tipo_fondo'=>'COLOR','fondo'=>'','configuracionfuente_id'=>null), $data));
                foreach ($block[2] as $item) Itemservicio::create(array_merge(array('servicio_id'=>$service->id,'icono'=>'fa fa-check','url'=>''), $item));
                break;
            case 'contact': Contactenos::create($data); break;
            case 'faq':
                $faq = Preguntasfrecuentes::create(array_merge(array('imagen_fondo'=>'','color1'=>'#173c36','color2'=>'#a76b3f',
                    'tipo_fondo'=>'COLOR','fondo'=>'','configuracionfuente_id'=>null), $data));
                foreach ($block[2] as $item) Itempregunta::create(array_merge(array('pregunta_id'=>$faq->id), $item));
                break;
            case 'hotel_booking':
                HotelBookingSection::create(array_merge($data, array('site_id'=>$site->id)));
                break;
        }
    }

    private function pages($company)
    {
        $rooms = array();
        $groups = HotelRoom::where('empresa_id', $company->id)->where('is_active', 1)
            ->select('room_type','capacity')->groupBy('room_type','capacity')->orderBy('capacity')->get();
        foreach ($groups as $group) $rooms[] = array('titulo'=>'Habitación ' . mb_strtolower($group->room_type),
            'descripcion'=>'Capacidad de hasta ' . (int)$group->capacity . ' huéspedes. Consulta disponibilidad para tus fechas.', 'url'=>'/sitio-reservas');
        $roomBlock = array('services', array('titulo'=>'Habitaciones para tu estadía', 'descripcion'=>'Elige según la cantidad de huéspedes.'), $rooms);
        $services = array('services', array('titulo'=>'Tu visita, más sencilla', 'descripcion'=>'Organiza tu estadía directamente con el hotel.'), array(
            array('titulo'=>'Alojamiento', 'descripcion'=>'Opciones de habitación para distintas cantidades de huéspedes.', 'url'=>'/sitio-habitaciones'),
            array('titulo'=>'Reserva directa', 'descripcion'=>'Consulta fechas y registra tu reserva sin cobros en línea.', 'url'=>'/sitio-reservas'),
            array('titulo'=>'Atención del hotel', 'descripcion'=>'Coordina tus necesidades y condiciones de alojamiento con recepción.', 'url'=>'/sitio-contacto'),
        ));
        $cta = array('services', array('titulo'=>'Planea tu próxima visita', 'descripcion'=>'Reserva directamente, sin pagos en línea.'), array(
            array('titulo'=>'Consulta disponibilidad', 'descripcion'=>'Elige tus fechas y encuentra una habitación para tu viaje.', 'url'=>'/sitio-reservas'),
        ));
        return array(
            'sitio-inicio-hotel'=>array('Inicio', 'Conoce ' . $company->descripcion . ' y reserva directamente.', array(
                array('about', array('titulo'=>'Bienvenido a ' . $company->descripcion, 'descripcion'=>'Un lugar para descansar y disfrutar tu próxima estadía.',
                    'resenia'=>'Conoce nuestras opciones de alojamiento y reserva directamente desde este sitio.')), $roomBlock, $services, $cta)),
            'sitio-habitaciones'=>array('Habitaciones', 'Tipos de habitación y capacidades del hotel.', array($roomBlock, $cta)),
            'sitio-servicios'=>array('Servicios', 'Organiza tu alojamiento con el hotel.', array($services, $cta)),
            'sitio-nosotros'=>array('Nosotros', 'Conoce ' . $company->descripcion . '.', array(
                array('about', array('titulo'=>$company->descripcion, 'descripcion'=>'Bienvenido a tu próxima estadía.',
                    'resenia'=>'Nos alegra acompañarte en la preparación de tu visita. Consulta nuestras opciones de alojamiento y comunícate con recepción para organizar los detalles.')), $cta)),
            'sitio-contacto'=>array('Contacto', 'Dirección y medios de contacto del hotel.', array(
                array('contact', array('empresa'=>$company->descripcion, 'telefono'=>(string)$company->telefono1,
                    'correo'=>(string)$company->email, 'direccion'=>(string)$company->direccion1, 'ciudad'=>'')), $cta)),
            'sitio-reservas'=>array('Reservas', 'Consulta disponibilidad y reserva sin pagos en línea.', array(
                array('hotel_booking', array('title'=>'Tu próxima estadía empieza aquí',
                    'introduction'=>'Elige tus fechas, consulta habitaciones disponibles y reserva directamente. Sin pagos en línea.')))),
            'sitio-politicas-de-reserva'=>array('Políticas de reserva', 'Condiciones para gestionar reservas en el hotel.', array(
                array('faq', array('titulo'=>'Políticas de reserva', 'descripcion'=>'Información para planear tu estadía.'), array(
                    array('pregunta'=>'¿Cómo se registra y paga la reserva?', 'respuesta'=>'El formulario registra una reserva sin cobros en línea. Coordina la tarifa y las condiciones comerciales directamente con el hotel antes de tu llegada.'),
                    array('pregunta'=>'¿Cómo modificar o cancelar?', 'respuesta'=>'Comunícate con recepción e indica la referencia de tu reserva para solicitar cambios o cancelación.'),
                    array('pregunta'=>'¿Qué documentos debo presentar?', 'respuesta'=>'Presenta el documento de identidad de los huéspedes al llegar para completar el registro de alojamiento.'),
                    array('pregunta'=>'¿Cómo se usan mis datos?', 'respuesta'=>'El hotel utiliza los datos de contacto para gestionar la reserva. Para actualizarlos, comunícate con recepción.'),
                )))),
        );
    }

    private function installGlobals($company, array $pages)
    {
        $configuration = Configuraciones::first();
        if (!$configuration) $configuration = Configuraciones::create(array('color_primario'=>'#173c36','color_segundario'=>'#a76b3f','color_terciario'=>'#eee7d9'));
        $navigation = Navegacion::first();
        if (!$navigation) $navigation = Navegacion::create(array('widget_id'=>null, 'color'=>'#173c36', 'fixed'=>0, 'alpha'=>10,
            'disposicion'=>'', 'configuracionfuente_id'=>null, 'background'=>json_encode(array('background_0'=>'#faf8f2','background_1'=>'#faf8f2')),
            'logo'=>json_encode(array('imagen_logo'=>'','altura_logo'=>50,'anchura_logo'=>80))));
        if (!$navigation->menus()->exists()) {
            $order = 1;
            foreach ($pages as $slug=>$definition) {
                if ($slug === 'sitio-politicas-de-reserva') continue;
                Menunavegacion::create(array('navegacion_id'=>$navigation->id, 'parent_id'=>0, 'titulo'=>$definition[0],
                    'descripcion'=>$definition[1], 'orden'=>$order++, 'icono'=>'', 'estado'=>'ACTIVO', 'enlace'=>'/' . $slug));
            }
        }
        if (!Footer::exists()) {
            $footer = Footer::create(array('ubicacion'=>e($company->direccion1), 'copyright'=>'Gestionado con Appsiel',
                'texto'=>$company->descripcion, 'background'=>$configuration->color_primario, 'background2'=>$configuration->color_primario,
                'color'=>'#ffffff','ondas'=>'NO','animacion'=>'','configuracionfuente_id'=>null));
            $category = CategoriaFooter::create(array('footer_id'=>$footer->id,'texto'=>'Información'));
            foreach (array('sitio-contacto'=>'Contacto','sitio-politicas-de-reserva'=>'Políticas de reserva','sitio-reservas'=>'Reservar') as $slug=>$title) {
                EnlaceFooter::create(array('categoria_id'=>$category->id,'texto'=>$title,'enlace'=>'/'.$slug,'icono'=>''));
            }
        }
    }

    private function backupContent($label)
    {
        $backup = array();
        foreach (DB::select("SHOW TABLES LIKE 'pw_%'") as $row) {
            $table = array_values((array)$row)[0];
            if (strpos($table, 'pw_') === 0) $backup[$table] = DB::table($table)->get();
        }
        $directory = storage_path('app/cms-backups');
        if (!is_dir($directory)) mkdir($directory, 0700, true);
        if (file_put_contents($directory . '/.htaccess', "Require all denied\n") === false) throw new \RuntimeException('No fue posible proteger el respaldo.');
        $path = $directory . '/' . $label . '-' . date('Ymd-His') . '-' . str_random(6) . '.json';
        $json = json_encode(array('database'=>DB::connection()->getDatabaseName(),'tables'=>$backup), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false || file_put_contents($path, $json, LOCK_EX) === false) throw new \RuntimeException('No fue posible respaldar el contenido web.');
        chmod($path, 0600);
        if (app()->runningInConsole()) echo 'Respaldo CMS: ' . $path . PHP_EOL;
    }

    private function resetLocalContent()
    {
        if (!app()->environment('local') || DB::connection()->getDatabaseName() !== 'casaverona') {
            throw new \RuntimeException('El reinicio de contenido solo está permitido en la BD local casaverona.');
        }
        // Conserva catálogos y trazabilidad operativa, incluso al reinstalar.
        $preserve = array('pw_seccion','pw_fuentes','pw_icons','pw_hotel_sites','pw_hotel_bookings','pw_pedidowebs');
        $tables = array();
        $backup = array();
        foreach (DB::select("SHOW TABLES LIKE 'pw_%'") as $row) {
            $table = array_values((array)$row)[0];
            if (strpos($table, 'pw_') !== 0) continue;
            $backup[$table] = DB::table($table)->get();
            if (!in_array($table, $preserve)) $tables[] = $table;
        }
        $directory = storage_path('app/cms-backups');
        if (!is_dir($directory)) mkdir($directory, 0700, true);
        if (file_put_contents($directory . '/.htaccess', "Require all denied\n") === false) throw new \RuntimeException('No fue posible proteger el respaldo web.');
        $path = $directory . '/casaverona-before-hotel-' . date('Ymd-His') . '-' . str_random(6) . '.json';
        $json = json_encode(array('database' => 'casaverona', 'tables' => $backup), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false || file_put_contents($path, $json, LOCK_EX) === false) throw new \RuntimeException('No fue posible respaldar el contenido web.');
        chmod($path, 0600);
        $edges = DB::select('SELECT TABLE_NAME child_table, REFERENCED_TABLE_NAME parent_table FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');
        DB::transaction(function () use ($tables, $edges) {
            // Orden topológico: elimina hijos antes que padres sin desactivar FKs.
            while ($tables) {
                $progress = false;
                foreach ($tables as $index => $table) {
                    $hasChild = false;
                    foreach ($edges as $edge) if ($edge->parent_table === $table && in_array($edge->child_table, $tables)) $hasChild = true;
                    if ($hasChild) continue;
                    DB::table($table)->delete();
                    unset($tables[$index]);
                    $progress = true;
                }
                if (!$progress) throw new \RuntimeException('Dependencias circulares en las tablas web; no se eliminó el contenido.');
            }
        });
        if (app()->runningInConsole()) echo 'Respaldo CMS: ' . $path . PHP_EOL;
    }
}
