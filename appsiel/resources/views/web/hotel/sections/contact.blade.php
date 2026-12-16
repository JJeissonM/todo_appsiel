<section class="hotel-section policy">
    <h1>Contáctenos</h1>
    <address class="contact-list">
        <h2>{{ $record->empresa }}</h2>
        @if($record->direccion)<p><strong>Dirección</strong><br>{{ $record->direccion }}<br>{{ $record->ciudad }}</p>@endif
        @if($record->telefono)<p><strong>Teléfono</strong><br><a href="tel:{{ preg_replace('/[^0-9+]/', '', $record->telefono) }}">{{ $record->telefono }}</a></p>@endif
        @if(filter_var($record->correo, FILTER_VALIDATE_EMAIL))<p><strong>Correo</strong><br><a href="mailto:{{ $record->correo }}">{{ $record->correo }}</a></p>@endif
    </address>
</section>
