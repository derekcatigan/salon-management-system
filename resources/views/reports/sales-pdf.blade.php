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
            font-size: 10px;
            color: #222;
            margin: 16px;
        }

        h1 {
            font-size: 16px;
            margin: 0;
            text-align: center;
        }

        h2 {
            font-size: 12px;
            margin: 14px 0 5px;
            border-bottom: 1px solid #ddd;
            padding-bottom: 2px;
        }

        .meta {
            text-align: center;
            font-size: 9px;
            color: #555;
            margin-top: 3px;
            margin-bottom: 8px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 3px;
        }

        th,
        td {
            padding: 3px 5px;
            font-size: 9px;
        }

        th {
            background: #f4e9ec;
            text-align: left;
            font-weight: bold;
            border: 1px solid #ddd;
        }

        td {
            border: 1px solid #e5e5e5;
        }

        td.right,
        th.right {
            text-align: right;
        }

        td.center,
        th.center {
            text-align: center;
        }

        .summary-grid {
            width: 100%;
            border-collapse: collapse;
        }

        .summary-grid td {
            width: 20%;
            text-align: center;
            background: #fdf0f3;
            padding: 6px 3px;
            border: 1px solid #f4d9dd;
        }

        .summary-value {
            font-size: 12px;
            font-weight: bold;
        }

        .summary-label {
            font-size: 8px;
            color: #666;
            text-transform: uppercase;
            margin-top: 1px;
        }

        .discount-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        .discount-grid td {
            width: 25%;
            text-align: center;
            padding: 5px 3px;
            background: #fdf0f3;
            border: 1px solid #f4d9dd;
        }

        .discount-value {
            font-size: 11px;
            font-weight: bold;
        }

        .discount-label {
            font-size: 8px;
            color: #666;
            text-transform: uppercase;
        }

        .net-sales-row {
            margin-top: 6px;
            padding: 5px 8px;
            background: #f4e9ec;
            border: 1px solid #c9a44c;
            font-size: 11px;
            font-weight: bold;
            display: flex;
            justify-content: space-between;
        }

        .footer {
            text-align: center;
            font-size: 8px;
            color: #999;
            margin-top: 16px;
        }

        .empty {
            color: #999;
            font-style: italic;
            padding: 6px;
            text-align: center;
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
            @php
                $cashierName = collect($data['cashiers'])->firstWhere('id', $data['filters']['cashier_id'])['name'] ?? '—';
            @endphp
            &nbsp;·&nbsp; Cashier: {{ $cashierName }}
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
                <div class="summary-value" style="color: #b26a00;">
                    -₱{{ number_format($data['summary']['discount'], 2) }}</div>
                <div class="summary-label">Total Discounts</div>
            </td>
            <td>
                <div class="summary-value" style="color: #7a2f3d;">
                    ₱{{ number_format($data['summary']['gross_total'], 2) }}</div>
                <div class="summary-label">Gross Total</div>
            </td>
            <td>
                <div class="summary-value">₱{{ number_format($data['summary']['average_sale'], 2) }}</div>
                <div class="summary-label">Avg Sale</div>
            </td>
        </tr>
    </table>

    {{-- DISCOUNTS & COMMISSION --}}
    <h2>Discounts &amp; Commission</h2>
    <table class="discount-grid">
        <tr>
            <td>
                <div class="discount-value" style="color: #b26a00;">
                    ₱{{ number_format($data['summary']['promo_discount'], 2) }}</div>
                <div class="discount-label">Promo Discount</div>
            </td>
            <td>
                <div class="discount-value" style="color: #1565c0;">
                    ₱{{ number_format($data['summary']['percentage_discount'], 2) }}</div>
                <div class="discount-label">% Discount</div>
            </td>
            <td>
                <div class="discount-value" style="color: #6a1b9a;">
                    ₱{{ number_format($data['summary']['referral_discount'], 2) }}</div>
                <div class="discount-label">Referral Discount</div>
            </td>
            <td>
                <div class="discount-value" style="color: #c2185b;">
                    ₱{{ number_format($data['summary']['commission'], 2) }}</div>
                <div class="discount-label">Commission</div>
            </td>
        </tr>
    </table>

    <div class="net-sales-row">
        <span>Net Sales (Gross − Commission)</span>
        <span>₱{{ number_format($data['summary']['net_sales'], 2) }}</span>
    </div>

    {{-- DAILY --}}
    <h2>Daily Revenue</h2>
    @if (count($data['daily']))
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th class="center">Txns</th>
                    <th class="right">Subtotal</th>
                    <th class="right">Discounts</th>
                    <th class="right">Promo</th>
                    <th class="right">%</th>
                    <th class="right">Referral</th>
                    <th class="right">Commission</th>
                    <th class="right">Gross</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['daily'] as $d)
                    <tr>
                        <td>{{ $d['date'] }}</td>
                        <td class="center">{{ $d['count'] }}</td>
                        <td class="right">₱{{ number_format($d['subtotal'] ?? 0, 2) }}</td>
                        <td class="right">₱{{ number_format($d['discount'] ?? 0, 2) }}</td>
                        <td class="right">₱{{ number_format($d['promo_discount'] ?? 0, 2) }}</td>
                        <td class="right">₱{{ number_format($d['percentage_discount'] ?? 0, 2) }}</td>
                        <td class="right">₱{{ number_format($d['referral_discount'] ?? 0, 2) }}</td>
                        <td class="right">₱{{ number_format($d['commission'] ?? 0, 2) }}</td>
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
                    <th class="right">Discounts</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['paymentBreakdown'] as $p)
                    <tr>
                        <td>{{ ucfirst($p['payment_method']) }}</td>
                        <td class="center">{{ $p['count'] }}</td>
                        <td class="right">₱{{ number_format($p['discount'] ?? 0, 2) }}</td>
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
                    <th class="right">Commission</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['cashierBreakdown'] as $c)
                    <tr>
                        <td>{{ $c['cashier_name'] }}</td>
                        <td class="center">{{ $c['count'] }}</td>
                        <td class="right">₱{{ number_format($c['commission'] ?? 0, 2) }}</td>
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
    @php
        // Handle both paginator and plain collection
        if ($data['transactions'] instanceof \Illuminate\Contracts\Pagination\Paginator) {
            $transactions = $data['transactions']->items();
        } else {
            $transactions = $data['transactions']->all ?? $data['transactions'];
        }
    @endphp

    <h2>Transactions ({{ is_countable($transactions) ? count($transactions) : $transactions->count() }})</h2>
    @if (count($transactions))
        <table>
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Date</th>
                    <th>Cashier</th>
                    <th>Payment</th>
                    <th class="center">Items</th>
                    <th class="right">Discounts</th>
                    <th class="right">Commission</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($transactions as $t)
                    <tr>
                        <td>{{ $t['reference_no'] }}</td>
                        <td>{{ $t['business_date'] }} {{ $t['created_at'] }}</td>
                        <td>{{ $t['cashier_name'] }}</td>
                        <td>{{ ucfirst($t['payment_method']) }}</td>
                        <td class="center">{{ $t['items_count'] }}</td>
                        <td class="right">₱{{ number_format($t['discount'] ?? 0, 2) }}</td>
                        <td class="right">₱{{ number_format($t['commission'] ?? 0, 2) }}</td>
                        <td class="right">₱{{ number_format($t['total'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">No transactions in this range.</p>
    @endif

    <div class="footer">
        MI Bella Vida · Sales Report · Generated {{ $generatedAt }}
    </div>
</body>

</html>