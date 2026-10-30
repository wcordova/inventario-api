<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Códigos de barras</title>
  <style>
    @page { margin: 0.35in; }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
      font-size: 8px;
      color: #111;
    }
    .header {
      margin-bottom: 6px;
      border-bottom: 1px solid #222;
      padding-bottom: 4px;
    }
    .header td { vertical-align: middle; }
    .title { font-size: 11px; font-weight: bold; margin: 0; }
    .meta { color: #666; font-size: 7.5px; margin: 1px 0 0; }
    .grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .grid td {
      width: {{ number_format(100 / max(1, $cols), 4, '.', '') }}%;
      padding: 3px;
      vertical-align: top;
    }
    .cell {
      border: 1px solid #ccc;
      padding: 4px 3px 3px;
      text-align: center;
      height: 78px;
      overflow: hidden;
    }
    .cell img {
      display: block;
      margin: 0 auto 2px;
      max-width: 100%;
      height: 34px;
    }
    .sku {
      font-size: 9px;
      font-weight: bold;
      letter-spacing: 0.3px;
      margin: 0;
      word-break: break-all;
    }
    .name {
      font-size: 6.5px;
      color: #555;
      margin: 1px 0 0;
      line-height: 1.15;
      height: 15px;
      overflow: hidden;
    }
    .empty {
      border: 1px dashed #ddd;
      height: 78px;
    }
    .footer {
      margin-top: 6px;
      text-align: center;
      color: #999;
      font-size: 7px;
    }
  </style>
</head>
<body>
@php
  $chunks = collect($labels)->chunk($cols);
@endphp

  <table class="header">
    <tr>
      <td>
        <p class="title">Etiquetas · SKU / código de barras</p>
        <p class="meta">{{ count($labels) }} productos · {{ $cols }} columnas · hoja carta</p>
      </td>
      <td style="text-align: right;">
        <p class="meta">{{ $generated_at->format('d/m/Y H:i') }}</p>
      </td>
    </tr>
  </table>

  @if(count($labels) === 0)
    <p class="meta">No hay productos con SKU para los filtros seleccionados.</p>
  @else
    <table class="grid">
      @foreach($chunks as $row)
        <tr>
          @foreach($row as $label)
            <td>
              <div class="cell">
                @if($label['barcode'])
                  <img src="{{ $label['barcode'] }}" alt="{{ $label['sku'] }}">
                @else
                  <div style="height:34px;line-height:34px;color:#999;">—</div>
                @endif
                <p class="sku">{{ $label['sku'] }}</p>
                <p class="name">
                  {{ \Illuminate\Support\Str::limit($label['title'], 42) }}
                  @if(!empty($label['categorie']))
                    · {{ \Illuminate\Support\Str::limit($label['categorie'], 18) }}
                  @endif
                </p>
              </div>
            </td>
          @endforeach
          @for($i = $row->count(); $i < $cols; $i++)
            <td><div class="empty"></div></td>
          @endfor
        </tr>
      @endforeach
    </table>
  @endif

  <div class="footer">Code128 · valor = SKU del producto</div>
</body>
</html>
