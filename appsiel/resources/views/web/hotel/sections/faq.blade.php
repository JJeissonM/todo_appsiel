<section class="hotel-section policy" style="{{ $background }}">
    <div class="section-heading"><h1>{{ $record->titulo }}</h1><div>{!! $record->descripcion !!}</div></div>
    @foreach($record->itempreguntas()->orderBy('id')->get() as $item)
        <details class="hotel-faq"><summary>{{ $item->pregunta }}</summary><div class="hotel-copy">{!! $item->respuesta !!}</div></details>
    @endforeach
</section>
