<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\web\services\FactoryCompents;
use App\web\Configuraciones;
use App\PaginaWeb\Services\PageService;
use App\PaginaWeb\Services\SectionCatalog;
use App\PaginaWeb\Services\WidgetService;
use App\web\Pagina;

use App\Http\Controllers\Controller;
use App\Inventarios\InvProducto;
use App\web\Configuracionfuente;

use App\web\Seccion;
use App\web\Widget;
use App\web\WidgetsElementsDesign;
use App\User;
use App\Ventas\ListaPrecioDetalle;
use App\web\Footer;
use App\web\RedesSociales;
use Illuminate\Support\Facades\Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class PaginaController extends Controller
{

    public function __construct()
    {
        $this->middleware('auth', array('except' => array('showPage', 'validar_email')));
    }

    public function index()
    {

        $miga_pan = [
            [
                'url' => 'pagina_web' . '?id=' . Input::get('id'),
                'etiqueta' => 'Web'
            ],
            [
                'url' => 'NO',
                'etiqueta' => 'Paginas y Secciones'
            ]
        ];

        $paginas = Pagina::all();
        $variables_url = '?id=' . Input::get('id');

        return view('web.paginas.index', compact('miga_pan', 'paginas', 'variables_url'));
    } 

    public function validar_email( $email )
    {
        return User::where('email',$email)->value('email');
    }


    public function admin()
    {

        $miga_pan = [
            [
                'url' => 'pagina_web' . '?id=' . Input::get('id'),
                'etiqueta' => 'Web'
            ],
            [
                'url' => 'paginas?id=' . Input::get('id'),
                'etiqueta' => 'Paginas y secciones'
            ],
            [
                'url' => 'NO',
                'etiqueta' => 'Administacion de páginas'
            ]
        ];

        $paginas = Pagina::all();
        $variables_url = '?id=' . Input::get('id');
        return view('web.paginas.admin', compact('paginas', 'miga_pan', 'variables_url'));
    }

    public function create()
    {

        $miga_pan = [
            [
                'url' => 'pagina_web' . '?id=' . Input::get('id'),
                'etiqueta' => 'Web'
            ],
            [
                'url' => 'paginas?id=' . Input::get('id'),
                'etiqueta' => 'Paginas y secciones'
            ],
            [
                'url' => 'NO',
                'etiqueta' => 'Nueva página'
            ]
        ];

        $variables_url = '?id=' . Input::get('id');
        return view('web.paginas.create', compact('miga_pan', 'variables_url'));
    }

    public function secciones($id)
    {

        $pagina = Pagina::findOrFail($id);
        $widgets = $pagina->widgets()->with('seccion')->orderBy('orden')->orderBy('id')->get();
        $secciones = [];
        foreach ($widgets as $widget)
        {
            if ( is_null($widget->seccion) )
            {
                continue;
            }
                
            $secciones[] = [
                                'widget_id' => $widget->id,
                                'orden' => $widget->orden,
                                'seccion' => $widget->seccion->nombre,
                                'tipo' => $widget->seccion->tipo
                            ];
        }

        return response()->json(['secciones' => $secciones]);
    }

    public function store(Request $request)
    {

        $this->validatePage($request);
        $pagina = app(PageService::class)->save($request->all());
        if ($request->hasFile('favicon')) app(PageService::class)->favicon($pagina, $request->file('favicon'));

        $variables_url = '?id=' . Input::get('id');
        return redirect('paginas' . $variables_url);
    }

    public function generar_slug($cadena)
    {
        return app(PageService::class)->uniqueSlug($cadena);
    }

    public function addSeccion($id)
    {
        $miga_pan = [
            [
                'url' => 'pagina_web' . '?id=' . Input::get('id'),
                'etiqueta' => 'Web'
            ],
            [
                'url' => 'paginas?id=' . Input::get('id'),
                'etiqueta' => 'Paginas y secciones'
            ],
            [
                'url' => 'NO',
                'etiqueta' => 'Agregando nueva sección'
            ]
        ];
        $pagina = $id;
        Pagina::findOrFail($id);
        $secciones = app(SectionCatalog::class)->available();
        $variables_url = '?id=' . Input::get('id');
        return view('web.paginas.secciones.addSeccion', compact('secciones', 'miga_pan', 'pagina', 'variables_url'));
    }

    public function nuevaSeccion(Request $request)
    {
        $this->validate($request, array('pagina_id' => 'required|integer|exists:pw_paginas,id', 'seccion_id' => 'required|integer|exists:pw_seccion,id'));
        $section = Seccion::where('id', $request->seccion_id)->where('is_active', 1)->firstOrFail();
        if (!isset(SectionCatalog::definitions()[$section->codigo])) abort(422);
        $widget = app(WidgetService::class)->add($request->pagina_id, $section);
        $flag = $widget->exists;

        if ($flag) {
            $message = "Sección seleccionada correctamente.";
            return redirect()->back()->with('flash_message', $message)->withInput($request->input());
        }

        return redirect()->back()->withInput($request->input());
    }

    public function showPage($slug)
    {
        if (\App\Sistema\Aplicacion::where('app', 'pagina_web')->value('estado') === 'Inactivo') abort(404);
        if ( !Schema::hasTable('pw_paginas') )
        {
            return redirect('/inicio')->with('flash_message','La página a la que intenta acceder no existe.');
        }

        // Para productos de la tienda online
        $arr_slug = explode('-', $slug);
        $arr_index = count($arr_slug) - 1;
        if (isset($arr_slug[$arr_index-1])) {
            if ( $arr_slug[$arr_index-1] == 'p' && is_numeric($arr_slug[$arr_index])  ) {
                $footer = Footer::all()->first();
                $redes = RedesSociales::all();
                $inv_producto =  InvProducto::get_producto_pagina_web( (int)$arr_slug[$arr_index] );
                $inv_producto->precio_venta = ListaPrecioDetalle::get_precio_producto( config('pagina_web.lista_precios_id'), date('Y-m-d'), (int)$arr_slug[$arr_index] );

                return view('web.tienda.detalle',compact('footer','redes','inv_producto'));
            }
        }

        // Compatibilidad con enlaces antiguos a la portada. Una página con este
        // slug, incluso despublicada, conserva su comportamiento propio.
        if ($slug === 'sitio-inicio' && !Pagina::where('slug', $slug)->exists() &&
            Pagina::where('pagina_inicio', 1)->whereIn('estado', array('Activa', 'Activo'))->exists()) {
            return redirect('/', 301);
        }

        // Para Páginas de Artículos
        $pagina = Pagina::where('slug', $slug)->whereIn('estado', array('Activa', 'Activo'))->firstOrFail();

        $configuracion = Configuraciones::all()->first();

        $widgets = $pagina->widgets()->with('seccion')->where('estado', 'ACTIVO')->orderBy('orden')->orderBy('id')->get();

        $view = [];
        $links = [];
        $estilos = [];
        $scripts = [];
        $hasBookingForm = false;
        if (count($widgets) > 0) {
            foreach ($widgets as $widget) {
                if (!$widget->seccion) continue;
                // La plantilla hotelera presenta la navegación y el pie globales una vez.
                if ($pagina->template === 'hotel' && in_array($widget->seccion->codigo, array('navigation','footer'))) continue;
                $factory = new FactoryCompents($widget->seccion, $widget->id);

                $componente = $factory();

                if ($componente === false) continue;
                $html = $componente->DrawComponent();
                if (!$html) continue;
                if ($widget->seccion->codigo === 'hotel_booking') $hasBookingForm = true;
                $view[] = "<div id='" . str_slug($widget->seccion->nombre) . '-' . $widget->id . "'>" . $html . "</div>";

                // Traer los elementos de diseño del widget
                $elements_design = WidgetsElementsDesign::where('widget_id', $widget->id)->first();

                if ($elements_design != null) {
                    $links = array_merge($links, $elements_design->generar_array_links());
                    $estilos[] = $elements_design->estilos;
                    $scripts[] = $elements_design->scripts;
                }
            }
        }
        $fonts = null;
        if ($configuracion != null) {
            $fuentesya = Configuracionfuente::where('configuracion_id', $configuracion->id)->get();
            if (count($fuentesya) > 0) {
                foreach ($fuentesya as $fy) {
                    $fonts[] = $fy->fuente;
                }
            }
        }
        $response = response()->view($pagina->template === 'hotel' ? 'web.hotel.page' : 'web.index', compact('view', 'fonts', 'pagina', 'configuracion', 'links', 'estilos', 'scripts'));
        if ($hasBookingForm) $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    public function edit($id)
    {

        $pagina = Pagina::findOrFail($id);

        if ($pagina) {

            $miga_pan = [
                [
                    'url' => 'pagina_web' . '?id=' . Input::get('id'),
                    'etiqueta' => 'Web'
                ],
                [
                    'url' => 'pagina/administrar?id=' . Input::get('id'),
                    'etiqueta' => 'Administración de paginas'
                ],
                [
                    'url' => 'NO',
                    'etiqueta' => 'Editando Página'
                ]
            ];

            $variables_url = '?id=' . Input::get('id');
            return view('web.paginas.edit', compact('variables_url', 'pagina', 'miga_pan'));
        } else {

            $message = 'El registro que intenta observar no se encuentra registrado, por favor verifique e intente nuevamente.';
            return redirect()->back()
                ->with('mensaje_error', $message);
        }
    }

    public function update(Request $request, $id)
    {

        $this->validatePage($request);
        $pagina = app(PageService::class)->save($request->all(), Pagina::findOrFail($id));
        if ($request->hasFile('favicon')) app(PageService::class)->favicon($pagina, $request->file('favicon'));
        return redirect()->back()->with('flash_message', 'Página actualizada correctamente.');
    }

    private function validatePage(Request $request)
    {
        $this->validate($request, array(
            'titulo' => 'required|string|max:255',
            'descripcion' => 'required|string|max:255',
            'meta_description' => 'string|max:300',
            'meta_keywords' => 'string|max:255',
            'codigo_google_analitics' => 'regex:/^[A-Za-z0-9-]*$/|max:100',
            'pagina_inicio' => 'required|boolean',
            'estado' => 'required|in:Activa,Inactiva,Activo,Inactivo',
            'template' => 'in:legacy,hotel',
            'favicon' => 'mimes:png,jpg,jpeg,gif,webp,ico|max:1024',
        ));
    }

    public function destroy($id)
    {

        $pagina = Pagina::findOrFail($id);

        if ($pagina->widgets->count() > 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'la pagina selecionada tiene secciones agregadas'
            ]);
        }

        if ($pagina->pagina_inicio) return response()->json(array('status' => 'error', 'message' => 'Seleccione otra portada antes de eliminar esta página.'), 422);
        $flag = $pagina->delete();

        if ($flag) {
            return response()->json([
                'status' => 'ok'
            ]);
        } else {
            return response()->json([
                'status' => 'error',
                'message' => 'Error inesperado, por favor intentelo más tarde.'
            ]);
        }
    }

    public function eliminarSeccion($id)
    {

        $widget = Widget::findOrFail($id);
        if ($widget) {

            $flag = app(WidgetService::class)->delete($widget);

            if ($flag) {
                return response()->json([
                    'status' => 'ok'
                ]);
            } else {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Error inesperado, por favor intentelo más tarde.'
                ]);
            }
        } else {

            return response()->json([
                'status' => 'error',
                'message' => 'La sección que intenta eliminar no se encuentra asociada a ninguna pagina, por favor verifique y vuelvalo a intentar.'
            ]);
        }
    }

    public function cambiarOrden($id, $orden)
    {
        $widget = Widget::findOrFail($id);
        if (!ctype_digit((string)$orden) || (int)$orden < 1 || (int)$orden > 10000) abort(422);
        app(WidgetService::class)->move($widget, (int)$orden);
        return response()->json(array('ok' => true));
    }
}
