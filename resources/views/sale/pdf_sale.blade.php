<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>{{ ($sale->state_sale == 1 ? 'Venta' : 'Cotización') }} #{{ $sale->id }}</title>
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 16px 18px;
      color: #111;
      font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
      font-size: 9px;
      line-height: 1.3;
    }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .right { text-align: right; }
    .center { text-align: center; }
    .muted { color: #777; }
    .bold { font-weight: bold; }
    .nowrap { white-space: nowrap; }

    .top td { padding: 0; vertical-align: middle; }
    .logo { max-height: 42px; max-width: 120px; }
    .brand {
      font-size: 12px;
      font-weight: bold;
      margin: 0;
      line-height: 1.2;
    }
    .brand-meta { margin: 1px 0 0; color: #666; font-size: 8px; }
    .doc-title {
      font-size: 11px;
      font-weight: bold;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      margin: 0;
    }
    .doc-id { font-size: 14px; font-weight: bold; margin: 2px 0 0; }
    .doc-date { margin: 2px 0 0; color: #666; font-size: 8px; }

    .rule {
      border: 0;
      border-top: 1px solid #111;
      margin: 8px 0;
    }
    .rule-light {
      border: 0;
      border-top: 1px solid #ddd;
      margin: 6px 0;
    }

    .meta td { padding: 1px 8px 1px 0; }
    .meta .k { color: #888; font-size: 7.5px; text-transform: uppercase; letter-spacing: 0.3px; }
    .meta .v { font-size: 9px; margin-top: 0; }

    .items { margin-top: 4px; }
    .items thead th {
      font-size: 7.5px;
      text-transform: uppercase;
      letter-spacing: 0.3px;
      color: #555;
      border-bottom: 1px solid #111;
      padding: 3px 4px;
      text-align: left;
      font-weight: bold;
    }
    .items thead th.right { text-align: right; }
    .items tbody td {
      padding: 3px 4px;
      border-bottom: 1px solid #eee;
      font-size: 8.5px;
      vertical-align: middle;
    }
    .items tbody tr:last-child td { border-bottom: 1px solid #ccc; }
    .prod { font-weight: bold; }
    .prod-sub { color: #777; font-size: 7.5px; }

    .foot { margin-top: 6px; }
    .foot td { vertical-align: top; }
    .pay { font-size: 8px; color: #444; line-height: 1.4; padding-right: 10px; }
    .totals { width: 190px; margin-left: auto; }
    .totals td { padding: 1.5px 0; font-size: 8.5px; }
    .totals .sum td {
      border-top: 1px solid #111;
      padding-top: 4px;
      font-size: 11px;
      font-weight: bold;
    }

    .notes {
      margin-top: 8px;
      padding-top: 4px;
      border-top: 1px dashed #ccc;
      font-size: 8px;
      color: #555;
    }
    .footer {
      margin-top: 10px;
      text-align: center;
      color: #aaa;
      font-size: 7px;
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
  $ivaTotal = (float) ($sale->igv ?? $sale->sale_details->sum('igv'));
  $subtotalNeto = (float) ($sale->subtotal ?? $sale->sale_details->sum('subtotal'));
  $seller = trim(($sale->user->name ?? '').' '.($sale->user->surname ?? ''));
@endphp

  <table class="top">
    <tr>
      <td style="width: 58%;">
        @if($logo_src)
          <img class="logo" src="{{ $logo_src }}" alt="{{ $tenantName }}">
        @endif
        <p class="brand">{{ $tenantName }}</p>
        <p class="brand-meta">
          @if($tenantNit) NIT {{ $tenantNit }}@endif
          @if($tenantNit && ($tenantAddress || $tenantPhone || $tenantEmail)) · @endif
          @if($tenantAddress){{ $tenantAddress }}@endif
          @if($tenantAddress && ($tenantPhone || $tenantEmail)) · @endif
          @if($tenantPhone){{ $tenantPhone }}@endif
          @if($tenantPhone && $tenantEmail) · @endif
          @if($tenantEmail){{ $tenantEmail }}@endif
        </p>
      </td>
      <td class="right" style="width: 42%;">
        <p class="doc-title">{{ $docLabel }}</p>
        <div class="doc-id">#{{ $sale->id }}</div>
        <p class="doc-date">{{ $sale->created_at->format('d/m/Y H:i') }}</p>
      </td>
    </tr>
  </table>

  <hr class="rule">

  <table class="meta">
    <tr>
      <td style="width: 34%;">
        <div class="k">Cliente</div>
        <div class="v bold">{{ $sale->client->full_name }}</div>
        <div class="v muted">{{ $sale->client->type_client == 1 ? 'Final' : 'Empresa' }}</div>
      </td>
      <td style="width: 22%;">
        <div class="k">{{ $sale->client->type_document }}</div>
        <div class="v">{{ $sale->client->n_document }}</div>
        <div class="v muted">{{ $sale->client->phone ?: '—' }}</div>
      </td>
      <td style="width: 22%;">
        <div class="k">Sucursal</div>
        <div class="v">{{ $sale->sucursale->name ?? '—' }}</div>
      </td>
      <td style="width: 22%;">
        <div class="k">Vendedor</div>
        <div class="v">{{ $seller ?: '—' }}</div>
      </td>
    </tr>
    @if($sale->client->address)
      <tr>
        <td colspan="4" style="padding-top: 3px;">
          <span class="k">Dir.</span>
          <span class="v">{{ $sale->client->address }}</span>
        </td>
      </tr>
    @endif
  </table>

  <hr class="rule-light">

  <table class="items">
    <thead>
      <tr>
        <th style="width: 18px;">#</th>
        <th>Producto</th>
        <th class="right" style="width: 28px;">Cant</th>
        <th class="right" style="width: 58px;">P. unit</th>
        <th class="right" style="width: 48px;">Desc</th>
        <th class="right" style="width: 52px;">IVA</th>
        <th class="right" style="width: 62px;">Total</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($sale->sale_details as $i => $d)
        @php $ivaRate = optional($d->product)->importe_iva; @endphp
        <tr>
          <td class="muted">{{ $i + 1 }}</td>
          <td>
            <span class="prod">{{ $d->product->title ?? 'Producto' }}</span>
            @if(optional($d->product)->sku || $ivaRate !== null || $d->description)
              <div class="prod-sub">
                @if(optional($d->product)->sku){{ $d->product->sku }}@endif
                @if(optional($d->product)->sku && $ivaRate !== null) · @endif
                @if($ivaRate !== null)IVA {{ number_format((float) $ivaRate, 0) }}%@endif
                @if($d->description)
                  @if(optional($d->product)->sku || $ivaRate !== null) · @endif
                  {{ $d->description }}
                @endif
              </div>
            @endif
          </td>
          <td class="right">{{ $d->quantity }}</td>
          <td class="right nowrap">{{ number_format((float) $d->price_unit, 2) }}</td>
          <td class="right nowrap">{{ number_format((float) $d->discount, 2) }}</td>
          <td class="right nowrap">{{ number_format((float) $d->igv, 2) }}</td>
          <td class="right nowrap bold">{{ number_format((float) $d->total, 2) }}</td>
        </tr>
      @empty
        <tr>
          <td colspan="7" class="center muted">Sin detalle</td>
        </tr>
      @endforelse
    </tbody>
  </table>

  <table class="foot">
    <tr>
      <td style="width: 58%;">
        <div class="pay">
          <span class="bold">Pago:</span>
          @if ($sale->first_payment)
            {{ $sale->first_payment->method_payment }}
            {{ number_format((float) $sale->first_payment->amount, 2) }} GTQ
          @else
            —
          @endif
          <br>
          <span class="bold">Entrega:</span>
          {{ $sale->date_validation ? \Carbon\Carbon::parse($sale->date_validation)->format('d/m/Y H:i') : '—' }}
        </div>
      </td>
      <td style="width: 42%;">
        <table class="totals">
          <tr>
            <td class="muted">Subtotal</td>
            <td class="right">{{ number_format($subtotalNeto, 2) }}</td>
          </tr>
          <tr>
            <td class="muted">IVA</td>
            <td class="right">{{ number_format($ivaTotal, 2) }}</td>
          </tr>
          <tr>
            <td class="muted">Descuento</td>
            <td class="right">−{{ number_format((float) $sale->discount, 2) }}</td>
          </tr>
          <tr class="sum">
            <td>Total GTQ</td>
            <td class="right">{{ number_format((float) $sale->total, 2) }}</td>
          </tr>
          <tr>
            <td class="muted">Adelanto</td>
            <td class="right">{{ number_format((float) $sale->paid_out, 2) }}</td>
          </tr>
          <tr>
            <td class="muted">Saldo</td>
            <td class="right bold">{{ number_format((float) $sale->debt, 2) }}</td>
          </tr>
        </table>
      </td>
    </tr>
  </table>

  @if($sale->description)
    <div class="notes"><span class="bold">Nota:</span> {{ $sale->description }}</div>
  @endif

  <div class="footer">{{ $tenantName }} · {{ now()->format('d/m/Y H:i') }}</div>
</body>
</html>
