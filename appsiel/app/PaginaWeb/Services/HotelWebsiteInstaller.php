<?php

namespace App\PaginaWeb\Services;

use App\Core\Empresa;
use App\Hotel\HotelRoom;
use App\PaginaWeb\HotelSite;
use App\PaginaWeb\HotelBookingSection;
use App\web\Pagina;
use App\web\Seccion;
use App\web\Widget;
use App\web\CustomHtml;
use Illuminate\Support\Facades\DB;

class HotelWebsiteInstaller
{
    public function install($empresaId, $reset = false)
    {
        $company = Empresa::findOrFail($empresaId);
        if (!HotelRoom::where('empresa_id', $company->id)->exists()) throw new \RuntimeException('La empresa no tiene habitaciones hoteleras.');
        app(CmsInstallationService::class)->install();
        return DB::transaction(function () use ($company, $reset) {
            if ($reset) $this->resetLocalContent();
            $site = HotelSite::where('empresa_id', $company->id)->first();
            if (!$site) $site = HotelSite::create(array(
                'empresa_id' => $company->id, 'name' => $company->descripcion,
                'booking_slug' => str_slug($company->descripcion) ?: 'hotel-' . $company->id,
                'check_in_time' => '15:00', 'check_out_time' => '12:00', 'max_nights' => 30, 'is_active' => 1,
                'terms' => 'La reserva se registra sin cobro en línea. La tarifa y las condiciones comerciales se coordinan directamente con el hotel antes de la llegada. Para modificar o cancelar, comunícate con recepción e indica tu referencia. Al llegar debes presentar el documento de identidad de los huéspedes. Autorizas al hotel a utilizar los datos suministrados para gestionar y atender esta reserva.',
            ));
            foreach ($this->pages($company) as $slug => $definition) {
                $existingPage = Pagina::where('slug', $slug)->first();
                if ($existingPage && $existingPage->template !== 'hotel') throw new \RuntimeException('La ruta ' . $slug . ' ya pertenece a otra página. Cambie esa ruta antes de instalar el sitio hotelero.');
                if ($existingPage) continue; // No sobreescribir la edición del gestor.
                $page = new Pagina(array('titulo' => $definition[0], 'descripcion' => $company->descripcion,
                    'meta_description' => $definition[1], 'meta_keywords' => 'hotel, reservas, ' . $company->descripcion,
                    'pagina_inicio' => $slug === 'sitio-inicio-hotel' ? 1 : 0, 'estado' => 'Activa', 'template' => 'hotel'));
                $page->slug = $slug;
                if ($page->pagina_inicio) Pagina::where('pagina_inicio', 1)->update(array('pagina_inicio' => 0));
                $page->save();
                if ($definition[2] === null) {
                    $widget = $this->widget($page, 'hotel_booking');
                    HotelBookingSection::create(array('widget_id' => $widget->id, 'site_id' => $site->id,
                        'title' => 'Tu próxima estadía empieza aquí',
                        'introduction' => 'Elige tus fechas, consulta habitaciones disponibles y reserva directamente. Sin pagos en línea.'));
                } else {
                    $widget = $this->widget($page, 'html');
                    CustomHtml::create(array('widget_id' => $widget->id, 'contenido' => $definition[2], 'estilos' => '', 'scripts' => '', 'links' => '', 'parametros' => ''));
                }
            }
            return $site;
        });
    }

    private function widget($page, $code)
    {
        return Widget::create(array('pagina_id' => $page->id, 'seccion_id' => Seccion::where('codigo', $code)->value('id'), 'orden' => 1, 'estado' => 'ACTIVO'));
    }

