<?php

namespace App\Http\Controllers\web\services;

use App\web\Navegacion;
use Form;

class NavegacionComponent implements IDrawComponent
{

    public function __construct($widget){
      $this->widget = $widget;
    }

    function DrawComponent()
    {
       $nav = Navegacion::all()->first();
       return Form::navegacion($nav);
    }

    function viewComponent()
    {
        return redirect('navegacion/create?id=' . (int)\Illuminate\Support\Facades\Input::get('id'));
    }
}
