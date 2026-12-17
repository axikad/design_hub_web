<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $document->document_number }}</title>
    <style>
        @page { margin: 24px 30px; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; font-family: DejaVu Serif, serif; font-size: 10px; line-height: 1.12; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; }
        .top { margin-bottom: 8px; table-layout: fixed; }
        .top td { vertical-align: middle; }
        .brand-cell { width: 34%; }
        .title-cell { width: 32%; font-size: 18px; font-weight: bold; text-align: center; }
        .copy-cell { width: 34%; font-size: 13px; font-weight: bold; text-align: right; }
        .brand { white-space: nowrap; }
        .brand-mark { background: #050505; border-radius: 5px; color: #ffd21a; display: inline-block; font-family: DejaVu Sans, sans-serif; font-size: 22px; font-weight: bold; height: 38px; line-height: 38px; margin-right: 7px; text-align: center; vertical-align: middle; width: 38px; }
        .brand-name { display: inline-block; font-family: DejaVu Sans, sans-serif; font-size: 17px; font-weight: bold; line-height: 1; vertical-align: middle; }
        .brand-tagline { color: #666; display: block; font-size: 6.5px; font-weight: normal; letter-spacing: 1px; margin-top: 3px; text-transform: uppercase; }
        .invoice-logo { display: block; max-height: 58px; max-width: 220px; }
        .box-table { border: 1px solid #222; table-layout: fixed; }
        .box-table > tbody > tr > td { border: 1px solid #222; padding: 4px 5px; width: 50%; }
        .section-title { font-size: 10px; }
        .strong { font-weight: bold; }
        .party-name { font-size: 11px; font-weight: bold; text-transform: uppercase; }
        .details-row td { height: 94px; }
        .buyer-row td { height: 59px; }
        .items { border: 1px solid #222; margin-top: 12px; table-layout: fixed; }
        .items th, .items td { border: 1px solid #222; padding: 4px; }
        .items th { font-weight: normal; text-align: center; vertical-align: middle; }
        .items td { vertical-align: top; }
        .center { text-align: center; }
        .right { text-align: right; }
        .item-description { font-size: 9px; text-transform: uppercase; }
        .item-main td { height: 50px; }
        .item-meta td { height: 18px; text-align: center; vertical-align: middle; }
        .totals-label { text-align: right; }
        .total-amounts td { font-weight: bold; }
        .invoice-total td { padding-bottom: 3px; padding-top: 3px; }
        .invoice-total .value { font-weight: bold; }
        .words td { padding-bottom: 4px; padding-top: 4px; text-align: right; }
        .footer { border: 1px solid #222; margin-top: 14px; table-layout: fixed; }
        .footer td { border: 1px solid #222; padding: 5px; }
        .footer-note { height: 92px; }
        .footer-bottom { height: 108px; }
        .contact { width: 50%; }
        .signature { text-align: left; width: 50%; }
        .signature-for { font-weight: bold; text-transform: uppercase; }
        .signature-space { height: 52px; }
        .signature-label { font-size: 9px; }
        .small { font-size: 8px; }
    </style>
</head>
<body>
@php
    $issuer = $document->issuer_snapshot ?? [];
    $recipient = $document->recipient_snapshot ?? [];
    $item = $document->item_snapshot ?? [];
    $tax = $document->tax_snapshot ?? [];
    $payment = $document->payment_snapshot ?? [];
    $issued = $issuedAt ?? $document->issued_at ?? now();
    $taxRate = ((int) ($tax['gstBasisPoints'] ?? 0)) / 100;
    $halfTaxRate = $taxRate / 2;
    $isIntraState = $document->cgst_paise > 0 || $document->sgst_paise > 0;
    $supplierStateName = \App\Support\IndiaGstState::name($issuer['stateCode'] ?? null);
    $buyerStateName = $recipient['stateName'] ?? \App\Support\IndiaGstState::name($recipient['stateCode'] ?? null);
    $supplierStateAbbreviation = \App\Support\IndiaGstState::abbreviation($issuer['stateCode'] ?? null);
    $buyerStateAbbreviation = \App\Support\IndiaGstState::abbreviation($recipient['stateCode'] ?? null);
    $money = fn (int $paise) => number_format($paise / 100, 2);
    $taxAmount = $isIntraState ? (int) $document->cgst_paise + (int) $document->sgst_paise : (int) $document->igst_paise;
    $ones = [0 => 'zero', 1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 5 => 'five', 6 => 'six', 7 => 'seven', 8 => 'eight', 9 => 'nine', 10 => 'ten', 11 => 'eleven', 12 => 'twelve', 13 => 'thirteen', 14 => 'fourteen', 15 => 'fifteen', 16 => 'sixteen', 17 => 'seventeen', 18 => 'eighteen', 19 => 'nineteen'];
    $tens = [2 => 'twenty', 3 => 'thirty', 4 => 'forty', 5 => 'fifty', 6 => 'sixty', 7 => 'seventy', 8 => 'eighty', 9 => 'ninety'];
    $numberWords = function (int $number) use (&$numberWords, $ones, $tens): string {
        if ($number < 20) return $ones[$number];
        if ($number < 100) return $tens[intdiv($number, 10)].($number % 10 ? ' '.$ones[$number % 10] : '');
        if ($number < 1000) return $ones[intdiv($number, 100)].' hundred'.($number % 100 ? ' and '.$numberWords($number % 100) : '');
        if ($number < 100000) return $numberWords(intdiv($number, 1000)).' thousand'.($number % 1000 ? ' '.$numberWords($number % 1000) : '');
        if ($number < 10000000) return $numberWords(intdiv($number, 100000)).' lakh'.($number % 100000 ? ' '.$numberWords($number % 100000) : '');
        return $numberWords(intdiv($number, 10000000)).' crore'.($number % 10000000 ? ' '.$numberWords($number % 10000000) : '');
    };
    $rupees = intdiv((int) $document->total_paise, 100);
    $paise = (int) $document->total_paise % 100;
    $amountWords = ucfirst($numberWords($rupees)).' rupees'.($paise ? ' and '.$numberWords($paise).' paise' : '').' only';
    $description = trim(($item['name'] ?? 'Digital textile design').' - Digital design licensing service');
    $logoDataUri = null;
    if (!empty($issuer['logoPath']) && \Illuminate\Support\Facades\Storage::disk('public')->exists($issuer['logoPath'])) {
        $logoMime = \Illuminate\Support\Facades\Storage::disk('public')->mimeType($issuer['logoPath']) ?: 'image/png';
        $logoDataUri = 'data:'.$logoMime.';base64,'.base64_encode(\Illuminate\Support\Facades\Storage::disk('public')->get($issuer['logoPath']));
    }
@endphp

<table class="top"><tr>
    <td class="brand-cell">
        @if($logoDataUri)
            <img class="invoice-logo" src="{{ $logoDataUri }}" alt="{{ $issuer['tradeName'] ?? $issuer['name'] ?? 'Textile Design Hub' }}">
        @else
            <div class="brand"><span class="brand-mark">T</span><span class="brand-name">Textile Design Hub<span class="brand-tagline">Digital Textile Marketplace</span></span></div>
        @endif
    </td>
    <td class="title-cell">Tax Invoice</td>
    <td class="copy-cell">Original for Recipient</td>
</tr></table>

<table class="box-table">
    <tr class="details-row">
        <td>
            <div class="section-title">Supplier:</div>
            <div class="party-name">{{ $issuer['name'] ?? 'Textile Design Hub' }}</div>
            @if(!empty($issuer['tradeName']) && $issuer['tradeName'] !== ($issuer['name'] ?? null))<div>Trade Name: {{ $issuer['tradeName'] }}</div>@endif
            @if(!empty($issuer['addressLine1']))<div>{{ $issuer['addressLine1'] }}</div>@endif
            @if(!empty($issuer['addressLine2']))<div>{{ $issuer['addressLine2'] }}</div>@endif
            <div>{{ implode(', ', array_filter([$issuer['city'] ?? null, $supplierStateName])) }}@if(!empty($issuer['postalCode'])) - {{ $issuer['postalCode'] }}@endif</div>
            <div>State: {{ $supplierStateName ?? '-' }}</div>
            <div>State Code: {{ $supplierStateAbbreviation ? $supplierStateAbbreviation.' - ' : '' }}{{ $issuer['stateCode'] ?? '-' }}</div>
            <div>GSTIN: <span class="strong">{{ $issuer['gstin'] ?? '-' }}</span></div>
        </td>
        <td>
            <div class="section-title">Details of Invoice:</div>
            <div>Invoice Number: <span class="strong">{{ $document->document_number }}</span></div>
            <div>Invoice Date: <span class="strong">{{ $issued->format('d-M-Y') }}</span></div>
            <div>Invoice Amount: <span class="strong">INR {{ $money((int) $document->total_paise) }}</span></div>
            <div>Place of Supply: <span class="strong">{{ $buyerStateName ?? '-' }}</span></div>
            <div>Reverse charge applicable: <span class="strong">No</span></div>
        </td>
    </tr>
    <tr class="buyer-row">
        @foreach(['Details of Buyer (Bill To):', 'Details of Consignee (Shipped To):'] as $partyLabel)
            <td>
                <div class="section-title">{{ $partyLabel }}</div>
                <div class="strong">{{ $recipient['tradeName'] ?? $recipient['name'] ?? 'Buyer' }}</div>
                @if(!empty($recipient['addressLine1']))<div>{{ $recipient['addressLine1'] }}</div>@endif
                @if(!empty($recipient['addressLine2']))<div>{{ $recipient['addressLine2'] }}</div>@endif
                @if(!empty($recipient['city']) || !empty($recipient['postalCode']))<div>{{ implode(' - ', array_filter([$recipient['city'] ?? null, $recipient['postalCode'] ?? null])) }}</div>@endif
                <div>State: {{ $buyerStateName ?? '-' }}</div>
                <div>State Code: {{ $buyerStateAbbreviation ? $buyerStateAbbreviation.' - ' : '' }}{{ $recipient['stateCode'] ?? '-' }}</div>
                <div>GSTIN: <span class="strong">{{ $recipient['gstin'] ?? 'Not provided' }}</span></div>
            </td>
        @endforeach
    </tr>
</table>

<table class="items">
    <thead>
    <tr>
        <th rowspan="2" style="width:4%">#</th>
        <th colspan="3" style="width:43%">Description</th>
        <th rowspan="2" style="width:12%">Taxable Value</th>
        @if($isIntraState)
            <th colspan="2" style="width:14%">CGST</th><th colspan="2" style="width:14%">SGST</th><th rowspan="2" style="width:13%">Total</th>
        @else
            <th colspan="2" style="width:20%">IGST</th><th rowspan="2" style="width:21%">Total</th>
        @endif
    </tr>
    <tr>
        <th>HSN/ SAC</th><th>Qty</th><th>Unit Rate</th>
        @if($isIntraState)<th>Rate</th><th>Amount</th><th>Rate</th><th>Amount</th>@else<th>Rate</th><th>Amount</th>@endif
    </tr>
    </thead>
    <tbody>
    <tr class="item-main">
        <td rowspan="2" class="center">1</td>
        <td colspan="3" class="item-description">{{ $description }}</td>
        <td rowspan="2" class="right">{{ $money((int) $document->subtotal_paise) }}</td>
        @if($isIntraState)
            <td rowspan="2" class="right">{{ number_format($halfTaxRate, 3) }}</td><td rowspan="2" class="right">{{ $money((int) $document->cgst_paise) }}</td>
            <td rowspan="2" class="right">{{ number_format($halfTaxRate, 3) }}</td><td rowspan="2" class="right">{{ $money((int) $document->sgst_paise) }}</td>
        @else
            <td rowspan="2" class="right">{{ number_format($taxRate, 3) }}</td><td rowspan="2" class="right">{{ $money((int) $document->igst_paise) }}</td>
        @endif
        <td rowspan="2" class="right">{{ $money((int) $document->total_paise) }}</td>
    </tr>
    <tr class="item-meta"><td>{{ $item['sac'] ?? '-' }}</td><td>1.00 OTH</td><td>{{ $money((int) $document->subtotal_paise) }}</td></tr>
    <tr class="total-amounts">
        <td colspan="4" class="totals-label">Total Amounts (INR)</td><td class="right">{{ $money((int) $document->subtotal_paise) }}</td>
        @if($isIntraState)
            <td></td><td class="right">{{ $money((int) $document->cgst_paise) }}</td><td></td><td class="right">{{ $money((int) $document->sgst_paise) }}</td>
        @else
            <td></td><td class="right">{{ $money($taxAmount) }}</td>
        @endif
        <td class="right">{{ $money((int) $document->total_paise) }}</td>
    </tr>
    <tr class="invoice-total"><td colspan="{{ $isIntraState ? 10 : 8 }}" class="right">Invoice Total (in figures): <span class="value">INR {{ $money((int) $document->total_paise) }}</span></td></tr>
    <tr class="words"><td colspan="{{ $isIntraState ? 10 : 8 }}">Invoice Total amount in words: {{ $amountWords }}</td></tr>
    </tbody>
</table>

<table class="footer">
    <tr><td colspan="2" class="footer-note">
        @if(!empty($issuer['udyamNumber']))<div>We are registered under the Micro, Small and Medium Enterprises Development Act, 2006.</div><div>UDYAM REGISTRATION NUMBER: {{ $issuer['udyamNumber'] }}</div><br>@endif
        <div>{{ $issuer['footerNote'] ?? 'Our heartfelt and sincere thanks to you for using Textile Design Hub.' }}</div><br>
        <div>You can reach us through the contact information below for any invoice assistance.</div>
        <div class="small">Purchase: {{ $payment['purchaseId'] ?? '-' }} | Payment: {{ $payment['razorpayPaymentId'] ?? '-' }}</div>
    </td></tr>
    <tr class="footer-bottom">
        <td class="contact">@if(!empty($issuer['email']))<div>E-mail: {{ $issuer['email'] }}</div>@endif @if(!empty($issuer['website']))<div>Web: {{ $issuer['website'] }}</div>@endif @if(!empty($issuer['cin']))<div>CIN: {{ $issuer['cin'] }}</div>@endif</td>
        <td class="signature"><div class="signature-for">For {{ $issuer['name'] ?? 'Textile Design Hub' }}</div><div class="signature-space"></div>@if(!empty($issuer['authorizedSignatory']))<div class="strong">{{ $issuer['authorizedSignatory'] }}</div>@endif<div class="signature-label">Authorized Signatory</div></td>
    </tr>
</table>
</body>
</html>
