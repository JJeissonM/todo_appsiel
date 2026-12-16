<?php

namespace App\PaginaWeb\Services;

use App\Http\Controllers\web\services\IDrawComponent;

// Reutiliza los registros y editores existentes; la presentación se limita a páginas hoteleras.
class HotelCmsComponent implements IDrawComponent
{
    private $component;
    private $code;
    private $widgetId;

    public function __construct(IDrawComponent $component, $code, $widgetId)
    {
        $this->component = $component;
        $this->code = $code;
        $this->widgetId = $widgetId;
    }

    public static function models()
    {
        return array('about'=>'App\\web\\Aboutus', 'services'=>'App\\web\\Servicio',
            'contact'=>'App\\web\\Contactenos', 'faq'=>'App\\web\\Preguntasfrecuentes');
    }

    public function DrawComponent()
    {
        $class = self::models()[$this->code];
        $record = $class::where('widget_id', $this->widgetId)->first();
        if (!$record) return '';
        $background = '';
        if ($record->tipo_fondo === 'COLOR' && preg_match('/^#[a-f0-9]{6}$/i', $record->fondo)) {
            $background = 'background-color:' . $record->fondo;
        } elseif ($record->tipo_fondo === 'IMAGEN' && $record->fondo) {
            $url = app(HotelThemeService::class)->link($record->fondo);
            if ($url) $background = 'background-image:url(' . json_encode($url, JSON_HEX_APOS | JSON_HEX_QUOT) . ');background-size:cover';
        }
        return view('web.hotel.sections.' . $this->code, compact('record', 'background'));
    }

    public function viewComponent()
    {
        return $this->component->viewComponent();
    }
}
