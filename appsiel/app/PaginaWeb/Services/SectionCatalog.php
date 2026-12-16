<?php

namespace App\PaginaWeb\Services;

use App\web\Seccion;

class SectionCatalog
{
    // Los códigos persisten en BD; las implementaciones nunca se ejecutan desde texto libre.
    public static function definitions()
    {
        return array(
            'slider' => array('Slider', 'SliderComponent'),
            'navigation' => array('Navegación', 'NavegacionComponent'),
            'about' => array('Quienes somos', 'AboutComponent'),
            'gallery' => array('Galería', 'GaleriaComponent'),
            'services' => array('Servicios', 'ServicioComponent'),
            'articles' => array('Artículos', 'ArticleComponent'),
            'footer' => array('Pie de página', 'FooterComponent'),
            'contact' => array('Contáctenos', 'ContactenosComponent'),
            'clients' => array('Clientes', 'ClientesComponent'),
            'files' => array('Archivos', 'ArchivosComponent'),
            'faq' => array('Preguntas Frecuentes', 'PreguntasConmponent'),
            'shop' => array('Tienda Online', 'TiendaComponent'),
            'shop_navigation' => array('Navegacion Tienda Online', 'NavegacionTiendaComponent'),
            'shop_categories' => array('Categorias Tienda Online', 'CategoriesTiendaComponent'),
            'testimonials' => array('Testimoniales', 'TestimonialesComponent'),
            'html' => array('Html personalizado', 'CustomHtmlComponent'),
            'pqr' => array('PQR', 'PqrComponent'),
            'parallax' => array('Parallax', 'ParallaxComponent'),
            'sticky' => array('Sticky', 'StickyComponent'),
            'modal' => array('Modal', 'ModalComponent'),
            'academic_guides' => array('Guías académicas', 'GuiasAcademicasComponent'),
            'login' => array('Login', 'LoginComponent'),
            'team' => array('Tarjetas', 'TeamComponent'),
            'prices' => array('Prices', 'PriceComponent'),
            'hotel_booking' => array('Reservas hoteleras Online', 'HotelBookingComponent'),
        );
    }

    public function available()
    {
        return Seccion::where('is_active', 1)->whereIn('codigo', array_keys(self::definitions()))
            ->orderBy('orden')->orderBy('id')->get();
    }

    public function make($section, $widgetId)
    {
        // Compatibilidad con llamadas antiguas que envían el nombre de la sección.
        if (!($section instanceof Seccion)) {
            $section = Seccion::where('nombre', $section)->first();
        }
        $definitions = self::definitions();
        if (!$section || !$section->is_active || !isset($definitions[$section->codigo])) {
            return false;
        }
        $class = 'App\\Http\\Controllers\\web\\services\\' . $definitions[$section->codigo][1];
        $component = new $class($widgetId);
        $widget = isset(HotelCmsComponent::models()[$section->codigo]) ? \App\web\Widget::with('pagina')->find($widgetId) : null;
        if ($widget && $widget->pagina && $widget->pagina->template === 'hotel') {
            return new HotelCmsComponent($component, $section->codigo, $widgetId);
        }
        return $component;
    }
}
