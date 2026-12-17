<style>
    @page {
        margin: 22px;
    }

    body {
        font-family: DejaVu Sans, sans-serif;
        font-size: 8pt;
        line-height: 1.15;
        color: #222;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    .tabla-balance {
        table-layout: fixed;
        font-size: 8pt;
    }

    .tabla-balance th,
    .tabla-balance td {
        /*padding: 3px 1px;*/
        border-bottom: 1px solid #e5e7eb;
        word-wrap: break-word;
    }

    .tabla-balance th {
        font-weight: bold;
    }

    thead {
        display: table-header-group;
    }

    tr {
        page-break-inside: avoid;
    }

    .num {
        text-align: right;
    }

    .entradas {
        background: #e5f3e9;
        color: #20633c;
    }

    .salidas {
        background: #fbe8ea;
        color: #992b31;
    }

    .balance {
        background: #e5ebf7;
        color: #20633c;
    }

    .negative {
        color: #bf3030;
    }

    .positive {
        color: #20633c;
    }

    .muted {
        color: #555;
    }

    .block {
        page-break-before: always;
    }

    h3 {
        text-align: center;
        margin: 12px 0;
        font-size: 12pt;
    }

    h4 {
        margin: 14px 0 7px;
        font-size: 10pt;
    }

    .conventions td {
        padding: 4px;
        border-bottom: 1px solid #eee;
    }

    .headempresa,
    .headdoc {
        padding: 6px;
    }

    .document-header>tbody>tr>td {
        vertical-align: top;
        border: 1px solid #bbb;
    }

</style>
<table class="document-header" style="width: 100%; border-collapse: collapse;">
    <tr>
        <td width="55%" style="vertical-align:top; border:1px solid #bbb;">
            <div class="headempresa">
                @include( 'core.dis_formatos.plantillas.banner_logo_datos_empresa', [ 'vista' => 'show', 'tamano_letra' => 12, 'alto_logo' => 65, 'ancho_logo' => 90 ] )
            </div>
        </td>
        <td style="vertical-align:top; border:1px solid #bbb;">
            <div class="headdoc">
                <b style="font-size: 11pt; text-align: center; display: block;">{{ $doc_encabezado->documento_transaccion_descripcion }}</b>
                <br />
                <b>Documento:</b> {{ $doc_encabezado->documento_transaccion_prefijo_consecutivo }}
                <br />
                <b>Fecha:</b> {{ $doc_encabezado->fecha }}
                <br />
                @if( !empty($datos_balance['turno']) )
                <b>Apertura turno:</b> {{ \App\Support\ReportTimeFormatter::dateTime($datos_balance['turno']['opening_at']) }}
                <br />
                <b>Cierre turno:</b> {{ \App\Support\ReportTimeFormatter::dateTime($datos_balance['turno']['closing_at']) }}
                <br />
                @endif
                <b>Bodega:</b> {{ $doc_encabezado->bodega_descripcion }}
            </div>
        </td>
    </tr>
</table>


@php
$presentation = \App\Inventarios\Services\PhysicalBalancePresentation::prepare($datos_balance);
$format = function ($value) {
if ((float)$value == 0.0) return '0';
$decimals = 1;
return rtrim(rtrim(number_format($value, $decimals, ',', '.'), '0'), ',');
};
@endphp
@foreach($presentation['blocks'] as $blockIndex => $columns)
<div class="{{ $blockIndex > 0 ? 'block' : '' }}">
    <h3>Balance de inventarios</h3>
    @php
        $entries = count(array_filter($columns, function ($column) { return $column->tipo === 'entradas'; }));
        $exits = count($columns) - $entries;
        $numberWidth = 60 / (count($columns) + 4);
    @endphp
    <p class="muted"> {{ empty($datos_balance['turno']) ? '' : 'Período:' . $datos_balance['fecha_desde'] . '   a ' . $datos_balance['fecha_hasta'] . ' · Turno operativo' }}</p>
    @if(count($presentation['blocks']) > 1)
    <p class="muted">Bloque {{ $blockIndex + 1 }} de {{ count($presentation['blocks']) }}. Los saldos incluyen todos los motivos, también los de otros bloques.</p>
    @endif
    <table class="tabla-balance">
        <colgroup>
            <col style="width:5%">
            <col style="width:35%">
            @for($n = 0; $n < count($columns) + 4; $n++) 
                <col style="width:{{ $numberWidth }}%">
            @endfor
        </colgroup>
        <thead>
            <tr>
                <th colspan="3"></th>
                @if($entries)<th colspan="{{ $entries }}" class="entradas">ENTRADAS (+)</th>@endif
                @if($exits)<th colspan="{{ $exits }}" class="salidas">SALIDAS (−)</th>@endif
                <th colspan="3" class="balance">BALANCE</th>
            </tr>
            <tr>
                <th>Cód.</th>
                <th style="text-align:left">Prod.</th>
                <th class="num">Ini.</th>
                @foreach($columns as $column)<th class="num">{{ $column->sigla }}</th>@endforeach
                <th class="num">Final</th>
                <th class="num">I.F.</th>
                <th class="num">Dif.</th>
            </tr>
        </thead>
        <tbody>
            @forelse($datos_balance['items'] as $item)
            <tr>
                <td align="center">{{ $item->id }}</td>
                <td>{{ $item->descripcion }} <span class="muted">({{ $item->unidad_medida1 }})</span></td>
                <td class="num">{{ $format($item->saldo_ini) }}</td>
                @foreach($columns as $column)
                    @php 
                        $values = $item->{$column->tipo . '_por_motivo'}; //dd($column, $values,$datos_balance); 
                    @endphp
                    <td class="num"> {{ $format($values[$column->id] ?? 0) }}</td>
                @endforeach
                <td class="num {{ $item->saldo_fin < 0 ? 'negative' : '' }}"><b>{{ $format($item->saldo_fin) }}</b></td>
                <td class="num"><b>{{ $format($item->cantidad_if) }}</b></td>
                <td class="num {{ $item->diferencia < 0 ? 'negative' : 'positive' }}">{{ $item->diferencia > 0 ? '+' : '' }}{{ $format($item->diferencia) }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="{{ count($columns) + 6 }}">Sin productos en este inventario físico.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endforeach

<p style="border: 1px solid #ccc; padding: 10px;"><b>Detalle:</b> {{ strip_tags($doc_encabezado->descripcion) }}</p>
<h4>Tabla de convenciones</h4>
<table class="conventions">
    <thead>
        <tr>
            <th style="width:14%">Tipo</th>
            <th style="width:14%">Sigla</th>
            <th align="left">Descripción del motivo</th>
        </tr>
    </thead>
    <tbody>
        @foreach($presentation['columns'] as $column)
        <tr>
            <td class="{{ $column->tipo }}">{{ $column->tipo === 'entradas' ? 'Entrada' : 'Salida' }}</td>
            <td align="center">{{ $column->sigla }}</td>
            <td>{{ $column->descripcion }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
<p class="muted"><b>Ini.:</b> saldo inicial · <b>Final</b>: saldo del sistema · <b>I.F.</b>: conteo físico · <b>Dif.</b>: diferencia.</p>
<p>
    <b>Fórmulas</b>
    <br>Final = Inicial + Entradas + Salidas (con su signo). 
    <br>Diferencia = I.F. − Final. 
    <br> <i>Las cantidades conservan su signo registrado. No se suman productos con unidades diferentes.</i>
</p>
