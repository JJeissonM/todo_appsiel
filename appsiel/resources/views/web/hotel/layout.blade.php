<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('description', 'Planea tu próxima estadía y reserva directamente con el hotel.')">
    <meta name="theme-color" content="#173c36">
    <title>@yield('title', 'Hotel')</title>
    @yield('metadata')
    <link rel="stylesheet" href="{{ asset('assets/css/hotel-website.css') }}">
</head>
<body>
<a class="skip-link" href="#contenido">Saltar al contenido</a>
<header class="hotel-header">
    <a class="hotel-brand" href="{{ url('/') }}"><span class="brand-mark" aria-hidden="true">CV</span><span>{{ \App\PaginaWeb\HotelSite::orderBy('id')->value('name') ?: 'Hotel' }}<small>UNA ESTADÍA A TU RITMO</small></span></a>
    <nav aria-label="Navegación principal">
        @foreach(\App\web\Pagina::where('template','hotel')->whereIn('estado',['Activa','Activo'])->orderBy('id')->get() as $navPage)
            @if($navPage->titulo !== 'Políticas de reserva')
            <a href="{{ url($navPage->slug) }}" @if(isset($pagina) && $pagina->id === $navPage->id) aria-current="page" @endif>{{ $navPage->titulo }}</a>
            @endif
        @endforeach
    </nav>
</header>
<main id="contenido">@yield('content')</main>
<footer class="hotel-footer"><div><strong>{{ \App\PaginaWeb\HotelSite::orderBy('id')->value('name') ?: 'Hotel' }}</strong><p>Tu próxima pausa empieza aquí.</p></div><div><a href="{{ url('sitio-politicas-de-reserva') }}">Políticas de reserva</a><p>Gestionado con Appsiel · {{ date('Y') }}</p></div></footer>
@yield('scripts')
</body>
</html>