    private function pages($company)
    {
        $name = e($company->descripcion);
        $booking = e(url('sitio-reservas'));
        $roomsUrl = e(url('sitio-habitaciones'));
        $contact = e(url('sitio-contacto'));
        $roomGroups = HotelRoom::where('empresa_id', $company->id)->where('is_active', 1)
            ->select('room_type','capacity', DB::raw('COUNT(*) AS total'))->groupBy('room_type','capacity')->orderBy('capacity')->get();
        $cards = '';
        foreach ($roomGroups as $index => $group) $cards .= '<article class="hotel-card"><span class="card-index">' . sprintf('%02d', $index + 1) . '</span><h3>Habitación ' . e(mb_strtolower($group->room_type)) . '</h3><p>Capacidad de hasta ' . (int)$group->capacity . ' huéspedes.</p><small>Consulta disponibilidad para tus fechas.</small></article>';
        $cta = '<div class="hotel-banner"><h2>Haz espacio para tu próxima pausa.</h2><p>Consulta las fechas disponibles y reserva directamente con nosotros.</p><a class="hotel-button" href="' . $booking . '">Reservar mi estadía</a></div>';
        $phone = preg_replace('/[^0-9+]/', '', $company->telefono1);
        $email = filter_var($company->email, FILTER_VALIDATE_EMAIL) ? $company->email : '';
        $contactHtml = '<address class="contact-list"><p><strong>Dirección</strong><br>' . e($company->direccion1) . '</p>';
        if ($phone) $contactHtml .= '<p><strong>Teléfono</strong><br><a href="tel:' . e($phone) . '">' . e($company->telefono1) . '</a></p>';
        if ($email) $contactHtml .= '<p><strong>Correo</strong><br><a href="mailto:' . e($email) . '">' . e($email) . '</a></p>';
        $contactHtml .= '</address>';
        return array(
            'sitio-inicio-hotel' => array('Inicio', 'Conoce ' . $company->descripcion . ' y reserva tu estadía directamente, sin pagos en línea.',
                '<section class="hotel-section hotel-hero"><div class="hero-copy"><span class="eyebrow">BIENVENIDO A ' . $name . '</span><h1>Un lugar para<br>bajar el ritmo.</h1><p>Encuentra la habitación para tu próxima visita y organiza tu estadía directamente con nosotros.</p><div class="hero-actions"><a class="hotel-button" href="' . $booking . '">Reserva tu estadía ↗</a><a class="text-link" href="' . $roomsUrl . '">Explorar habitaciones</a></div></div><div class="hero-art" aria-hidden="true"><span>DESCANSA · CONECTA · DISFRUTA</span><strong>Siéntete<br>bienvenido.</strong></div></section><div class="hotel-strip"><span>Reserva directa</span><span>Opciones para tu estadía</span><span>Sin cobros en línea</span></div><section class="hotel-section"><div class="section-heading"><span class="eyebrow">TU ESPACIO</span><h2>Una habitación<br>para cada viaje.</h2><p>Conoce las opciones del hotel y elige según la cantidad de huéspedes.</p></div><div class="hotel-grid">' . $cards . '</div></section><section class="hotel-section">' . $cta . '</section>'),
            'sitio-habitaciones' => array('Habitaciones', 'Explora los tipos de habitación y capacidades de ' . $company->descripcion . '.',
                '<section class="hotel-section"><div class="section-heading"><span class="eyebrow">DESCANSA A TU RITMO</span><h1>Encuentra tu espacio.</h1><p>Estas son las opciones de alojamiento del hotel. La disponibilidad depende de tus fechas.</p></div><div class="hotel-grid">' . $cards . '</div></section><section class="hotel-section">' . $cta . '</section>'),
            'sitio-servicios' => array('Servicios', 'Organiza tu alojamiento y comunícate directamente con ' . $company->descripcion . '.',
                '<section class="hotel-section"><div class="section-heading"><span class="eyebrow">PLANEAMOS CONTIGO</span><h1>Tu visita, más sencilla.</h1></div><div class="hotel-grid"><article class="hotel-card"><span class="card-index">01</span><h3>Alojamiento</h3><p>Opciones de habitación para distintas cantidades de huéspedes.</p></article><article class="hotel-card"><span class="card-index">02</span><h3>Reserva directa</h3><p>Consulta fechas y registra tu reserva desde este sitio.</p></article><article class="hotel-card"><span class="card-index">03</span><h3>Contacto con el hotel</h3><p>Coordina con recepción tus necesidades y las condiciones de tu estadía.</p><a href="' . $contact . '">Comunícate con nosotros</a></article></div></section>'),
            'sitio-nosotros' => array('Nosotros', 'Conoce ' . $company->descripcion . ' y planea tu próxima visita.',
                '<section class="hotel-section policy"><span class="eyebrow">' . $name . '</span><h1>Bienvenido a tu próxima estadía.</h1><p>Nos alegra acompañarte en la preparación de tu visita. En este sitio puedes conocer nuestras opciones de alojamiento, consultar fechas y reservar directamente.</p><p>Para consultas especiales, nuestro equipo puede ayudarte a organizar los detalles.</p><a class="hotel-button" href="' . $contact . '">Hablemos de tu visita</a></section>'),
            'sitio-contacto' => array('Contacto', 'Dirección y medios de contacto de ' . $company->descripcion . '.',
                '<section class="hotel-section policy"><span class="eyebrow">HABLEMOS</span><h1>Estamos en contacto.</h1><p>Escríbenos para consultar tarifas, coordinar tu llegada o modificar una reserva.</p>' . $contactHtml . '<p>Si ya reservaste, ten a mano tu referencia.</p><a class="hotel-button" href="' . $booking . '">Consultar disponibilidad</a></section>'),
            'sitio-reservas' => array('Reservas', 'Consulta disponibilidad y reserva directamente en ' . $company->descripcion . ' sin pagos en línea.', null),
            'sitio-politicas-de-reserva' => array('Políticas de reserva', 'Condiciones para gestionar reservas en ' . $company->descripcion . '.',
                '<section class="hotel-section policy"><span class="eyebrow">ANTES DE RESERVAR</span><h1>Políticas de reserva.</h1><h2>Reserva y tarifas</h2><p>Al enviar el formulario se registra una reserva de habitación. La página no realiza cobros. Coordina la tarifa y las condiciones comerciales directamente con el hotel antes de tu llegada.</p><h2>Cambios y cancelaciones</h2><p>Comunícate con recepción e indica tu referencia para solicitar cambios o cancelación.</p><h2>Datos de los huéspedes</h2><p>Los datos de contacto se utilizan para gestionar y atender la reserva. Al llegar, presenta tu documento de identidad para completar el registro de alojamiento. Para solicitar actualización de tus datos, utiliza los canales de contacto del hotel.</p><a href="' . $contact . '">Contactar al hotel</a></section>'),
        );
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
