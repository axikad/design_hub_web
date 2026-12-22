<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $document->document_number }}</title>
    <style>
        @page { margin: 28px; }
        * { box-sizing: border-box; }
        body { color: #111827; font-family: DejaVu Sans, sans-serif; font-size: 9px; line-height: 1.35; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #9ca3af; padding: 6px; vertical-align: top; }
        th { background: #f3f4f6; text-align: left; }
        .header td { border: 0; padding: 0 0 14px; }
        .title { font-size: 18px; font-weight: bold; text-align: right; }
        .muted { color: #6b7280; }
        .party { table-layout: fixed; }
        .party td { width: 50%; }
        .name { font-size: 11px; font-weight: bold; }
        .items { margin-top: 14px; }
        .right { text-align: right; }
        .center { text-align: center; }
        .totals { margin-left: auto; margin-top: 12px; width: 48%; }
        .totals td:first-child { font-weight: bold; }
        .signature { margin-top: 28px; table-layout: fixed; }
        .signature td { border: 0; width: 50%; }
        .signature img { height: 55px; max-width: 180px; object-fit: contain; }
        .footer { border-top: 1px solid #d1d5db; color: #6b7280; font-size: 8px; margin-top: 26px; padding-top: 8px; }
        .test-banner { background: #fff3cd; border: 2px solid #b45309; color: #92400e; font-size: 12px; font-weight: bold; margin-bottom: 12px; padding: 7px; text-align: center; }
    </style>
</head>
<body>
@php
    $issuer = $document->issuer_snapshot_encrypted ?? [];
    $recipient = $document->recipient_snapshot_encrypted ?? [];
    $tax = $document->tax_snapshot ?? [];
    $isInvoice = $document->document_type === 'creator_tax_invoice';
    $money = fn (int $paise) => number_format($paise / 100, 2);
    $gstRate = ((int) ($tax['gstBasisPoints'] ?? 0)) / 100;
@endphp

@if($document->payment_environment === 'test')
    <div class="test-banner">TEST DOCUMENT — NOT FOR TAX OR ACCOUNTING USE</div>
@endif

<table class="header"><tr>
    <td><div class="name">{{ $issuer['tradeName'] ?? $issuer['name'] ?? 'Creator' }}</div><div class="muted">Creator settlement document generated through Textile Design Hub</div></td>
    <td class="title">{{ $isInvoice ? 'Tax Invoice' : 'Settlement Statement' }}</td>
</tr></table>

<table class="party">
    <tr>
        <th>{{ $isInvoice ? 'Supplier (Creator)' : 'Creator' }}</th>
        <th>{{ $isInvoice ? 'Recipient' : 'Marketplace' }}</th>
    </tr>
    <tr>
        <td>
            <div class="name">{{ $issuer['name'] ?? '-' }}</div>
            @if(!empty($issuer['tradeName']))<div>{{ $issuer['tradeName'] }}</div>@endif
            <div>{{ implode(', ', array_filter([$issuer['addressLine1'] ?? null, $issuer['addressLine2'] ?? null])) }}</div>
            <div>{{ implode(' - ', array_filter([$issuer['city'] ?? null, $issuer['postalCode'] ?? null])) }}</div>
            <div>State code: {{ $issuer['stateCode'] ?? '-' }}</div>
            @if($isInvoice)<div>GSTIN: <strong>{{ $issuer['gstin'] ?? '-' }}</strong></div>@endif
        </td>
        <td>
            <div class="name">{{ $recipient['name'] ?? 'Textile Design Hub' }}</div>
            @if(!empty($recipient['tradeName']))<div>{{ $recipient['tradeName'] }}</div>@endif
            <div>{{ implode(', ', array_filter([$recipient['addressLine1'] ?? null, $recipient['addressLine2'] ?? null])) }}</div>
            <div>{{ implode(' - ', array_filter([$recipient['city'] ?? null, $recipient['postalCode'] ?? null])) }}</div>
            <div>State code: {{ $recipient['stateCode'] ?? '-' }}</div>
            @if($isInvoice)<div>GSTIN: <strong>{{ $recipient['gstin'] ?? '-' }}</strong></div>@endif
        </td>
    </tr>
</table>

<table style="margin-top:10px">
    <tr><th>Document number</th><td>{{ $document->document_number }}</td><th>Settlement period</th><td>{{ $document->period_start->format('d M Y') }} – {{ $document->period_end->format('d M Y') }}</td></tr>
    <tr><th>Generated</th><td>{{ ($document->generated_at ?? now())->format('d M Y') }}</td><th>Environment</th><td>{{ strtoupper($document->payment_environment) }}</td></tr>
</table>

<table class="items">
    <thead><tr>
        <th style="width:4%">#</th><th>Description</th><th style="width:10%">SAC</th><th class="right" style="width:14%">Supply value</th>
        @if($isInvoice)<th class="right" style="width:12%">CGST</th><th class="right" style="width:12%">SGST</th><th class="right" style="width:12%">IGST</th>@endif
        <th class="right" style="width:14%">Total</th>
    </tr></thead>
    <tbody>
    @foreach($document->items as $item)
        <tr>
            <td class="center">{{ $loop->iteration }}</td>
            <td>{{ $item->item_name }}<div class="muted">{{ ucfirst($item->item_type) }} · {{ $item->item_public_id }}</div></td>
            <td>{{ $item->sac ?? '-' }}</td>
            <td class="right">{{ $money($item->supply_paise) }}</td>
            @if($isInvoice)<td class="right">{{ $money($item->cgst_paise) }}</td><td class="right">{{ $money($item->sgst_paise) }}</td><td class="right">{{ $money($item->igst_paise) }}</td>@endif
            <td class="right">{{ $money($item->total_paise) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>Creator supply value</td><td class="right">INR {{ $money($document->subtotal_paise) }}</td></tr>
    @if($isInvoice && $document->cgst_paise > 0)<tr><td>CGST ({{ number_format($gstRate / 2, 2) }}%)</td><td class="right">INR {{ $money($document->cgst_paise) }}</td></tr>@endif
    @if($isInvoice && $document->sgst_paise > 0)<tr><td>SGST ({{ number_format($gstRate / 2, 2) }}%)</td><td class="right">INR {{ $money($document->sgst_paise) }}</td></tr>@endif
    @if($isInvoice && $document->igst_paise > 0)<tr><td>IGST ({{ number_format($gstRate, 2) }}%)</td><td class="right">INR {{ $money($document->igst_paise) }}</td></tr>@endif
    <tr><td>Total creator payout</td><td class="right"><strong>INR {{ $money($document->total_paise) }}</strong></td></tr>
</table>

<table class="signature"><tr>
    <td><div class="muted">This document is generated from immutable sale-earning snapshots. It does not modify buyer invoices or historical transaction values.</div></td>
    <td class="right">
        @if($isInvoice && $signatureDataUri)<img src="{{ $signatureDataUri }}" alt="Creator signature"><br>@endif
        <strong>For {{ $issuer['name'] ?? 'Creator' }}</strong><br>
        <span class="muted">{{ $isInvoice ? 'Authorized creator signature' : 'Creator settlement record' }}</span>
    </td>
</tr></table>

<div class="footer">
    Document ID: {{ $document->public_id }} · Financial year: {{ $document->financial_year }}
    @if($isInvoice) · Authorization: {{ $tax['authorizationId'] ?? '-' }}@endif
</div>
</body>
</html>
