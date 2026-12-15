@extends('web.hotel.layout')
@section('title', 'Reserva registrada · ' . $site->name)
@section('metadata')<meta name="robots" content="noindex,nofollow">@endsection
@section('content')
<section class="hotel-section receipt"><span class="eyebrow">TE ESPERAMOS</span><h1>Tu reserva quedó registrada</h1>
<p>Conserva esta referencia para comunicarte con el hotel:</p><p class="reference">{{$booking->reference}}</p>
@if($booking->reservation)<dl><dt>Llegada</dt><dd>{{$booking->reservation->reserved_from}}</dd><dt>Salida</dt><dd>{{$booking->reservation->reserved_until}}</dd><dt>Huéspedes</dt><dd>{{$booking->guests}}</dd></dl>@endif
@if($booking->notification_status === 'SENT')<p>También enviamos una confirmación al correo que registraste.</p>@else<p>Conserva esta referencia. La confirmación por correo está pendiente; tu reserva ya está registrada.</p>@endif
<p>No se ha realizado ningún cobro. Presenta tu documento de identidad en recepción para completar tus datos.</p>
<a class="hotel-button" href="{{url('/')}}">Volver al inicio</a></section>
@endsection
