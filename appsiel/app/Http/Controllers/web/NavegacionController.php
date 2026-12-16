<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\Controller;
use App\web\Configuracionfuente;
use App\web\Icon;
use App\web\Menunavegacion;
use App\web\Navegacion;
use App\web\Pagina;
use App\web\Widget;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Input;


class NavegacionController extends Controller
{

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function create()
    {
        $miga_pan = self::migapan();
        $paginas = Pagina::all();
        $nav = Navegacion::all()->first();
        $variables_url = '?id=' . Input::get('id');
        $iconos = Icon::all();
        $fuentes = Configuracionfuente::with('fuente')->get();
        $fonts = [];
        if (count($fuentes) > 0) {
            foreach ($fuentes as $f) {
                if ($f->fuente) $fonts[$f->id] = $f->fuente->font;
            }
        }
        return view('web.navegacion.navegacion', compact('miga_pan', 'fonts', 'nav', 'paginas', 'variables_url', 'iconos'));
    }

    public function migapan()
    {
        return [
            [
                'url' => 'pagina_web' . '?id=' . Input::get('id'),
                'etiqueta' => 'Web'
            ],
            [
                'url' => 'NO',
                'etiqueta' => 'Navegación'
            ]
        ];
    }

    public function store(Request $request)
    {

        $this->validate($request, [
            'titulo' => 'required|string',
            'descripcion' => 'required|string',
        ]);

        $menu = new Menunavegacion($request->all());

        if ($request->hasFile('icono')) {

            $file = $request->file('icono');
            $name = time() . $file->getClientOriginalName();

            $filename = storage_path("app/public/iconos/") . $name;
            $flag = file_put_contents($filename, file_get_contents($file->getRealPath()), LOCK_EX);

            if ($flag !== false) {
                $menu->fill(['icono' => $filename]);
            } else {
                $message = 'Error inesperado al intentar guardar el icono, por favor intente nuevamente mas tarde';
                return redirect()->back()->withInput($request->input())
                    ->with('mensaje_error', $message);
            }
        }

        if ($request->tipo_enlace == 'pagina') {
            if ($request->seccion == 'principio') {
                $pagina = Pagina::find($request->pagina);
                $menu->enlace = url('/' . $pagina->slug);
            } else {
                $widget = Widget::find($request->seccion);
                $menu->enlace = url('/' . $widget->pagina->slug . '#' . str_slug($widget->seccion->nombre));
            }
        } else {
            $menu->enlace =  $request->url;
        }

        $nav = Navegacion::all()->first();
        $menu->navegacion_id = $nav->id;

        $flag = $menu->save();

        //$this->guardar_backgrounds($request, $nav);
        if ($flag) {
            $message = 'item almacenado correctamente';
            $variables_url = '?id=' . Input::get('id');
            return redirect(url('navegacion/create') . $variables_url)->with('flash_message', $message);
        } else {
            $message = 'Error inesperado, por favor intente nuevamente mas tarde';
            return redirect()->back()
                ->withInput($request->all())
                ->with('mensaje_error', $message);
        }
    }

    public function guardar_backgrounds($request, &$nav)
    {
        $fondos = $request->all()['background'];

        $parametros_a_guardar = '{';
        $primero = true;
        $cant = count($fondos);
        for ($i = 0; $i < $cant; $i++) {
            // 
            $nombre_campo = 'background_' . $i;
            $valor = $fondos[$i];

            if ($primero) {
                $parametros_a_guardar .= '"' . $nombre_campo . '":"' . $valor . '"';
                $primero = false;
            } else {
                $parametros_a_guardar .= ',"' . $nombre_campo . '":"' . $valor . '"';
            }
        }
        $parametros_a_guardar .= '}';
        $nav->background = $parametros_a_guardar;
        $nav->save();
    }

    public function update(Request $request, $id)
    {
        return $this->saveNavigation($request, Navegacion::findOrFail($id));
    }

    public function storeNav(Request $request)
    {
        return $this->saveNavigation($request, new Navegacion);
    }

    private function saveNavigation(Request $request, Navegacion $navigation)
    {
        $rules = array(
            'imagen_logo'=>'mimes:png,jpg,jpeg,gif,webp|max:2048',
            'background'=>'required|array|size:2',
            'altura_logo'=>'integer|min:1|max:500',
            'anchura_logo'=>'integer|min:1|max:500',
            'alpha'=>'required|numeric|min:1|max:10',
        );
        foreach (array('background.0','background.1','color') as $field) {
            $value = $request->input($field);
            if ($value !== null && $value !== '') $rules[$field] = 'regex:/^#[a-fA-F0-9]{6}$/';
        }
        if ($request->input('configuracionfuente_id')) $rules['configuracionfuente_id'] = 'integer|exists:pw_configuracionfuentes,id';
        if ($request->input('menu_font_size') !== null && $request->input('menu_font_size') !== '') {
            $rules['menu_font_size'] = 'integer|min:10|max:48';
        }
        $this->validate($request, $rules, array(
            'menu_font_size.integer'=>'El tamaño del menú debe ser un número entero de píxeles.',
            'menu_font_size.min'=>'El tamaño del menú debe ser de al menos 10 píxeles.',
            'menu_font_size.max'=>'El tamaño del menú no puede superar 48 píxeles.',
            'imagen_logo.mimes'=>'El logo debe ser una imagen PNG, JPG, GIF o WEBP.',
            'imagen_logo.max'=>'El logo no puede superar 2 MB.',
        ));
        try {
            app(\App\PaginaWeb\Services\NavigationSettingsService::class)->save($navigation, $request->all(), $request->file('imagen_logo'));
        } catch (\DomainException $e) {
            return redirect()->back()->withInput($request->input())->withErrors(array('imagen_logo'=>$e->getMessage()));
        }
        return redirect()->back()->with('flash_message', 'Configuraciones Almacenadas Correctamente.');
    }
}
