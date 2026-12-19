<td class="numero">
    @if($modo !== 'solo_cantidades'){{ number_format($celda['devengo']-$celda['deduccion'], 0, ',', '.') }}@endif
    @if($modo !== 'solo_valores')<span class="cantidad">{{ number_format($celda['horas'], 2, ',', '.') }} h</span>@endif
</td>
