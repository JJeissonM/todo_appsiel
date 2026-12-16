<?php

namespace App\Http\Controllers\web\services;

use App\web\Contactenos;
use App\web\Footer;
use App\web\RedesSociales;
use App\web\Seccion;
use App\web\Widget;
use Form;

class FooterComponent implements IDrawComponent
{

    /**
     * FooterComponent constructor.
     * @param $widget
     */
    public function __construct($widget)
    {
        $this->widget = $widget;
    }

    function DrawComponent()
    {
        $footer = Footer::all()->first();
        $redes = RedesSociales::all();
        $widget =  Widget::find($this->widget);
        $seccion =  Seccion::where('nombre', 'Contáctenos')->first();
        $contacto = Widget::where([
            ['seccion_id', $seccion->id],
            ['pagina_id', $widget->pagina_id]
        ])->first();
        //$contactenos = $contacto != null ? Contactenos::where('widget_id', $contacto->id)->first() : null;
        $contactenos =  null;
        return Form::footer($footer, $redes, $contactenos, 'small');
    }

    function viewComponent()
    {
        return redirect('footer?id=' . (int)\Illuminate\Support\Facades\Input::get('id'));
    }
}
