<section class="hotel-section booking-section" aria-labelledby="booking-title-{{$section->id}}">
    <div class="section-heading"><span class="eyebrow">RESERVA DIRECTA</span><h1 id="booking-title-{{$section->id}}">{{ $section->title }}</h1><p>{{ $section->introduction }}</p></div>
    <form class="booking-form" id="booking-{{$section->id}}" action="{{ route('hotel.public.store', $site->booking_slug) }}" method="post">
        <input type="hidden" name="_token" value="{{csrf_token()}}">
        <input type="hidden" name="booking_token" value="{{$token}}">
        @if($errors->any())<div class="booking-alert" role="alert"><strong>Revisa tu solicitud</strong><ul>@foreach($errors->all() as $error)<li>{{$error}}</li>@endforeach</ul></div>@endif
        <fieldset><legend>1. Elige tu estadía</legend><div class="form-grid">
            <label>Llegada<input type="date" name="arrival" min="{{date('Y-m-d')}}" value="{{old('arrival')}}" required></label>
            <label>Salida<input type="date" name="departure" min="{{date('Y-m-d', strtotime('+1 day'))}}" value="{{old('departure')}}" required></label>
            <label>Huéspedes<input type="number" name="guests" min="1" max="30" value="{{old('guests',1)}}" required></label>
        </div><p class="field-help">Llegada desde las {{$site->check_in_time}} · Salida hasta las {{$site->check_out_time}} · Máximo {{$site->max_nights}} noches.</p>
        <button class="hotel-button secondary" type="button" data-availability>Consultar disponibilidad</button>
        <p role="status" aria-live="polite" data-status></p>
        <label>Habitación disponible<select name="room_id" required disabled><option value="">Consulta las fechas para elegir</option></select></label></fieldset>
        <fieldset><legend>2. Tus datos de contacto</legend><div class="form-grid">
            <label>Nombre completo<input type="text" name="guest_name" maxlength="150" autocomplete="name" value="{{old('guest_name')}}" required></label>
            <label>Correo electrónico<input type="email" name="email" maxlength="180" autocomplete="email" value="{{old('email')}}" required></label>
            <label>Teléfono<input type="tel" name="phone" maxlength="40" autocomplete="tel" value="{{old('phone')}}" required></label>
        </div><label>Observaciones <span class="field-help">(opcional)</span><textarea name="notes" maxlength="1500" rows="3">{{old('notes')}}</textarea></label></fieldset>
        <div class="booking-terms"><strong>Condiciones de la reserva</strong><p>{{$site->terms}}</p></div>
        <label class="checkbox-label"><input type="checkbox" name="terms" value="1" required> He leído y acepto las condiciones y autorizo el uso de mis datos para gestionar esta reserva.</label>
        <div class="honeypot" aria-hidden="true"><label>Deja este campo vacío<input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label></div>
        <button class="hotel-button" type="submit" data-submit disabled>Confirmar reserva sin pago</button>
        <p class="field-help">Al confirmar se registra tu reserva. No solicitamos datos de tarjeta ni realizamos cobros en esta página.</p>
        <noscript>Activa JavaScript para consultar las habitaciones disponibles antes de reservar.</noscript>
    </form>
</section>
<script>
(function () {
    var form = document.getElementById('booking-{{$section->id}}');
    var button = form.querySelector('[data-availability]');
    var submit = form.querySelector('[data-submit]');
    var rooms = form.elements.room_id;
    var status = form.querySelector('[data-status]');
    var revision = 0;
    function reset() {
        revision++;
        rooms.innerHTML = '<option value="">Consulta las fechas para elegir</option>';
        rooms.disabled = true; submit.disabled = true; status.textContent = '';
    }
    ['arrival','departure','guests'].forEach(function (name) { form.elements[name].addEventListener('input', reset); });
    button.addEventListener('click', function () {
        var params = new URLSearchParams();
        var valid = ['arrival','departure','guests'].every(function (name) { params.set(name, form.elements[name].value); return form.elements[name].reportValidity(); });
        if (!valid) return;
        reset(); var version = revision;
        status.textContent = 'Consultando disponibilidad…'; button.disabled = true;
        fetch({!! json_encode(route('hotel.public.availability', $site->booking_slug)) !!} + '?' + params.toString(), {headers:{'Accept':'application/json'}, credentials:'same-origin'})
        .then(function (response) { return response.json().then(function (data) { if (!response.ok) throw new Error(data.message || 'Revisa las fechas y vuelve a consultar.'); return data; }); })
        .then(function (data) {
            if (version !== revision) return;
            rooms.innerHTML = '<option value="">Selecciona una habitación</option>';
            data.rooms.forEach(function (room, index) { var option = document.createElement('option'); option.value = room.id; option.textContent = room.type + ' · Hasta ' + room.capacity + ' huéspedes · Opción ' + (index + 1); rooms.appendChild(option); });
            rooms.disabled = data.rooms.length === 0;
            status.textContent = data.rooms.length ? 'Hay habitaciones disponibles. Selecciona una para continuar.' : 'No hay disponibilidad para estas fechas. Prueba con otras fechas o comunícate con el hotel.';
        }).catch(function (error) { if (version === revision) status.textContent = error.message; })
        .then(function () { button.disabled = false; });
    });
    rooms.addEventListener('change', function () { submit.disabled = !rooms.value; });
    form.addEventListener('submit', function () { submit.disabled = true; submit.textContent = 'Registrando reserva…'; });
})();
</script>
