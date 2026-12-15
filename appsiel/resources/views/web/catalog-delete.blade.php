@extends('web.templates.main')
@section('content')
<div class="container"><div class="card"><div class="card-body">
<h1>Eliminar registro</h1>
@if($message !== 'ok')<p>{{$message}}</p>@else
<p>Se eliminará el registro seleccionado. Los bloques utilizados por páginas no pueden eliminarse del catálogo.</p>
<form method="post" action="{{Request::url()}}"><input type="hidden" name="_token" value="{{csrf_token()}}"><button class="btn btn-danger" type="submit">Eliminar</button></form>
@endif
<a href="{{$back}}">Volver al catálogo</a>
</div></div></div>
@endsection
