<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Reserva registrada</title></head><body style="font:16px/1.6 Arial,sans-serif;color:#173c36;max-width:650px;margin:30px auto">
<h1>Te esperamos en {{$site->name}}</h1><p>Hola, {{$booking->guest_name}}. Tu reserva quedó registrada.</p>
<p><strong>Referencia:</strong> {{$booking->reference}}</p>
@if($booking->reservation)<p><strong>Llegada:</strong> {{$booking->reservation->reserved_from}}<br><strong>Salida:</strong> {{$booking->reservation->reserved_until}}<br><strong>Huéspedes:</strong> {{$booking->guests}}</p>@endif
<p>No se ha realizado ningún cobro. Coordina la tarifa y los detalles de tu llegada con el hotel.</p>
<p>Para modificar o cancelar, comunícate con recepción e indica tu referencia.<br>{{$company->telefono1}} · {{$company->email}}</p>
<p>Presenta tu documento de identidad al llegar para completar tus datos.</p>
<p style="font-size:13px">{{$booking->accepted_terms}}</p>
</body></html>
