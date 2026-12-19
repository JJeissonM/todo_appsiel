<div class="encabezado">
    @if($empresa)<div class="empresa">{{ $empresa }}</div>@endif
    <h1>Acumulados de nómina</h1>
    <p>{{ $periodo }}</p>
    @if($grupo)<p><strong>Grupo de empleados:</strong> {{ $grupo }}</p>@endif
    @if($agrupacion)<p><strong>Agrupación:</strong> {{ $agrupacion }}</p>@endif
</div>
