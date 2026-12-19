<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Acumulados de nómina</title>
    <style>
        @page { margin: 28pt 28pt 36pt; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #243342; margin: 0; }
        h1 { font-size: 16pt; margin: 0 0 5pt; color: #233d50; }
        h2 { font-size: 10pt; margin: 0 0 5pt; }
        p { margin: 3pt 0; }
        .empresa { font-size: 10pt; font-weight: bold; margin-bottom: 6pt; }
        .encabezado { border-bottom: 2pt solid #3b827b; padding-bottom: 10pt; margin-bottom: 12pt; }
        .nota { color: #566674; font-size: 7pt; margin: 5pt 0 9pt; }
        .bloque { page-break-before: always; }
        table { width: 100%; table-layout: fixed; border-collapse: collapse; }
        thead { display: table-header-group; }
        tfoot { display: table-row-group; }
        tr { page-break-inside: avoid; }
        th, td { padding: 5pt 4pt; border: 0.5pt solid #cbd5dc; vertical-align: middle; }
        th { background: #e7f0f0; color: #223d45; text-align: left; font-size: 7pt; word-wrap: break-word; }
        .descripcion { font-size: 6.5pt; font-weight: normal; display: block; margin-top: 3pt; }
        .texto { word-wrap: break-word; }
        .identificacion { display: block; color: #64727e; font-size: 7pt; margin-top: 3pt; }
        .numero { text-align: right; white-space: nowrap; font-size: 8pt; }
        .cantidad { display: block; color: #64727e; font-size: 7pt; margin-top: 3pt; }
        .alterna td { background: #f4f7f9; }
        .total td { background: #e0ebee; font-weight: bold; border-top: 1pt solid #688a98; }
        .resumen .numero { font-size: {{ $fuenteResumen }}pt; }
        .vacio { padding: 14pt; border: 1pt solid #cbd5dc; }
    </style>
</head>
<body>
@if(!$conceptos || !$filas)
    @include('nomina.reportes.partials.acumulados_pdf_encabezado')
    <p class="vacio">No hay movimientos de nómina para los filtros seleccionados.</p>
@elseif(!$detalla)
    @include('nomina.reportes.partials.acumulados_pdf_encabezado')
    <table class="resumen">
        <thead><tr><th style="width: {{ $anchoDescripcion-8 }}pt;">Concepto</th>
            @if($modo !== 'solo_cantidades')<th>Devengos</th><th>Deducciones</th><th>Neto</th>@endif
            @if($modo !== 'solo_valores')<th>Horas</th>@endif
        </tr></thead>
        <tbody>
        @foreach($conceptos as $i=>$concepto)
            <?php $celda = $totales[$concepto['id']]; ?>
            <tr class="{{ $i % 2 ? 'alterna' : '' }}">
                <td class="texto"><strong>{{ $concepto['codigo'] }}</strong> · {{ $concepto['nombre'] }}</td>
                @if($modo !== 'solo_cantidades')
                    <td class="numero">{{ number_format($celda['devengo'], 0, ',', '.') }}</td>
                    <td class="numero">{{ number_format($celda['deduccion'], 0, ',', '.') }}</td>
                    <td class="numero">{{ number_format($celda['devengo']-$celda['deduccion'], 0, ',', '.') }}</td>
                @endif
                @if($modo !== 'solo_valores')<td class="numero">{{ number_format($celda['horas'], 2, ',', '.') }}</td>@endif
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr class="total"><td>Total general</td>
            @if($modo !== 'solo_cantidades')
                <td class="numero">{{ number_format($totales['neto']['devengo'], 0, ',', '.') }}</td>
                <td class="numero">{{ number_format($totales['neto']['deduccion'], 0, ',', '.') }}</td>
                <td class="numero">{{ number_format($totales['neto']['devengo']-$totales['neto']['deduccion'], 0, ',', '.') }}</td>
            @endif
            @if($modo !== 'solo_valores')<td class="numero">{{ number_format($totales['neto']['horas'], 2, ',', '.') }}</td>@endif
        </tr></tfoot>
    </table>
@else
    @foreach($bloques as $indice=>$columnas)
        <div class="{{ $indice ? 'bloque' : '' }}">
            @include('nomina.reportes.partials.acumulados_pdf_encabezado')
            <!-- <h2>Detalle por empleado · Bloque { { $indice+1 }} de { { count($bloques) }}</h2>
            <p class="nota">Bloques del mismo listado; la identificación del empleado se repite para facilitar su lectura. Totales de devengos, deducciones y neto al final. Importes en COP; cantidades en horas.</p> -->
            <?php $anchoCelda = ($ancho-array_sum($identidad))/count($columnas); ?>
            <table>
                <thead><tr>
                    <th style="width: {{ $identidad[0]-8 }}pt;">Empleado / identificación</th>
                    @if($grupo === '')<th style="width: {{ $identidad[1]-8 }}pt;">Grupo de empleados</th>@endif
                    <th style="width: {{ end($identidad)-8 }}pt;">Cargo</th>
                    @foreach($columnas as $columna)
                        <th style="width: {{ $anchoCelda-8 }}pt; text-align:right;">
                            {{ $columna['codigo'] ?: $columna['nombre'] }}
                            @if($columna['codigo'])<span class="descripcion">{{ $columna['nombre'] }}</span>@endif
                        </th>
                    @endforeach
                </tr></thead>
                <tbody>
                @foreach($filas as $i=>$fila)
                    <tr class="{{ $i % 2 ? 'alterna' : '' }}">
                        <td class="texto">{{ $fila['empleado'] }}<span class="identificacion">{{ $fila['identificacion'] }}</span></td>
                        @if($grupo === '')<td class="texto">{{ $fila['grupo'] }}</td>@endif
                        <td class="texto">{{ $fila['cargo'] }}</td>
                        @foreach($columnas as $columna)
                            <?php $celda = $fila['celdas'][$columna['id']]; ?>
                            @include('nomina.reportes.partials.acumulados_pdf_valor')
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr class="total">
                    <td colspan="{{ count($identidad) }}">Total general</td>
                    @foreach($columnas as $columna)
                        <?php $celda = $totales[$columna['id']]; ?>
                        @include('nomina.reportes.partials.acumulados_pdf_valor')
                    @endforeach
                </tr></tfoot>
            </table>
        </div>
    @endforeach
@endif
</body>
</html>
