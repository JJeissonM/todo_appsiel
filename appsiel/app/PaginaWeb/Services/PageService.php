<?php

namespace App\PaginaWeb\Services;

use App\web\Pagina;
use Illuminate\Support\Facades\DB;

class PageService
{
    public function uniqueSlug($title)
    {
        $base = 'sitio-' . (str_slug($title) ?: 'pagina');
        $slug = $base;
        $suffix = 2;
        while (Pagina::where('slug', $slug)->exists()) $slug = $base . '-' . $suffix++;
        return $slug;
    }

    public function save(array $data, $page = null)
    {
        return DB::transaction(function () use ($data, $page) {
            // Serializa portada y asignación de slugs sin bloquear otras aplicaciones.
            DB::table('sys_aplicaciones')->where('app', 'pagina_web')->lockForUpdate()->first();
            if ($page && $page->exists) $page = Pagina::where('id', $page->id)->lockForUpdate()->firstOrFail();
            $page = $page ?: new Pagina;
            $page->fill(array_only($data, array('titulo','descripcion','meta_description','meta_keywords','codigo_google_analitics','estado','pagina_inicio','template')));
            if (!$page->slug) $page->slug = $this->uniqueSlug($page->titulo);
            if ($page->pagina_inicio) {
                Pagina::where('pagina_inicio', 1)->where('id', '<>', $page->id ?: 0)->update(array('pagina_inicio' => 0));
            }
            $page->save();
            return $page;
        });
    }

    public function favicon($page, $file)
    {
        // No se usa el nombre original ni una ruta enviada por el navegador.
        $name = str_random(40) . '.' . strtolower($file->guessExtension() ?: 'png');
        $directory = storage_path('app/cms-media');
        if (!is_dir($directory)) mkdir($directory, 0755, true);
        $file->move($directory, $name);
        $old = $page->favicon;
        $page->favicon = 'cms-media/' . $name;
        $page->save();
        if (preg_match('#^cms-media/[A-Za-z0-9]{40}\.(png|jpg|jpeg|gif|webp|ico)$#', $old) && is_file(storage_path('app/' . $old))) {
            unlink(storage_path('app/' . $old));
        }
    }
}
