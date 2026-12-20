{{-- resources\views\teller\report-export.blade.php --}}
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Teller Report</title>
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
            margin: 0 0 2px;
            text-align: center;
        }

        .meta {
            text-align: center;
            font-size: 10px;
            color: #555;
            margin-bottom: 12px;
        }

        .meta .row {
            margin: 1px 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        th,
        td {
            padding: 4px 5px;
            font-size: 8.5px;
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

        tr.total td {
            background: #fdf0f3;
            font-weight: bold;
            border-top: 2px solid #c9a44c;
        }

        .footer {
            text-align: center;
            font-size: 9px;
            color: #999;
            margin-top: 16px;
        }

        .empty {
            color: #999;
            font-style: italic;
            padding: 10px;
            text-align: center;
        }
    </style>
</head>

<body>
    <h1>MI BELLA VIDA — TELLER REPORT</h1>
    <div class="meta">
        <div class="row">{{ $meta['period_label'] }}</div>
        <div class="row">Cashier: {{ $meta['cashier_label'] }}</div>
    </div>

    @if (count($dates))
        <table>
            <thead>
                <tr>
                    <th>Business Date</th>
                    <th>Cashier</th>
                    <th class="center">Txns</th>
                    <th class="right">Revenue</th>
                    <th class="right">Subtotal</th>
                    <th class="right">Discounts</th>
                    <th class="right">Promo</th>
                    <th class="right">% Disc</th>
                    <th class="right">Referral</th>
                    <th class="right">Commission</th>
                    <th class="right">Beginning</th>
                    <th class="right">Cash In</th>
                    <th class="right">Cash Out</th>
                    <th class="right">Expected Drawer</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($dates as $d)
                    <tr>
                        <td>{{ $d['business_date'] }}</td>
                        <td>{{ $d['cashier_name'] }}</td>
                        <td class="center">{{ $d['sale_count'] }}</td>
                        <td class="right">₱{{ number_format($d['total_revenue'], 2) }}</td>
                        <td class="right">₱{{ number_format($d['subtotal'], 2) }}</td>
                        <td class="right">₱{{ number_format($d['discount_total'], 2) }}</td>
                        <td class="right">₱{{ number_format($d['promo_discount'], 2) }}</td>
                        <td class="right">₱{{ number_format($d['percentage_discount'], 2) }}</td>
                        <td class="right">₱{{ number_format($d['referral_discount'], 2) }}</td>
                        <td class="right">₱{{ number_format($d['commission_total'], 2) }}</td>
                        <td class="right">₱{{ number_format($d['cash_beginning'], 2) }}</td>
                        <td class="right">₱{{ number_format($d['cash_in'], 2) }}</td>
                        <td class="right">₱{{ number_format($d['cash_out'], 2) }}</td>
                        <td class="right">₱{{ number_format($d['expected_drawer'], 2) }}</td>
                    </tr>
                @endforeach

                <tr class="total">
                    <td colspan="2">TOTALS</td>
                    <td class="center">{{ $totals['sale_count'] }}</td>
                    <td class="right">₱{{ number_format($totals['total_revenue'], 2) }}</td>
                    <td class="right">₱{{ number_format($totals['subtotal'], 2) }}</td>
                    <td class="right">₱{{ number_format($totals['discount_total'], 2) }}</td>
                    <td class="right">₱{{ number_format($totals['promo_discount'], 2) }}</td>
                    <td class="right">₱{{ number_format($totals['percentage_discount'], 2) }}</td>
                    <td class="right">₱{{ number_format($totals['referral_discount'], 2) }}</td>
                    <td class="right">₱{{ number_format($totals['commission_total'], 2) }}</td>
                    <td class="right">₱{{ number_format($totals['cash_beginning'], 2) }}</td>
                    <td class="right">₱{{ number_format($totals['cash_in'], 2) }}</td>
                    <td class="right">₱{{ number_format($totals['cash_out'], 2) }}</td>
                    <td class="right">₱{{ number_format($totals['expected_drawer'], 2) }}</td>
                </tr>
            </tbody>
        </table>
    @else
        <p class="empty">No shifts found for the selected filters.</p>
    @endif

    <div class="footer">
        Generated {{ $generatedAt }}
    </div>
</body>

</html>