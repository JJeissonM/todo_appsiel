<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;
use App\Sistema\Modelo;

class CmsAccess
{
    public function handle($request, Closure $next)
    {
        $action = $request->route()->getActionName();
        // Se aplica a estas rutas desde el grupo de Página Web. Las excepciones
        // conservan las páginas públicas y los flujos existentes de la tienda.
        $routeAction = $request->route()->getAction();
        if (!empty($routeAction['cms_admin'])) {
            if (!$this->isPublicAction($action)) return $this->authorize($request, $next);
        }
        // También cubre el CRUD genérico sin afectar modelos de otras aplicaciones.
        foreach (array('id_modelo', 'url_id_modelo', 'modelo_id', 'model_id') as $key) {
            $id = $request->input($key, $request->route($key));
            if (!$id) continue;
            $model = Modelo::find($id);
            if ($model && $model->name_space === 'App\Hotel\HotelReservation') {
                if (Auth::guest()) return redirect('/login');
                if ($request->has('empresa_id') && (int)$request->input('empresa_id') !== (int)Auth::user()->empresa_id) abort(403);
                $recordId = $request->route('web') ?: ($request->route('id') ?: $request->route('record_id'));
                if ($recordId && ctype_digit((string)$recordId)) {
                    $reservation = \App\Hotel\HotelReservation::findOrFail($recordId);
                    if ((int)$reservation->empresa_id !== (int)Auth::user()->empresa_id) abort(403);
                }
            }
            if ($model && $this->isCmsNamespace($model->name_space)) {
                $response = $this->authorize($request, function ($req) { return null; });
                if ($response) return $response;
                if ($model->name_space === 'App\PaginaWeb\PublicHotelReservation') {
                    $method = substr($action, strrpos($action, '@') + 1);
                    if (!$request->isMethod('GET') || !in_array($method, array('index','show','ajax_datatable'))) abort(405);
                }
                if ($request->isMethod('GET') && preg_match('/@(eliminar_registro|delete_record|activar_inactivar)$/', $action)) abort(405);
                $this->checkCompany($request, $model);
            }
        }
        return $next($request);
    }

    private function checkCompany($request, $model)
    {
        $namespaces = array('App\PaginaWeb\HotelSite', 'App\PaginaWeb\HotelBookingSection', 'App\PaginaWeb\PublicHotelReservation');
        if (!in_array($model->name_space, $namespaces)) return;
        $id = $request->route('web') ?: ($request->route('id') ?: $request->route('record_id'));
        if (!$id || !ctype_digit((string)$id)) return;
        $record = app($model->name_space)->findOrFail($id);
        $company = $record instanceof \App\PaginaWeb\HotelSite ? $record->empresa_id : \App\PaginaWeb\HotelSite::where('id', $record->site_id)->value('empresa_id');
        if ((int)$company !== (int)Auth::user()->empresa_id) abort(403);
    }

    private function isCmsNamespace($namespace)
    {
        return strpos($namespace, 'App\\web\\') === 0 || strpos($namespace, 'App\\PaginaWeb\\') === 0;
    }

    private function authorize($request, $next)
    {
        if (Auth::guest()) return redirect('/login');
        $user = Auth::user();
        if (!$user->hasRole('SuperAdmin') && !$user->hasRole('Administrador') && !$user->can('pagina_web.manage')) abort(403);
        return $next($request);
    }

    private function isPublicAction($action)
    {
        $action = str_replace('App\\Http\\Controllers\\', '', $action);
        $public = array(
            'PaginaWeb\\FrontEndController' => array('inicio','micrositio','show_categoria','blog','ajax_galeria_imagenes','contactenos'),
            'PaginaWeb\\SlugController' => array('generar_slug'),
            'web\\PaginaController' => array('showPage','validar_email'),
            'web\\AboutusController' => array('leer_institucional'),
            'web\\GaleriaController' => array('albums','veralbum','ver_album_carousel'),
            'web\\ServicioController' => array('leer_servicio'),
            'web\\ContactenosController' => array('guardar_contactenos','leer'),
            'web\\ArticleController' => array('show','show2','articlesCategory'),
            'web\\CustomHtmlController' => array('formulario_campana'),
            'web\\PqrFormController' => array('store'),
            'web\\GuiasAcademicasController' => array('guias_planes_clases','get_select_asignaturas'),
            'web\\TiendaController' => array('login','crearCuenta_parte1','crearCuenta_parte2','comprar','cuenta','newcuenta','detallepedido','informacionUpdate','filtroCategoria','busqueda','getCiudades','enviar_pedidoweb_email','imprimir_pedido','imprimir_factura','crear_factura_desde_pasarela_de_pago'),
            'Inventarios\\ProductoController' => array('detalle_producto'),
        );
        $parts = explode('@', $action);
        return count($parts) === 2 && isset($public[$parts[0]]) && in_array($parts[1], $public[$parts[0]], true);
    }
}
