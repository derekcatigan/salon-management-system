{{-- resources\views\reports\sales-pdf.blade.php --}}
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Sales Report</title>
    <style>
        * {
            font-family: DejaVu Sans, sans-serif;
        }

        body {
            font-size: 11px;
            color: #222;
            margin: 20px;
        }

        h1 {
            font-size: 18px;
            margin: 0;
            text-align: center;
        }

        h2 {
            font-size: 13px;
            margin: 18px 0 6px;
            border-bottom: 1px solid #ddd;
            padding-bottom: 3px;
        }

        .meta {
            text-align: center;
            font-size: 11px;
            color: #555;
            margin-top: 4px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        th,
        td {
            padding: 4px 6px;
            font-size: 10px;
        }

        th {
            background: #f4e9ec;
            text-align: left;
            font-weight: bold;
        }

        td.right,
        th.right {
            text-align: right;
        }

        td.center,
        th.center {
            text-align: center;
        }

        tr {
            border-bottom: 1px solid #eee;
        }

        .summary-grid {
            width: 100%;
        }

        .summary-grid td {
            width: 20%;
            text-align: center;
            background: #fdf0f3;
            padding: 8px 4px;
        }

        .summary-value {
            font-size: 13px;
            font-weight: bold;
        }

        .summary-label {
            font-size: 9px;
            color: #666;
            text-transform: uppercase;
        }

        .footer {
            text-align: center;
            font-size: 9px;
            color: #999;
            margin-top: 20px;
        }

        .empty {
            color: #999;
            font-style: italic;
            padding: 6px;
        }
    </style>
</head>

<body>
    <h1>MI BELLA VIDA — SALES REPORT</h1>
    <div class="meta">
        Period: {{ $data['filters']['from'] }} to {{ $data['filters']['to'] }}
        @if ($data['filters']['payment'])
            &nbsp;·&nbsp; Payment: {{ ucfirst($data['filters']['payment']) }}
        @endif
        @if ($data['filters']['cashier_id'])
            &nbsp;·&nbsp; Cashier:
            @php
                $cashierName = collect($data['cashiers'])->firstWhere('id', $data['filters']['cashier_id'])['name'] ?? '—';
            @endphp
            {{ $cashierName }}
        @endif
    </div>

    {{-- SUMMARY --}}
    <h2>Summary</h2>
    <table class="summary-grid">
        <tr>
            <td>
                <div class="summary-value">{{ $data['summary']['count'] }}</div>
                <div class="summary-label">Transactions</div>
            </td>
            <td>
                <div class="summary-value">₱{{ number_format($data['summary']['subtotal'], 2) }}</div>
                <div class="summary-label">Subtotal</div>
            </td>
            <td>
                <div class="summary-value">-₱{{ number_format($data['summary']['discount'], 2) }}</div>
                <div class="summary-label">Discounts</div>
            </td>
            <td>
                <div class="summary-value">₱{{ number_format($data['summary']['gross_total'], 2) }}</div>
                <div class="summary-label">Gross Total</div>
            </td>
            <td>
                <div class="summary-value">₱{{ number_format($data['summary']['average_sale'], 2) }}</div>
                <div class="summary-label">Avg Sale</div>
            </td>
        </tr>
    </table>

    {{-- DAILY --}}
    <h2>Daily Revenue</h2>
    @if (count($data['daily']))
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th class="center">Sales</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['daily'] as $d)
                    <tr>
                        <td>{{ $d['date'] }}</td>
                        <td class="center">{{ $d['count'] }}</td>
                        <td class="right">₱{{ number_format($d['total'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">No sales in this range.</p>
    @endif

    {{-- PAYMENT --}}
    <h2>By Payment Method</h2>
    @if (count($data['paymentBreakdown']))
        <table>
            <thead>
                <tr>
                    <th>Method</th>
                    <th class="center">Count</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['paymentBreakdown'] as $p)
                    <tr>
                        <td>{{ ucfirst($p['payment_method']) }}</td>
                        <td class="center">{{ $p['count'] }}</td>
                        <td class="right">₱{{ number_format($p['total'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">No data.</p>
    @endif

    {{-- CASHIER --}}
    <h2>By Cashier</h2>
    @if (count($data['cashierBreakdown']))
        <table>
            <thead>
                <tr>
                    <th>Cashier</th>
                    <th class="center">Sales</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['cashierBreakdown'] as $c)
                    <tr>
                        <td>{{ $c['cashier_name'] }}</td>
                        <td class="center">{{ $c['count'] }}</td>
                        <td class="right">₱{{ number_format($c['total'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">No data.</p>
    @endif

    {{-- TOP ITEMS --}}
    <h2>Top Items</h2>
    @if (count($data['topItems']))
        <table>
            <thead>
                <tr>
                    <th style="width: 32px;">#</th>
                    <th>Item</th>
                    <th>Type</th>
                    <th class="center">Qty</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['topItems'] as $i => $item)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>
                            {{ $item['item_name'] }}
                            @if ($item['item_sku'])
                                <span style="color:#999;">· {{ $item['item_sku'] }}</span>
                            @endif
                        </td>
                        <td>{{ ucfirst($item['item_type']) }}</td>
                        <td class="center">{{ $item['quantity_sold'] }}</td>
                        <td class="right">₱{{ number_format($item['total_sales'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">No items sold.</p>
    @endif

    {{-- TRANSACTIONS --}}
    <h2>Transactions ({{ count($data['transactions']) }})</h2>
    @if (count($data['transactions']))
        <table>
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Date</th>
                    <th>Cashier</th>
                    <th>Payment</th>
                    <th class="center">Items</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['transactions'] as $t)
                    <tr>
                        <td>{{ $t['reference_no'] }}</td>
                        <td>{{ $t['business_date'] }} {{ $t['created_at'] }}</td>
                        <td>{{ $t['cashier_name'] }}</td>
                        <td>{{ ucfirst($t['payment_method']) }}</td>
                        <td class="center">{{ $t['items_count'] }}</td>
                        <td class="right">₱{{ number_format($t['total'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">No transactions in this range.</p>
    @endif

    <div class="footer">
        Generated {{ $generatedAt }}
    </div>
</body>

</html>