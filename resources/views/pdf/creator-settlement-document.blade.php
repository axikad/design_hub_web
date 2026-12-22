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
        .top { margin-bottom: 5px; table-layout: fixed; }
        .top td { vertical-align: middle; }
        .brand-cell { text-align: center; width: 34%; }
        .title-cell { width: 32%; font-size: 18px; font-weight: bold; text-align: center; }
        .copy-cell { width: 34%; font-size: 13px; font-weight: bold; text-align: right; }
        .brand { display: inline-block; text-align: left; white-space: nowrap; }
        .brand-mark { background: #050505; border-radius: 5px; color: #ffd21a; display: inline-block; font-family: DejaVu Sans, sans-serif; font-size: 22px; font-weight: bold; height: 38px; line-height: 38px; margin-right: 7px; text-align: center; vertical-align: middle; width: 38px; }
        .brand-name { display: inline-block; font-family: DejaVu Sans, sans-serif; font-size: 16px; font-weight: bold; line-height: 1; max-width: 175px; vertical-align: middle; white-space: normal; }
        .brand-tagline { color: #666; display: block; font-size: 6px; font-weight: normal; letter-spacing: .65px; margin-top: 2px; text-transform: uppercase; }
        .box-table { border: 1px solid #222; table-layout: fixed; }
        .box-table > tbody > tr > td { border: 1px solid #222; padding: 4px 5px; width: 50%; }
        .section-title { font-size: 10px; }
        .strong { font-weight: bold; }
        .party-name { font-size: 11px; font-weight: bold; text-transform: uppercase; }
        .details-row td { height: 94px; }
        .recipient-row td { height: 69px; }
        .items { border: 1px solid #222; margin-top: 12px; table-layout: fixed; }
        .items th, .items td { border: 1px solid #222; padding: 4px; }
        .items th { font-weight: normal; text-align: center; vertical-align: middle; }
        .items td { vertical-align: top; }
        .center { text-align: center; }
        .right { text-align: right; }
        .item-description { font-size: 9px; text-transform: uppercase; }
        .item-main td { height: 36px; }
        .item-meta td { height: 18px; text-align: center; vertical-align: middle; }
        .totals-label { text-align: right; }
        .total-amounts td { font-weight: bold; }
        .invoice-total td { padding-bottom: 3px; padding-top: 3px; }
        .invoice-total .value { font-weight: bold; }
        .words td { padding-bottom: 4px; padding-top: 4px; text-align: right; }
        .footer { border: 1px solid #222; margin-top: 14px; table-layout: fixed; }
        .footer td { border: 1px solid #222; padding: 5px; }
        .footer-note { height: 82px; }
        .footer-bottom { height: 108px; }
        .contact { width: 50%; }
        .signature { text-align: left; width: 50%; }
        .signature-for { font-weight: bold; text-transform: uppercase; }
        .signature-space { height: 58px; }
        .signature-space img { height: 52px; max-width: 175px; }
        .signature-label { font-size: 9px; }
        .small { font-size: 8px; }
        .muted { color: #555; }
        .test-banner { background: #fff3cd; border: 2px solid #b45309; color: #92400e; font-family: DejaVu Sans, sans-serif; font-size: 12px; font-weight: bold; margin-bottom: 8px; padding: 6px; text-align: center; }
    </style>
</head>
<body>
@php
    $issuer = $document->issuer_snapshot_encrypted ?? [];
    $recipient = $document->recipient_snapshot_encrypted ?? [];
    $tax = $document->tax_snapshot ?? [];
    $isInvoice = $document->document_type === 'creator_tax_invoice';
    $isIntraState = $isInvoice && ((int) $document->cgst_paise > 0 || (int) $document->sgst_paise > 0);
    $gstRate = ((int) ($tax['gstBasisPoints'] ?? 0)) / 100;
    $halfGstRate = $gstRate / 2;
    $issued = $document->generated_at ?? now();
    $issuerStateName = \App\Support\IndiaGstState::name($issuer['stateCode'] ?? null);
    $recipientStateName = \App\Support\IndiaGstState::name($recipient['stateCode'] ?? null);
    $issuerStateAbbreviation = \App\Support\IndiaGstState::abbreviation($issuer['stateCode'] ?? null);
    $recipientStateAbbreviation = \App\Support\IndiaGstState::abbreviation($recipient['stateCode'] ?? null);
    $money = fn (int $paise) => number_format($paise / 100, 2);
    $taxAmount = (int) $document->cgst_paise + (int) $document->sgst_paise + (int) $document->igst_paise;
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
    $columnCount = $isInvoice ? ($isIntraState ? 10 : 8) : 6;
    $creatorDisplayName = $issuer['tradeName'] ?? $issuer['name'] ?? 'Creator';
    $creatorInitial = mb_strtoupper(mb_substr($creatorDisplayName, 0, 1));
@endphp

@if($document->payment_environment === 'test')
    <div class="test-banner">TEST DOCUMENT — NOT FOR TAX OR ACCOUNTING USE</div>
@endif

<table class="top"><tr>
    <td class="brand-cell"><div class="brand"><span class="brand-mark">{{ $creatorInitial }}</span><span class="brand-name">{{ $creatorDisplayName }}<span class="brand-tagline">Generated via Textile Design Hub</span></span></div></td>
    <td class="title-cell">{{ $isInvoice ? 'Tax Invoice' : 'Settlement Statement' }}</td>
    <td class="copy-cell">{{ $isInvoice ? 'Original for Recipient' : 'Creator Copy' }}</td>
</tr></table>

<table class="box-table">
    <tr class="details-row">
        <td>
            <div class="section-title">{{ $isInvoice ? 'Supplier:' : 'Creator:' }}</div>
            <div class="party-name">{{ $issuer['name'] ?? $creatorDisplayName }}</div>
            @if(!empty($issuer['tradeName']) && $issuer['tradeName'] !== ($issuer['name'] ?? null))<div>Trade Name: {{ $issuer['tradeName'] }}</div>@endif
            @if(!empty($issuer['addressLine1']))<div>{{ $issuer['addressLine1'] }}</div>@endif
            @if(!empty($issuer['addressLine2']))<div>{{ $issuer['addressLine2'] }}</div>@endif
            <div>{{ implode(', ', array_filter([$issuer['city'] ?? null, $issuerStateName])) }}@if(!empty($issuer['postalCode'])) - {{ $issuer['postalCode'] }}@endif</div>
            <div>State: {{ $issuerStateName ?? '-' }}</div>
            <div>State Code: {{ $issuerStateAbbreviation ? $issuerStateAbbreviation.' - ' : '' }}{{ $issuer['stateCode'] ?? '-' }}</div>
            @if($isInvoice)<div>GSTIN: <span class="strong">{{ $issuer['gstin'] ?? '-' }}</span></div>@endif
        </td>
        <td>
            <div class="section-title">Details of {{ $isInvoice ? 'Invoice' : 'Statement' }}:</div>
            <div>{{ $isInvoice ? 'Invoice' : 'Document' }} Number: <span class="strong">{{ $document->document_number }}</span></div>
            <div>{{ $isInvoice ? 'Invoice' : 'Generated' }} Date: <span class="strong">{{ $issued->format('d-M-Y') }}</span></div>
            <div>{{ $isInvoice ? 'Invoice' : 'Settlement' }} Amount: <span class="strong">INR {{ $money((int) $document->total_paise) }}</span></div>
            <div>Place of Supply: <span class="strong">{{ $recipientStateName ?? '-' }}</span></div>
            @if($isInvoice)<div>Reverse charge applicable: <span class="strong">No</span></div>@endif
        </td>
    </tr>
    <tr class="recipient-row">
        <td>
            <div class="section-title">{{ $isInvoice ? 'Details of Recipient (Bill To):' : 'Marketplace:' }}</div>
            <div class="strong">{{ $recipient['tradeName'] ?? $recipient['name'] ?? 'Textile Design Hub' }}</div>
            @if(!empty($recipient['addressLine1']))<div>{{ $recipient['addressLine1'] }}</div>@endif
            @if(!empty($recipient['addressLine2']))<div>{{ $recipient['addressLine2'] }}</div>@endif
            @if(!empty($recipient['city']) || !empty($recipient['postalCode']))<div>{{ implode(' - ', array_filter([$recipient['city'] ?? null, $recipient['postalCode'] ?? null])) }}</div>@endif
            <div>State: {{ $recipientStateName ?? '-' }}</div>
            <div>State Code: {{ $recipientStateAbbreviation ? $recipientStateAbbreviation.' - ' : '' }}{{ $recipient['stateCode'] ?? '-' }}</div>
            @if($isInvoice)<div>GSTIN: <span class="strong">{{ $recipient['gstin'] ?? '-' }}</span></div>@endif
        </td>
        <td>
            <div class="section-title">Settlement Details:</div>
            <div>Period: <span class="strong">{{ $document->period_start->format('d-M-Y') }} to {{ $document->period_end->format('d-M-Y') }}</span></div>
            <div>Batch: <span class="strong">{{ $document->batch_number }}</span></div>
            <div>Financial Year: <span class="strong">{{ $document->financial_year }}</span></div>
            <div>Environment: <span class="strong">{{ strtoupper($document->payment_environment) }}</span></div>
        </td>
    </tr>
</table>

<table class="items">
    <thead>
    <tr>
        <th rowspan="2" style="width:4%">#</th>
        <th colspan="3" style="width:{{ $isInvoice ? '43%' : '58%' }}">Description</th>
        <th rowspan="2" style="width:{{ $isInvoice ? '12%' : '17%' }}">{{ $isInvoice ? 'Taxable Value' : 'Supply Value' }}</th>
        @if($isInvoice && $isIntraState)
            <th colspan="2" style="width:14%">CGST</th><th colspan="2" style="width:14%">SGST</th><th rowspan="2" style="width:13%">Total</th>
        @elseif($isInvoice)
            <th colspan="2" style="width:20%">IGST</th><th rowspan="2" style="width:21%">Total</th>
        @else
            <th rowspan="2" style="width:21%">Total</th>
        @endif
    </tr>
    <tr>
        <th>HSN/ SAC</th><th>Qty</th><th>Unit Rate</th>
        @if($isInvoice && $isIntraState)<th>Rate</th><th>Amount</th><th>Rate</th><th>Amount</th>@elseif($isInvoice)<th>Rate</th><th>Amount</th>@endif
    </tr>
    </thead>
    <tbody>
    @foreach($document->items as $item)
        <tr class="item-main">
            <td rowspan="2" class="center">{{ $loop->iteration }}</td>
            <td colspan="3" class="item-description">{{ $item->item_name }} - DIGITAL DESIGN LICENSING SERVICE<br><span class="muted">{{ ucfirst($item->item_type) }} · {{ $item->item_public_id }}</span></td>
            <td rowspan="2" class="right">{{ $money((int) $item->supply_paise) }}</td>
            @if($isInvoice && $isIntraState)
                <td rowspan="2" class="right">{{ number_format($halfGstRate, 3) }}</td><td rowspan="2" class="right">{{ $money((int) $item->cgst_paise) }}</td>
                <td rowspan="2" class="right">{{ number_format($halfGstRate, 3) }}</td><td rowspan="2" class="right">{{ $money((int) $item->sgst_paise) }}</td>
            @elseif($isInvoice)
                <td rowspan="2" class="right">{{ number_format($gstRate, 3) }}</td><td rowspan="2" class="right">{{ $money((int) $item->igst_paise) }}</td>
            @endif
            <td rowspan="2" class="right">{{ $money((int) $item->total_paise) }}</td>
        </tr>
        <tr class="item-meta"><td>{{ $item->sac ?? '-' }}</td><td>1.00 OTH</td><td>{{ $money((int) $item->supply_paise) }}</td></tr>
    @endforeach
    <tr class="total-amounts">
        <td colspan="4" class="totals-label">Total Amounts (INR)</td><td class="right">{{ $money((int) $document->subtotal_paise) }}</td>
        @if($isInvoice && $isIntraState)
            <td></td><td class="right">{{ $money((int) $document->cgst_paise) }}</td><td></td><td class="right">{{ $money((int) $document->sgst_paise) }}</td>
        @elseif($isInvoice)
            <td></td><td class="right">{{ $money($taxAmount) }}</td>
        @endif
        <td class="right">{{ $money((int) $document->total_paise) }}</td>
    </tr>
    <tr class="invoice-total"><td colspan="{{ $columnCount }}" class="right">{{ $isInvoice ? 'Invoice' : 'Settlement' }} Total (in figures): <span class="value">INR {{ $money((int) $document->total_paise) }}</span></td></tr>
    <tr class="words"><td colspan="{{ $columnCount }}">{{ $isInvoice ? 'Invoice' : 'Settlement' }} Total amount in words: {{ $amountWords }}</td></tr>
    </tbody>
</table>

<table class="footer">
    <tr><td colspan="2" class="footer-note">
        <div>This document was generated through Textile Design Hub from immutable creator-earning snapshots.</div><br>
        @if($isInvoice)<div>Generated on behalf of the creator under the approved creator invoice authorization.</div>@else<div>This is a settlement statement and not a GST tax invoice.</div>@endif
        <div class="small">Document ID: {{ $document->public_id }} | Financial Year: {{ $document->financial_year }}@if($isInvoice) | Authorization: {{ $tax['authorizationId'] ?? '-' }}@endif</div>
    </td></tr>
    <tr class="footer-bottom">
        <td class="contact">
            @if(!empty($issuer['email']))<div>E-mail: {{ $issuer['email'] }}</div>@endif
            @if(!empty($issuer['mobile']))<div>Mobile: {{ $issuer['mobile'] }}</div>@endif
            <div>Generated via: Textile Design Hub</div>
        </td>
        <td class="signature">
            <div class="signature-for">For {{ $issuer['name'] ?? 'Creator' }}</div>
            <div class="signature-space">@if($isInvoice && $signatureDataUri)<img src="{{ $signatureDataUri }}" alt="Creator signature">@endif</div>
            <div class="signature-label">{{ $isInvoice ? 'Authorized Signatory' : 'Creator Settlement Record' }}</div>
        </td>
    </tr>
</table>
</body>
</html>
