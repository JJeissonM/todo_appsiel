<section class="hotel-section" style="{{ $background }}">
    <div class="section-heading"><h2>{{ $record->titulo }}</h2><p>{{ $record->descripcion }}</p></div>
    <div class="hotel-grid">
        @foreach($record->itemservicios()->orderBy('id')->get() as $index=>$item)
            <article class="hotel-card">
                @if($record->disposicion === 'IMAGEN' && $item->icono && app('App\PaginaWeb\Services\HotelThemeService')->link($item->icono))
                    <img class="hotel-content-image" src="{{ app('App\PaginaWeb\Services\HotelThemeService')->link($item->icono) }}" alt="{{ $item->titulo }}">
                @elseif($record->disposicion === 'ICONO' && $item->icono && preg_match('/^[a-z0-9 -]+$/i', $item->icono))
                    <i class="card-index {{ $item->icono }}" aria-hidden="true"></i>
                @else
                    <span class="card-index" aria-hidden="true">{{ sprintf('%02d', $index + 1) }}</span>
                @endif
                <h3>{{ $item->titulo }}</h3><div class="hotel-copy">{!! $item->descripcion !!}</div>
                @if($item->url && app('App\PaginaWeb\Services\HotelThemeService')->link($item->url))
                    <a class="hotel-button" href="{{ app('App\PaginaWeb\Services\HotelThemeService')->link($item->url) }}">Ver más</a>
                @endif
            </article>
        @endforeach
    </div>
</section>
