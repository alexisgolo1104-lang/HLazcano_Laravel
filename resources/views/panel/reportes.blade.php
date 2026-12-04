@extends('layouts.app')

@section('titulo', 'Reportes')

@push('estilos')
<style>
  .report-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}
  .report-tab{display:inline-flex;align-items:center;gap:7px;padding:10px 15px;border:1px solid var(--border);border-radius:9px;background:var(--surface);color:var(--text);font-weight:600;text-decoration:none}
  .report-tab:hover{background:var(--surf2)}
  .report-tab.active{background:var(--blue2);border-color:var(--blue2);color:#fff}
  .report-filters{display:flex;align-items:flex-end;flex-wrap:wrap;gap:12px}
  .report-filter{min-width:170px}
  .report-filter label{display:block;margin-bottom:6px}
  .report-actions{display:flex;gap:8px;margin-left:auto}
  .report-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px;margin:16px 0}
  .report-section{margin-top:16px}
  .report-section .card-title{display:flex;align-items:center;justify-content:space-between}
  .report-note{color:var(--muted);font-size:13px;margin:0 0 12px}
  @media(max-width:700px){.report-filter{flex:1 1 100%;min-width:0}.report-filters>.btn,.report-actions{width:100%}.report-actions .btn{flex:1}.report-summary{grid-template-columns:1fr 1fr}}
</style>
@endpush

@section('contenido')
@php
  $iconos = [
    'ventas' => '📊',
    'inventario' => '📦',
    'compras' => '📥',
    'egresos' => '💰',
    'clientes' => '👥',
    'general' => '📋',
  ];
@endphp
<nav class="report-tabs" aria-label="Tipo de reporte">
  @foreach ($reportTypes as $key => $label)
    <a class="report-tab {{ $filters['tipo'] === $key ? 'active' : '' }}"
       href="{{ route('reportes', ['tipo' => $key, 'periodo' => $filters['periodo'], 'agrupacion' => $filters['agrupacion']]) }}"
       role="tab" aria-selected="{{ $filters['tipo'] === $key ? 'true' : 'false' }}">
      <span aria-hidden="true">{{ $iconos[$key] }}</span>{{ $label }}
    </a>
  @endforeach
</nav>

<section class="card">
  <div class="report-filters">
    <form method="GET" action="{{ route('reportes') }}" class="report-filters">
      <input type="hidden" name="tipo" value="{{ $filters['tipo'] }}">
      <div class="report-filter">
        <label class="form-label" for="periodo">Periodo</label>
        <select class="form-control" id="periodo" name="periodo">
          @foreach ($periodos as $key => $label)
            <option value="{{ $key }}" @selected($filters['periodo'] === $key)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      @if ($filters['tipo'] !== 'inventario')
        <div class="report-filter">
          <label class="form-label" for="agrupacion">Agrupación</label>
          <select class="form-control" id="agrupacion" name="agrupacion">
            @foreach ($agrupaciones as $key => $label)
              <option value="{{ $key }}" @selected($filters['agrupacion'] === $key)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
      @else
        <input type="hidden" name="agrupacion" value="{{ $filters['agrupacion'] }}">
      @endif
      <button class="btn btn-primary" type="submit">Ver reporte</button>
    </form>

    <form method="GET" action="{{ route('reportes.exportar') }}" class="report-actions">
      <input type="hidden" name="tipo" value="{{ $filters['tipo'] }}">
      <input type="hidden" name="periodo" value="{{ $filters['periodo'] }}">
      <input type="hidden" name="agrupacion" value="{{ $filters['agrupacion'] }}">
      <button class="btn" type="submit" name="formato" value="pdf">↓ PDF</button>
      <button class="btn" type="submit" name="formato" value="xlsx">↓ Excel</button>
    </form>
  </div>
</section>

@if ($filters['tipo'] === 'inventario')
  <p class="report-note">El inventario muestra las existencias actuales; no varía con el periodo seleccionado.</p>
@endif

<div class="report-summary">
  @foreach ($report['resumen'] as $item)
    <article class="stat-card">
      <div class="stat-num">{{ $item['valor'] }}</div>
      <div class="stat-lbl">{{ $item['etiqueta'] }}</div>
    </article>
  @endforeach
</div>

@foreach ($report['secciones'] as $section)
  <section class="card report-section">
    <div class="card-title">{{ $section['titulo'] }} <span class="text-muted">{{ $report['periodo'] }}</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr>@foreach ($section['columnas'] as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
        <tbody>
          @forelse ($section['filas'] as $row)
            <tr>
              @foreach ($row as $index => $value)
                <td>
                  @php
                    $columnName = mb_strtolower($section['columnas'][$index] ?? '');
                    $isCurrency = in_array($columnName, ['total', 'subtotal', 'importe total', 'importe de ventas', 'precio de venta', 'valor de existencia', 'monto'], true);
                  @endphp
                  @if ($isCurrency && is_numeric($value))
                    ${{ number_format((float) $value, 2) }}
                  @else
                    {{ $value }}
                  @endif
                </td>
              @endforeach
            </tr>
          @empty
            <tr><td colspan="{{ count($section['columnas']) }}" class="text-muted">No hay registros para este periodo.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endforeach
@endsection
