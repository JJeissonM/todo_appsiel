@extends('web.hotel.layout')
@section('title', $pagina->titulo . ' · ' . $pagina->descripcion)
@section('description', $pagina->meta_description ?: $pagina->descripcion)
@section('metadata')
    <link rel="canonical" href="{{ url($pagina->pagina_inicio ? '/' : $pagina->slug) }}">
    <meta property="og:title" content="{{ $pagina->titulo }}">
    <meta property="og:description" content="{{ $pagina->meta_description ?: $pagina->descripcion }}">
    <meta property="og:type" content="website">
    @if($pagina->favicon)<link rel="icon" href="{{asset($pagina->favicon)}}">@endif
    @foreach($links as $link){!! $link !!}@endforeach
    <style>@foreach($estilos as $style){!! $style !!}@endforeach</style>
@endsection
@section('content')
    @foreach($view as $block){!! $block !!}@endforeach
@endsection
@section('scripts')
    @foreach($scripts as $script)<script>{!! $script !!}</script>@endforeach
@endsection
