<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>{{ ($sale->state_sale == 1 ? 'Venta' : 'Cotización') }} #{{ $sale->id }}</title>
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 28px 32px;
      color: #1f2937;
      font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
      font-size: 11px;
      line-height: 1.45;
    }
    .muted { color: #6b7280; }
    .bold { font-weight: bold; }
    .right { text-align: right; }
    .center { text-align: center; }

    .header-table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
    .header-table td { vertical-align: middle; padding: 0; }
    .logo { max-height: 72px; max-width: 180px; }
    .doc-badge {
      display: inline-block;
      padding: 4px 10px;
      border-radius: 4px;
      background: {{ $sale->state_sale == 1 ? '#ecfdf5' : '#eff6ff' }};
      color: {{ $sale->state_sale == 1 ? '#047857' : '#1d4ed8' }};
      font-size: 10px;
      font-weight: bold;
      letter-spacing: 0.04em;
      text-transform: uppercase;
    }
    .doc-number { font-size: 18px; font-weight: bold; margin-top: 6px; color: #111827; }
    .company-name { font-size: 14px; font-weight: bold; color: #111827; margin: 0 0 4px; }
    .company-meta { color: #6b7280; font-size: 10px; margin: 0; line-height: 1.5; }

    .divider {
      border: 0;
      border-top: 1.5px solid #e5e7eb;
      margin: 14px 0;
    }
    .divider-strong {
      border: 0;
      border-top: 2px solid #111827;
      margin: 10px 0 16px;
    }

    .section-title {
      font-size: 10px;
      font-weight: bold;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #6b7280;
      margin: 0 0 8px;
    }

    .info-table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    .info-table td {
      vertical-align: top;
      padding: 3px 8px 3px 0;
      width: 50%;
    }
    .label { color: #6b7280; font-size: 9px; text-transform: uppercase; letter-spacing: 0.03em; }
    .value { color: #111827; font-size: 11px; margin-top: 1px; }

    .items {
      width: 100%;
      border-collapse: collapse;
      margin-top: 8px;
      margin-bottom: 16px;
    }
    .items thead th {
      text-align: left;
      font-size: 9px;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: #6b7280;
      border-bottom: 1.5px solid #d1d5db;
      padding: 8px 6px;
      background: #f9fafb;
    }
    .items thead th.right { text-align: right; }
    .items tbody td {
      padding: 9px 6px;
      border-bottom: 1px solid #f3f4f6;
      vertical-align: top;
    }
    .items tbody tr:nth-child(even) td { background: #fcfcfd; }
    .item-title { font-weight: bold; color: #111827; }
    .item-meta { color: #6b7280; font-size: 9px; margin-top: 2px; }

    .totals-wrap { width: 100%; border-collapse: collapse; margin-top: 8px; }
    .totals-wrap td { vertical-align: top; }
    .payment-box {
      width: 55%;
      padding: 10px 12px;
      background: #f9fafb;
      border: 1px solid #e5e7eb;
      border-radius: 4px;
    }
    .totals-box {
      width: 42%;
      margin-left: auto;
      border-collapse: collapse;
    }
    .totals-box td {
      padding: 5px 0;
      font-size: 11px;
    }
    .totals-box .total-row td {
      border-top: 1.5px solid #111827;
      padding-top: 8px;
      font-size: 13px;
      font-weight: bold;
      color: #111827;
    }
    .accent { color: #b91c1c; }

    .notes {
      margin-top: 22px;
      padding-top: 10px;
      border-top: 1px dashed #d1d5db;
      color: #4b5563;
      font-size: 10px;
    }
    .footer {
      margin-top: 28px;
      text-align: center;
      color: #9ca3af;
      font-size: 9px;
    }
  </style>
</head>
<body>
@php
  $docLabel = $sale->state_sale == 1 ? 'Venta' : 'Cotización';
  $tenantName = $tenant->name ?? ($tenant->subdomain ?? 'Empresa');
  $tenantNit = $tenant->nit ?? null;
  $tenantAddress = $tenant->direccion ?? null;
  $tenantEmail = $tenant->email ?? null;
  $tenantPhone = $tenant->phone ?? null;
@endphp

  <table class="header-table">
    <tr>
      <td style="width: 55%;">
        @if($logo_src)
          <img class="logo" src="{{ $logo_src }}" alt="{{ $tenantName }}">
        @else
          <p class="company-name">{{ $tenantName }}</p>
        @endif
        <p class="company-name" style="margin-top: 8px;">{{ $tenantName }}</p>
        <p class="company-meta">
          @if($tenantNit) NIT: {{ $tenantNit }}<br>@endif
          @if($tenantAddress) {{ $tenantAddress }}<br>@endif
          @if($tenantEmail) {{ $tenantEmail }}@endif
          @if($tenantEmail && $tenantPhone) · @endif
          @if($tenantPhone) {{ $tenantPhone }}@endif
        </p>
      </td>
      <td class="right" style="width: 45%;">
        <span class="doc-badge">{{ $docLabel }}</span>
        <div class="doc-number">#{{ $sale->id }}</div>
        <p class="muted" style="margin: 6px 0 0;">
          Fecha: <strong>{{ $sale->created_at->format('d/m/Y') }}</strong>
          @if($sale->created_at)
            <br><span style="font-size: 10px;">{{ $sale->created_at->format('h:i A') }}</span>
          @endif
        </p>
      </td>
    </tr>
  </table>

  <hr class="divider-strong">

  <p class="section-title">Datos del cliente</p>
  <table class="info-table">
    <tr>
      <td>
        <div class="label">Cliente</div>
        <div class="value bold">{{ $sale->client->full_name }}</div>
      </td>
      <td>
        <div class="label">{{ $sale->client->type_document }}</div>
        <div class="value">{{ $sale->client->n_document }}</div>
      </td>
    </tr>
    <tr>
      <td>
        <div class="label">Tipo</div>
        <div class="value">{{ $sale->client->type_client == 1 ? 'Cliente final' : 'Cliente empresa' }}</div>
      </td>
      <td>
        <div class="label">Teléfono</div>
        <div class="value">{{ $sale->client->phone ?: '—' }}</div>
      </td>
    </tr>
    <tr>
      <td colspan="2">
        <div class="label">Dirección</div>
        <div class="value">{{ $sale->client->address ?: '—' }}</div>
      </td>
    </tr>
  </table>

  <hr class="divider">

  <p class="section-title">Atención</p>
  <table class="info-table">
    <tr>
      <td>
        <div class="label">Sucursal</div>
        <div class="value">{{ $sale->sucursale->name ?? '—' }}</div>
        <div class="muted" style="font-size: 10px;">{{ $sale->sucursale->address ?? '' }}</div>
      </td>
      <td>
        <div class="label">Vendedor</div>
        <div class="value">{{ trim(($sale->user->name ?? '').' '.($sale->user->surname ?? '')) }}</div>
        <div class="muted" style="font-size: 10px;">{{ $sale->user->phone ?? '' }}</div>
      </td>
    </tr>
  </table>

  <hr class="divider">

  <p class="section-title">Detalle</p>
  <table class="items">
    <thead>
      <tr>
        <th style="width: 48px;">Cant.</th>
        <th>Descripción</th>
        <th class="right" style="width: 95px;">Subtotal</th>
        <th class="right" style="width: 95px;">Total</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($sale->sale_details as $sale_detail)
        <tr>
          <td>{{ $sale_detail->quantity }}</td>
          <td>
            <div class="item-title">{{ $sale_detail->product->title ?? 'Producto' }}</div>
            <div class="item-meta">
              @if(optional($sale_detail->product->product_categorie)->title)
                {{ $sale_detail->product->product_categorie->title }}
              @endif
              @if($sale_detail->description)
                @if(optional($sale_detail->product->product_categorie)->title) · @endif
                {{ $sale_detail->description }}
              @endif
            </div>
          </td>
          <td class="right">{{ number_format((float) $sale_detail->subtotal, 2) }} GTQ</td>
          <td class="right bold">{{ number_format((float) $sale_detail->total, 2) }} GTQ</td>
        </tr>
      @empty
        <tr>
          <td colspan="4" class="center muted">Sin detalle</td>
        </tr>
      @endforelse
    </tbody>
  </table>

  <table class="totals-wrap">
    <tr>
      <td style="width: 55%; padding-right: 12px;">
        <div class="payment-box">
          <div class="label">Método de pago</div>
          <div class="value" style="margin-top: 4px;">
            @if ($sale->first_payment)
              {{ $sale->first_payment->method_payment }}
              — {{ number_format((float) $sale->first_payment->amount, 2) }} GTQ
            @else
              —
            @endif
          </div>
          <div class="label" style="margin-top: 10px;">Fecha de entrega</div>
          <div class="value" style="margin-top: 4px;">
            {{ $sale->date_validation ? \Carbon\Carbon::parse($sale->date_validation)->format('d/m/Y h:i A') : '—' }}
          </div>
        </div>
      </td>
      <td style="width: 45%;">
        <table class="totals-box">
          <tr>
            <td class="muted">Descuento</td>
            <td class="right">− {{ number_format((float) $sale->discount, 2) }} GTQ</td>
          </tr>
          <tr>
            <td class="muted">Adelantado</td>
            <td class="right">{{ number_format((float) $sale->paid_out, 2) }} GTQ</td>
          </tr>
          <tr>
            <td class="muted">Saldo</td>
            <td class="right">{{ number_format((float) $sale->debt, 2) }} GTQ</td>
          </tr>
          <tr class="total-row">
            <td>Total</td>
            <td class="right accent">{{ number_format((float) $sale->total, 2) }} GTQ</td>
          </tr>
        </table>
      </td>
    </tr>
  </table>

  @if($sale->description)
    <div class="notes">
      <span class="bold">Anotaciones:</span> {{ $sale->description }}
    </div>
  @endif

  <div class="footer">
    Documento generado automáticamente · {{ $tenantName }} · {{ now()->format('d/m/Y H:i') }}
  </div>
</body>
</html>
