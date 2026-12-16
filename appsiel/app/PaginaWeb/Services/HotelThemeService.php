<?php

namespace App\PaginaWeb\Services;

use App\web\Configuraciones;
use App\web\Navegacion;
use App\web\Footer;
use App\PaginaWeb\HotelSite;

class HotelThemeService
{
    public function color($value, $fallback)
    {
        return preg_match('/^#[a-f0-9]{6}$/i', (string)$value) ? $value : $fallback;
    }

    public function link($value)
    {
        $value = trim((string)$value);
        if ($value === '' || preg_match('/[\x00-\x20\\\\]/', $value) || strpos($value, '//') === 0) return '';
        $scheme = parse_url($value, PHP_URL_SCHEME);
        if ($scheme && !in_array(strtolower($scheme), array('http','https','mailto','tel'))) return '';
        return $scheme || $value[0] === '#' ? $value : url($value);
    }

    public function navigationBackground($background)
    {
        $first = $this->color(isset($background['background_0']) ? $background['background_0'] : '', '');
        $second = $this->color(isset($background['background_1']) ? $background['background_1'] : '', '');
        if ($first && $second) return 'linear-gradient(90deg,' . $first . ',' . $second . ')';
        return $first ?: ($second ?: 'transparent');
    }

    public function data($site = null)
    {
        $site = $site ?: HotelSite::orderBy('id')->first();
        $configuration = Configuraciones::orderBy('id')->first();
        $navigation = Navegacion::with('menus')->orderBy('id')->first();
        $footer = Footer::with('categorias.enlaces')->orderBy('id')->first();
        $primary = $this->color($configuration ? $configuration->color_primario : '', '#173c36');
        $secondary = $this->color($configuration ? $configuration->color_segundario : '', '#a76b3f');
        $tertiary = $this->color($configuration ? $configuration->color_terciario : '', '#eee7d9');
        $name = $site ? $site->name : 'Hotel';
        $initials = '';
        foreach (preg_split('/\s+/u', trim($name)) as $word) {
            $initials .= mb_substr($word, 0, 1);
            if (mb_strlen($initials) >= 2) break;
        }
        $logo = $navigation ? json_decode($navigation->logo, true) : array();
        if (!is_array($logo)) $logo = array('imagen_logo'=>$navigation->logo);
        $background = $navigation ? json_decode($navigation->background, true) : array();
        return compact('site','configuration','navigation','footer','primary','secondary','tertiary','name','initials','logo','background');
    }
}
