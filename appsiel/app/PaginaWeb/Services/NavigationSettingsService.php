<?php

namespace App\PaginaWeb\Services;

use App\web\Navegacion;
use Illuminate\Support\Facades\DB;

class NavigationSettingsService
{
    public function save(Navegacion $navigation, array $data, $file = null)
    {
        foreach (array(0, 1) as $index) {
            if (!isset($data['background'][$index]) || $data['background'][$index] === '') $data['background'][$index] = null;
        }
        $data['color'] = isset($data['color']) && $data['color'] !== '' ? $data['color'] : null;
        $logo = json_decode($navigation->logo, true);
        if (!is_array($logo)) $logo = array('imagen_logo'=>$navigation->logo ?: '');
        $path = null;
        if ($file) {
            $directory = storage_path('app/cms-media');
            if (!is_dir($directory)) {
                if (!is_writable(dirname($directory))) throw new \DomainException('El almacenamiento del CMS no permite guardar imágenes.');
                mkdir($directory, 0755, true);
            }
            if (!is_writable($directory)) throw new \DomainException('El almacenamiento del CMS no permite guardar imágenes.');
            $name = str_random(40) . '.' . strtolower($file->guessExtension());
            try {
                $file->move($directory, $name);
            } catch (\Symfony\Component\HttpFoundation\File\Exception\FileException $e) {
                throw new \DomainException('No fue posible guardar el logo. Intente nuevamente.');
            }
            $path = $directory . '/' . $name;
            $logo['imagen_logo'] = 'cms-media/' . $name;
        }
        try {
            return DB::transaction(function () use ($navigation, $data, $logo) {
                $navigation->fill(array_only($data, array('color','alpha','configuracionfuente_id','disposicion')));
                if (array_key_exists('menu_font_size', $data)) {
                    $navigation->menu_font_size = $data['menu_font_size'] === '' || $data['menu_font_size'] === null ? null : (int)$data['menu_font_size'];
                }
                if (!$navigation->exists) {
                    $navigation->widget_id = !empty($data['widget_id']) ? $data['widget_id'] : null;
                    $navigation->disposicion = isset($data['disposicion']) ? $data['disposicion'] : '';
                }
                $navigation->background = json_encode(array('background_0'=>$data['background'][0], 'background_1'=>$data['background'][1]));
                $navigation->logo = json_encode(array(
                    'imagen_logo'=>isset($logo['imagen_logo']) ? $logo['imagen_logo'] : '',
                    'altura_logo'=>isset($data['altura_logo']) ? (int)$data['altura_logo'] : (isset($logo['altura_logo']) ? $logo['altura_logo'] : 50),
                    'anchura_logo'=>isset($data['anchura_logo']) ? (int)$data['anchura_logo'] : (isset($logo['anchura_logo']) ? $logo['anchura_logo'] : 80),
                ));
                $navigation->fixed = isset($data['fixed']) && $data['fixed'] === 'on' ? 1 : 0;
                $navigation->save();
                return $navigation;
            });
        } catch (\Exception $e) {
            if ($path && is_file($path)) unlink($path);
            throw $e;
        }
    }
}
