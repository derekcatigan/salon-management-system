{{-- resources\views\reports\inventory-pdf.blade.php --}}
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Inventory Report</title>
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

        h2 {
            font-size: 11px;
            margin: 14px 0 4px;
            border-bottom: 1px solid #ddd;
            padding-bottom: 2px;
        }

        .meta {
            text-align: center;
            font-size: 9px;
            color: #555;
            margin-bottom: 10px;
        }

        .filters {
            text-align: center;
            font-size: 9px;
            color: #555;
            margin-bottom: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 3px;
        }

        th,
        td {
            padding: 4px 5px;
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
            border: 1px solid #ddd;
            margin-top: 4px;
        }

        .summary-grid td {
            width: 25%;
            padding: 6px;
            text-align: center;
            background: #fdf0f3;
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

        .empty {
            color: #999;
            font-style: italic;
            padding: 8px;
            text-align: center;
        }

        .footer {
            text-align: center;
            font-size: 9px;
            color: #999;
            margin-top: 14px;
        }
    </style>
</head>

<body>
    <h1>MI BELLA VIDA — INVENTORY REPORT</h1>
    <div class="meta">Generated {{ $generatedAt }}</div>

    @php
        $filterBits = [];
        if ($data['filters']['q'])
            $filterBits[] = 'Search: "' . $data['filters']['q'] . '"';
        if ($data['filters']['category'] && $data['filters']['category'] !== 'All')
            $filterBits[] = 'Category: ' . $data['filters']['category'];
        if ($data['filters']['stock_state'] !== 'all')
            $filterBits[] = 'Stock: ' . ucwords(str_replace('_', ' ', $data['filters']['stock_state']));
    @endphp
    @if (count($filterBits))
        <div class="filters">{{ implode(' · ', $filterBits) }}</div>
    @endif

    {{-- SUMMARY --}}
    <h2>Summary</h2>
    <table class="summary-grid">
        <tr>
            <td>
                <div class="summary-value">{{ number_format($data['summary']['total_products']) }}</div>
                <div class="summary-label">Products</div>
            </td>
            <td>
                <div class="summary-value">{{ number_format($data['summary']['total_stock']) }}</div>
                <div class="summary-label">Units in Stock</div>
            </td>
            <td>
                <div class="summary-value">₱{{ number_format($data['summary']['total_value'], 2) }}</div>
                <div class="summary-label">Total Value</div>
            </td>
            <td>
                <div class="summary-value">₱{{ number_format($data['summary']['potential_profit'], 2) }}</div>
                <div class="summary-label">Potential Profit</div>
            </td>
        </tr>
    </table>
    <table class="summary-grid" style="margin-top: 4px;">
        <tr>
            <td>
                <div class="summary-value" style="color: #2e7d32;">{{ number_format($data['summary']['in_stock']) }}
                </div>
                <div class="summary-label">In Stock</div>
            </td>
            <td>
                <div class="summary-value" style="color: #b26a00;">{{ number_format($data['summary']['low_stock']) }}
                </div>
                <div class="summary-label">Low Stock</div>
            </td>
            <td>
                <div class="summary-value" style="color: #b00020;">{{ number_format($data['summary']['out_of_stock']) }}
                </div>
                <div class="summary-label">Out of Stock</div>
            </td>
            <td>
                <div class="summary-value">{{ number_format($data['summary']['sellable_count']) }}</div>
                <div class="summary-label">Sellable</div>
            </td>
        </tr>
    </table>
    <table class="summary-grid" style="margin-top: 4px;">
        <tr>
            <td>
                <div class="summary-value">{{ number_format($data['summary']['non_sellable_count']) }}</div>
                <div class="summary-label">Non-Sellable</div>
            </td>
            <td colspan="3" style="text-align: left; padding-left: 10px; font-size: 9px; color: #666;">
                Total Cost: <strong>₱{{ number_format($data['summary']['total_cost'], 2) }}</strong>
                &nbsp;·&nbsp;
                Units: <strong>{{ number_format($data['summary']['total_stock']) }}</strong>
            </td>
        </tr>
    </table>

    {{-- CATEGORY --}}
    <h2>By Category</h2>
    @if (count($data['categoryBreakdown']))
        <table>
            <thead>
                <tr>
                    <th>Category</th>
                    <th class="center">Products</th>
                    <th class="center">Total Stock</th>
                    <th class="right">Total Value</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['categoryBreakdown'] as $c)
                    <tr>
                        <td>{{ $c['category'] }}</td>
                        <td class="center">{{ number_format($c['count']) }}</td>
                        <td class="center">{{ number_format($c['total_stock']) }}</td>
                        <td class="right">₱{{ number_format($c['total_value'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">No categories yet.</p>
    @endif

    {{-- LOW STOCK --}}
    <h2>Low Stock Alerts</h2>
    @if (count($data['lowStockList']))
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Category</th>
                    <th class="center">Stock</th>
                    <th class="center">Reorder</th>
                    <th class="center">Unit</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['lowStockList'] as $p)
                    <tr>
                        <td>{{ $p['name'] }}</td>
                        <td>{{ $p['sku'] }}</td>
                        <td>{{ $p['category'] }}</td>
                        <td class="center">{{ $p['stock'] }}</td>
                        <td class="center">{{ $p['reorder_level'] }}</td>
                        <td class="center">{{ $p['unit'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">No low-stock items. Everything is above its reorder level.</p>
    @endif

    {{-- OUT OF STOCK --}}
    <h2>Out of Stock</h2>
    @if (count($data['outOfStockList']))
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Category</th>
                    <th class="center">Unit</th>
                    <th class="right">Price</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['outOfStockList'] as $p)
                    <tr>
                        <td>{{ $p['name'] }}</td>
                        <td>{{ $p['sku'] }}</td>
                        <td>{{ $p['category'] }}</td>
                        <td class="center">{{ $p['unit'] }}</td>
                        <td class="right">₱{{ number_format($p['price'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">No products are out of stock.</p>
    @endif

    {{-- ALL PRODUCTS --}}
    @php
        // Handle both paginator and plain collection
        if ($data['products'] instanceof \Illuminate\Contracts\Pagination\Paginator) {
            $products = $data['products']->items();
        } else {
            $products = $data['products']->all ?? $data['products'];
        }
    @endphp

    <h2>All Products ({{ is_countable($products) ? count($products) : $products->count() }})</h2>
    @if (count($products))
        <table>
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product</th>
                    <th>Category</th>
                    <th class="center">Stock</th>
                    <th class="center">Unit</th>
                    <th class="right">Price</th>
                    <th class="right">Value</th>
                    <th class="center">Sellable</th>
                    <th class="center">State</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($products as $p)
                    <tr>
                        <td>{{ $p['sku'] }}</td>
                        <td>{{ $p['name'] }}</td>
                        <td>{{ $p['category'] }}</td>
                        <td class="center">{{ number_format($p['stock']) }}</td>
                        <td class="center">{{ $p['unit'] }}</td>
                        <td class="right">₱{{ number_format($p['price'], 2) }}</td>
                        <td class="right">₱{{ number_format($p['stock_value'], 2) }}</td>
                        <td class="center">
                            @if ($p['sellable'] ?? true)
                                <span style="color: #2e7d32;">Yes</span>
                            @else
                                <span style="color: #b00020;">No</span>
                            @endif
                        </td>
                        <td class="center">{{ ucwords(str_replace('_', ' ', $p['state'])) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">No products match the current filters.</p>
    @endif

    <div class="footer">
        MI Bella Vida · Inventory Report · Generated {{ $generatedAt }}
    </div>
</body>

</html>