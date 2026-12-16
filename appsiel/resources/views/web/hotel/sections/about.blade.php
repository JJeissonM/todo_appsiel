<section class="hotel-section hotel-about" style="{{ $background }}">
    <div class="section-heading"><h1>{{ $record->titulo }}</h1><p>{{ $record->descripcion }}</p></div>
    @if($record->imagen && app('App\PaginaWeb\Services\HotelThemeService')->link($record->imagen))
        <img class="hotel-content-image" src="{{ app('App\PaginaWeb\Services\HotelThemeService')->link($record->imagen) }}" alt="{{ $record->titulo }}">
    @endif
    @if($record->resenia)<div class="hotel-copy">{!! $record->resenia !!}</div>@endif
    @if($record->mision || $record->vision || $record->valores)
        <div class="hotel-grid">
            @foreach(['mision'=>'Misión', 'vision'=>'Visión', 'valores'=>'Valores'] as $field=>$label)
                @if($record->$field)<article class="hotel-card"><h3>{{ $label }}</h3><div>{!! $record->$field !!}</div></article>@endif
            @endforeach
        </div>
    @endif
</section>
