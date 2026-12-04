<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <style>
    @page{margin:28px 30px}
    body{font-family:DejaVu Sans,sans-serif;color:#172033;font-size:10px}
    h1{font-size:20px;margin:0 0 5px}
    h2{font-size:13px;margin:20px 0 8px}
    .periodo{color:#5d6678;margin-bottom:16px}
    .resumen{width:100%;border-collapse:collapse;margin-bottom:18px}
    .resumen td{width:25%;padding:8px;border:1px solid #d8deea}
    .etiqueta{display:block;color:#5d6678;font-size:9px;margin-bottom:4px}
    .valor{font-size:14px;font-weight:bold}
    table.detalle{width:100%;border-collapse:collapse}
    .detalle th,.detalle td{padding:6px 5px;border:1px solid #d8deea;text-align:left}
    .detalle th{background:#edf1f8;font-size:9px}
    .detalle tr{page-break-inside:avoid}
    .vacio{color:#5d6678}
  </style>
</head>
<body>
  <h1>{{ $report['titulo'] }}</h1>
  <div class="periodo">Periodo: {{ $report['periodo'] }}</div>

  <table class="resumen">
    <tr>
      @foreach ($report['resumen'] as $item)
        <td><span class="etiqueta">{{ $item['etiqueta'] }}</span><span class="valor">{{ $item['valor'] }}</span></td>
        @if (($loop->iteration % 4) === 0 && ! $loop->last)</tr><tr>@endif
      @endforeach
    </tr>
  </table>

  @foreach ($report['secciones'] as $section)
    <h2>{{ $section['titulo'] }}</h2>
    <table class="detalle">
      <thead><tr>@foreach ($section['columnas'] as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
      <tbody>
        @forelse ($section['filas'] as $row)
          <tr>
            @foreach ($row as $index => $value)
              @php
                $columnName = mb_strtolower($section['columnas'][$index] ?? '');
                $isCurrency = in_array($columnName, ['total', 'subtotal', 'importe total', 'importe de ventas', 'precio de venta', 'valor de existencia', 'monto'], true);
              @endphp
              <td>{{ $isCurrency && is_numeric($value) ? '$'.number_format((float) $value, 2) : $value }}</td>
            @endforeach
          </tr>
        @empty
          <tr><td class="vacio" colspan="{{ count($section['columnas']) }}">No hay registros para este periodo.</td></tr>
        @endforelse
      </tbody>
    </table>
  @endforeach
</body>
</html>
