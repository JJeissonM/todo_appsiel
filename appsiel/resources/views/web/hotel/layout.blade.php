<?php
$themeService = app('App\PaginaWeb\Services\HotelThemeService');
$theme = $themeService->data(isset($site) ? $site : null);
$navigation = $theme['navigation'];
$footer = $theme['footer'];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('description', 'Planea tu próxima estadía y reserva directamente con el hotel.')">
    <meta name="theme-color" content="{{ $theme['primary'] }}">
    <title>@yield('title', $theme['name'])</title>
    <link rel="stylesheet" href="{{ asset('assets/css/hotel-website.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/font-awesome/css/font-awesome.min.css') }}">
    <style>:root{--ink:{{ $theme['primary'] }};--accent:{{ $theme['secondary'] }};--sand:{{ $theme['tertiary'] }};--color-primario:{{ $theme['primary'] }};--color-secundario:{{ $theme['secondary'] }};--color-terciario:{{ $theme['tertiary'] }}}
    @if($navigation)
    .hotel-header{background:{{ $themeService->navigationBackground($theme['background']) }};color:{{ $themeService->color($navigation->color, 'inherit') }}}
    @if($navigation->menu_font_size !== null)
    .hotel-header nav{font-size:{{ min(48, max(10, (int)$navigation->menu_font_size)) }}px}
    @endif
    @endif
    @if($footer)
    .hotel-footer{background:{{ $themeService->navigationBackground(['background_0'=>$footer->background,'background_1'=>$footer->background2]) }};color:{{ $themeService->color($footer->color, 'inherit') }}}
    @endif
    </style>
    @yield('metadata')
</head>
<body>
<a class="skip-link" href="#contenido">Saltar al contenido</a>
<header class="hotel-header @if($navigation && $navigation->fixed) hotel-header-fixed @endif">
    <a class="hotel-brand" href="{{ url('/') }}">
        @if(!empty($theme['logo']['imagen_logo']) && $themeService->link($theme['logo']['imagen_logo']))
            <img src="{{ $themeService->link($theme['logo']['imagen_logo']) }}" alt="{{ $theme['name'] }}" style="height:{{ min(150, max(20, isset($theme['logo']['altura_logo']) ? (int)$theme['logo']['altura_logo'] : 50)) }}px;width:auto">
        @else
            <span class="brand-mark" aria-hidden="true">{{ $theme['initials'] }}</span>
            <span>{{ $theme['name'] }}</span>
        @endif
    </a>
    <nav aria-label="Navegación principal">
        @if($navigation)
            @foreach($navigation->menus->where('estado','ACTIVO')->where('parent_id',0) as $menu)
                @include('web.hotel.navigation-item', ['menu'=>$menu])
            @endforeach
        @endif
    </nav>
</header>
<main id="contenido">@yield('content')</main>
@if($footer)
<footer class="hotel-footer">
    <div><strong>{{ $theme['name'] }}</strong><div>{!! $footer->ubicacion !!}</div><p>{{ $footer->texto }}</p><p>{{ $footer->copyright }}</p></div>
    @foreach($footer->categorias as $category)
        <div><strong>{{ $category->texto }}</strong>
            @foreach($category->enlaces as $link)
                @if($themeService->link($link->enlace))<p><a href="{{ $themeService->link($link->enlace) }}">{{ $link->texto }}</a></p>@endif
            @endforeach
        </div>
    @endforeach
</footer>
@endif
@yield('scripts')
</body>
</html>
