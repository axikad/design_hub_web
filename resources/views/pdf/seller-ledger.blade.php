<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Seller ledger</title>
    <style>
        @page { margin: 30pt; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #192d34; }
        h1 { font-size: 19pt; margin: 6pt 0; }
        h2 { font-size: 12pt; margin: 18pt 0 6pt; }
        p { margin: 4pt 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 6pt; border-bottom: 1px solid #dce4e6; text-align: left; }
        th { background: #e8f2f2; }
        .amount { text-align: right; white-space: nowrap; }
        .muted { color: #52636a; font-size: 8pt; }
        .test { background: #fff1cb; padding: 7pt; color: #873b06; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    @php($money = fn ($paise) => ($paise < 0 ? '-' : '').'₹'.number_format(abs($paise) / 100, 2))
    <strong>Textile Design Hub</strong>
    <h1>Seller ledger</h1>
    <p>{{ $seller->name }} · {{ $seller->public_id }}</p>
    <p>{{ $start->format('d M Y') }} – {{ $end->format('d M Y') }} · {{ $timezone }} · INR</p>
    @if ($environment === 'test')
        <p class="test">Test mode — simulated balances and transactions</p>
    @endif
    <h2>Balances</h2>
    <table>
        <thead><tr><th>Balance</th><th class="amount">Opening</th><th class="amount">Closing</th></tr></thead>
        <tbody>
            @foreach ($balances as $bucket => $balance)
                <tr>
                    <td>{{ ucfirst($bucket) }}</td>
                    <td class="amount">{{ $money($balance['opening']) }}</td>
                    <td class="amount">{{ $money($balance['closing']) }}</td>
                </tr>
            @endforeach
            <tr>
                <th>Total earnings</th>
                <th class="amount">{{ $money(array_sum(array_column($balances, 'opening'))) }}</th>
                <th class="amount">{{ $money(array_sum(array_column($balances, 'closing'))) }}</th>
            </tr>
        </tbody>
    </table>
    <h2>Transactions ({{ $entries->count() }})</h2>
    <table>
        <thead><tr><th>Date and time</th><th>Transaction</th><th>Balance</th><th class="amount">Amount</th></tr></thead>
        <tbody>
            @forelse ($entries as $entry)
                <tr>
                    <td>{{ $entry->created_at->copy()->setTimezone($timezone)->format('d M Y H:i') }}</td>
                    <td>{{ ucfirst(str_replace('_', ' ', $entry->entry_type)) }}<br><span class="muted">{{ $entry->public_id }}</span></td>
                    <td>{{ ucfirst($entry->balance_bucket) }}</td>
                    <td class="amount">{{ $entry->amount_paise > 0 ? '+' : '' }}{{ $money($entry->amount_paise) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No transactions in this period.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
