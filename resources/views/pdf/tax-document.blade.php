<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $document->document_number }}</title>
    <style>
        @page { margin: 28px; }
        body { color: #171717; font-family: DejaVu Sans, sans-serif; font-size: 11px; line-height: 1.45; }
        h1, h2, p { margin: 0; }
        .header { border-bottom: 2px solid #111; padding-bottom: 16px; }
        .brand { font-size: 20px; font-weight: bold; }
        .document-title { float: right; text-align: right; }
        .document-title h1 { font-size: 21px; }
        .muted { color: #666; }
        .clear { clear: both; }
        .grid { width: 100%; margin-top: 18px; }
        .grid td { vertical-align: top; width: 50%; padding-right: 20px; }
        .label { color: #666; font-size: 9px; text-transform: uppercase; }
        .value { margin-bottom: 5px; }
        .box { border: 1px solid #ddd; border-radius: 6px; padding: 12px; }
        table.lines { border-collapse: collapse; margin-top: 22px; width: 100%; }
        .lines th { background: #f2f2f2; border-bottom: 1px solid #ccc; padding: 9px 7px; text-align: left; }
        .lines td { border-bottom: 1px solid #e5e5e5; padding: 10px 7px; }
        .right { text-align: right !important; }
        .totals { margin-left: auto; margin-top: 14px; width: 48%; }
        .totals td { padding: 4px 0; }
        .grand td { border-top: 2px solid #111; font-size: 13px; font-weight: bold; padding-top: 8px; }
        .footer { border-top: 1px solid #ddd; color: #666; font-size: 9px; margin-top: 35px; padding-top: 12px; }
    </style>
</head>
<body>
@php
    $issuer = $document->issuer_snapshot;
    $recipient = $document->recipient_snapshot;
    $item = $document->item_snapshot;
    $tax = $document->tax_snapshot;
    $payment = $document->payment_snapshot;
    $money = fn (int $paise) => 'INR '.number_format($paise / 100, 2);
    $taxRate = ((int) ($tax['gstBasisPoints'] ?? 0)) / 100;
@endphp

<div class="header">
    <div style="float:left">
        <div class="brand">{{ $issuer['tradeName'] ?? $issuer['name'] ?? 'Textile Design Hub' }}</div>
        <div class="muted">Digital textile marketplace</div>
    </div>
    <div class="document-title">
        <h1>{{ $document->document_type === 'bill_of_supply' ? 'Bill of Supply' : 'Tax Invoice' }}</h1>
        <div>{{ $document->document_number }}</div>
        <div class="muted">Issued {{ $document->issued_at?->format('d M Y') ?? now()->format('d M Y') }}</div>
    </div>
    <div class="clear"></div>
</div>

<table class="grid">
    <tr>
        <td>
            <div class="box">
                <div class="label">Supplier / issuer</div>
                <div class="value"><strong>{{ $issuer['name'] ?? 'Textile Design Hub' }}</strong></div>
                @if(!empty($issuer['tradeName']) && $issuer['tradeName'] !== ($issuer['name'] ?? null))<div>Trade name: {{ $issuer['tradeName'] }}</div>@endif
                @if(!empty($issuer['gstin']))<div>GSTIN: {{ $issuer['gstin'] }}</div>@endif
                @if(!empty($issuer['addressLine1']))<div>{{ $issuer['addressLine1'] }}</div>@endif
                @if(!empty($issuer['addressLine2']))<div>{{ $issuer['addressLine2'] }}</div>@endif
                @if(!empty($issuer['city']) || !empty($issuer['postalCode']))
                    <div>{{ implode(' - ', array_filter([$issuer['city'] ?? null, $issuer['postalCode'] ?? null])) }}</div>
                @endif
                @if(!empty($issuer['stateCode']))<div>State code: {{ $issuer['stateCode'] }}</div>@endif
            </div>
        </td>
        <td>
            <div class="box">
                <div class="label">Bill to</div>
                <div class="value"><strong>{{ $recipient['name'] ?? 'Buyer' }}</strong></div>
                @if(!empty($recipient['gstin']))<div>GSTIN: {{ $recipient['gstin'] }}</div>@endif
                @if(!empty($recipient['addressLine1']))<div>{{ $recipient['addressLine1'] }}</div>@endif
                @if(!empty($recipient['addressLine2']))<div>{{ $recipient['addressLine2'] }}</div>@endif
                @if(!empty($recipient['city']) || !empty($recipient['postalCode']))
                    <div>{{ implode(' - ', array_filter([$recipient['city'] ?? null, $recipient['postalCode'] ?? null])) }}</div>
                @endif
                @if(!empty($recipient['stateName']))<div>{{ $recipient['stateName'] }} ({{ $recipient['stateCode'] }})</div>@endif
            </div>
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
    <tr><th>Description</th><th>Qty</th><th class="right">Taxable value</th></tr>
    </thead>
    <tbody>
    <tr>
        <td>
            <strong>{{ $item['name'] ?? 'Marketplace purchase' }}</strong><br>
            <span class="muted">{{ ucfirst($item['type'] ?? '') }} ID: {{ $item['id'] ?? '' }}</span>
            @if(!empty($item['sac']))<br><span class="muted">SAC: {{ $item['sac'] }}</span>@endif
        </td>
        <td>1</td>
        <td class="right">{{ $money($document->subtotal_paise) }}</td>
    </tr>
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal</td><td class="right">{{ $money($document->subtotal_paise) }}</td></tr>
    @if($document->cgst_paise > 0)<tr><td>CGST ({{ $taxRate / 2 }}%)</td><td class="right">{{ $money($document->cgst_paise) }}</td></tr>@endif
    @if($document->sgst_paise > 0)<tr><td>SGST ({{ $taxRate / 2 }}%)</td><td class="right">{{ $money($document->sgst_paise) }}</td></tr>@endif
    @if($document->igst_paise > 0)<tr><td>IGST ({{ $taxRate }}%)</td><td class="right">{{ $money($document->igst_paise) }}</td></tr>@endif
    <tr class="grand"><td>Total paid</td><td class="right">{{ $money($document->total_paise) }}</td></tr>
</table>

<div class="clear"></div>
<div class="footer">
    Purchase: {{ $payment['purchaseId'] ?? '-' }} &nbsp; | &nbsp;
    Payment: {{ $payment['razorpayPaymentId'] ?? '-' }} &nbsp; | &nbsp;
    Place of supply: {{ $tax['buyerStateCode'] ?? '-' }}<br>
    This document is generated electronically from the immutable payment record.
</div>
</body>
</html>
