<?php

namespace App\Http\Controllers\Reports;

use App\Enum\RoleEnum;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(): Response
    {
        $user = auth()->user();

        if (! in_array($user->role, [RoleEnum::Admin, RoleEnum::Staff], true)) {
            abort(403, 'Reports are only available to admin and staff.');
        }

        return Inertia::render('Reports/ReportPage');
    }

    public function sales(Request $request): Response
    {
        $user = auth()->user();

        if ($user->role !== RoleEnum::Admin) {
            abort(403, 'Sales report is admin-only.');
        }

        /* ------------------------------------------------------------------ */
        /* Filters */
        /* ------------------------------------------------------------------ */
        $defaultFrom = now()->startOfMonth()->toDateString();
        $defaultTo = now()->toDateString();

        $from = $request->query('from', $defaultFrom);
        $to = $request->query('to', $defaultTo);
        $payment = $request->query('payment');   // cash | card | gcash | other | null
        $cashierId = $request->query('cashier_id'); // uuid | null

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        /* ------------------------------------------------------------------ */
        /* Base query */
        /* ------------------------------------------------------------------ */
        $base = Sale::query()
            ->where('status', 'completed')
            ->whereBetween('business_date', [$from, $to]);

        if ($payment) {
            $base->where('payment_method', $payment);
        }

        if ($cashierId) {
            $base->where('cashier_id', $cashierId);
        }

        /* ------------------------------------------------------------------ */
        /* Summary numbers */
        /* ------------------------------------------------------------------ */
        $summary = (clone $base)
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('COALESCE(SUM(subtotal), 0) as subtotal')
            ->selectRaw('COALESCE(SUM(discount), 0) as discount')
            ->selectRaw('COALESCE(SUM(total), 0) as gross_total')
            ->first();

        /* ------------------------------------------------------------------ */
        /* Daily trend (grouped by business_date) */
        /* ------------------------------------------------------------------ */
        $daily = (clone $base)
            ->select(
                'business_date',
                DB::raw('COUNT(*) as count'),
                DB::raw('COALESCE(SUM(total), 0) as total'),
            )
            ->groupBy('business_date')
            ->orderBy('business_date')
            ->get()
            ->map(fn ($row) => [
                'date' => Carbon::parse($row->business_date)->format('Y-m-d'),
                'count' => (int) $row->count,
                'total' => (float) $row->total,
            ]);

        $dailyMax = (float) ($daily->max('total') ?? 0);

        /* ------------------------------------------------------------------ */
        /* Payment method breakdown */
        /* ------------------------------------------------------------------ */
        $paymentBreakdown = (clone $base)
            ->select(
                'payment_method',
                DB::raw('COUNT(*) as count'),
                DB::raw('COALESCE(SUM(total), 0) as total'),
            )
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'payment_method' => $row->payment_method,
                'count' => (int) $row->count,
                'total' => (float) $row->total,
            ]);

        /* ------------------------------------------------------------------ */
        /* Cashier breakdown */
        /* ------------------------------------------------------------------ */
        $cashierBreakdown = (clone $base)
            ->select(
                'cashier_id',
                DB::raw('COUNT(*) as count'),
                DB::raw('COALESCE(SUM(total), 0) as total'),
            )
            ->groupBy('cashier_id')
            ->orderByDesc('total')
            ->get();

        $cashierNames = User::query()
            ->whereIn('id', $cashierBreakdown->pluck('cashier_id'))
            ->with('profile')
            ->get()
            ->mapWithKeys(function (User $u) {
                $name = trim(
                    ($u->profile?->firstname ?? '').' '.($u->profile?->lastname ?? '')
                );

                return [$u->id => $name !== '' ? $name : $u->email];
            });

        $cashierBreakdown = $cashierBreakdown->map(fn ($row) => [
            'cashier_id' => $row->cashier_id,
            'cashier_name' => $cashierNames[$row->cashier_id] ?? '—',
            'count' => (int) $row->count,
            'total' => (float) $row->total,
        ]);

        /* ------------------------------------------------------------------ */
        /* Top items (services + products combined) */
        /* ------------------------------------------------------------------ */
        $topItemsQuery = SaleItem::query()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.business_date', [$from, $to]);

        if ($payment) {
            $topItemsQuery->where('sales.payment_method', $payment);
        }

        if ($cashierId) {
            $topItemsQuery->where('sales.cashier_id', $cashierId);
        }

        $topItems = $topItemsQuery
            ->select(
                'sale_items.item_type',
                'sale_items.item_name',
                'sale_items.item_sku',
                DB::raw('SUM(sale_items.quantity) as quantity_sold'),
                DB::raw('SUM(sale_items.line_total) as total_sales'),
            )
            ->groupBy('sale_items.item_type', 'sale_items.item_name', 'sale_items.item_sku')
            ->orderByDesc('total_sales')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'item_type' => $row->item_type,
                'item_name' => $row->item_name,
                'item_sku' => $row->item_sku,
                'quantity_sold' => (int) $row->quantity_sold,
                'total_sales' => (float) $row->total_sales,
            ]);

        /* ------------------------------------------------------------------ */
        /* Transaction list (paginated) */
        /* ------------------------------------------------------------------ */
        $transactions = (clone $base)
            ->with('cashier.profile')
            ->withCount('items')
            ->orderByDesc('business_date')
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Sale $s) => [
                'id' => $s->id,
                'reference_no' => $s->reference_no,
                'business_date' => $s->business_date?->format('Y-m-d'),
                'created_at' => $s->created_at?->format('H:i'),
                'cashier_name' => trim(
                    ($s->cashier?->profile?->firstname ?? '').' '.
                    ($s->cashier?->profile?->lastname ?? '')
                ) ?: ($s->cashier?->email ?? '—'),
                'payment_method' => $s->payment_method,
                'items_count' => $s->items_count,
                'subtotal' => (float) $s->subtotal,
                'discount' => (float) $s->discount,
                'total' => (float) $s->total,
            ]);

        /* ------------------------------------------------------------------ */
        /* Cashiers list (for the filter dropdown) */
        /* ------------------------------------------------------------------ */
        $cashiers = User::query()
            ->whereIn('role', [RoleEnum::Admin->value, RoleEnum::Staff->value])
            ->with('profile')
            ->orderBy('email')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => trim(
                    ($u->profile?->firstname ?? '').' '.($u->profile?->lastname ?? '')
                ) ?: $u->email,
            ]);

        return Inertia::render('Reports/SalesReport', [
            'summary' => [
                'count' => (int) ($summary->count ?? 0),
                'subtotal' => (float) ($summary->subtotal ?? 0),
                'discount' => (float) ($summary->discount ?? 0),
                'gross_total' => (float) ($summary->gross_total ?? 0),
                'average_sale' => $summary->count > 0
                    ? (float) $summary->gross_total / (int) $summary->count
                    : 0.0,
            ],
            'daily' => $daily,
            'dailyMax' => $dailyMax,
            'paymentBreakdown' => $paymentBreakdown,
            'cashierBreakdown' => $cashierBreakdown,
            'topItems' => $topItems,
            'transactions' => $transactions,
            'cashiers' => $cashiers,
            'filters' => [
                'from' => $from,
                'to' => $to,
                'payment' => $payment,
                'cashier_id' => $cashierId,
            ],
        ]);
    }

    public function inventory(Request $request): Response
    {
        $user = auth()->user();

        if (! in_array($user->role, [RoleEnum::Admin, RoleEnum::Staff], true)) {
            abort(403, 'Inventory report is not available for your role.');
        }

        /* ------------------------------------------------------------------ */
        /* Filters */
        /* ------------------------------------------------------------------ */
        $search = trim((string) $request->query('q', ''));
        $category = $request->query('category', 'All');
        $stockState = $request->query('stock_state', 'all'); // all | in_stock | low_stock | out_of_stock
        $sort = $request->query('sort', 'name');
        $dir = $request->query('dir', 'asc') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['name', 'sku', 'category', 'stock', 'price', 'cost', 'reorder_level'];
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'name';
        }

        /* ------------------------------------------------------------------ */
        /* Base query */
        /* ------------------------------------------------------------------ */
        $base = Product::query()->search($search);

        if ($category && $category !== 'All') {
            $base->where('category', $category);
        }

        if ($stockState === 'in_stock') {
            $base->whereColumn('stock', '>', 'reorder_level');
        } elseif ($stockState === 'low_stock') {
            $base->lowStock();
        } elseif ($stockState === 'out_of_stock') {
            $base->outOfStock();
        }

        /* ------------------------------------------------------------------ */
        /* Summary numbers */
        /* ------------------------------------------------------------------ */
        $allProducts = Product::query()->get();

        $totalStock = (int) $allProducts->sum('stock');
        $totalValue = (float) $allProducts->sum(fn ($p) => (float) $p->stock * (float) $p->price);
        $totalCost = (float) $allProducts->sum(fn ($p) => (float) $p->stock * (float) $p->cost);

        $lowStockCount = $allProducts->filter(
            fn ($p) => $p->stock > 0 && $p->stock <= $p->reorder_level
        )->count();
        $outOfStockCount = $allProducts->where('stock', 0)->count();
        $inStockCount = $allProducts->filter(
            fn ($p) => $p->stock > $p->reorder_level
        )->count();

        /* ------------------------------------------------------------------ */
        /* Categories list */
        /* ------------------------------------------------------------------ */
        $categories = $allProducts->pluck('category')->filter()->unique()->sort()->values();
        $categoryOptions = collect(['All'])->merge($categories);

        /* ------------------------------------------------------------------ */
        /* Category breakdown (count + value) */
        /* ------------------------------------------------------------------ */
        $categoryBreakdown = $allProducts
            ->groupBy('category')
            ->map(fn ($items, $cat) => [
                'category' => $cat ?: '—',
                'count' => $items->count(),
                'total_stock' => (int) $items->sum('stock'),
                'total_value' => (float) $items->sum(fn ($p) => (float) $p->stock * (float) $p->price),
            ])
            ->sortByDesc('total_value')
            ->values();

        /* ------------------------------------------------------------------ */
        /* Low stock list (top 10 by urgency) */
        /* ------------------------------------------------------------------ */
        $lowStockList = $allProducts
            ->filter(fn ($p) => $p->stock > 0 && $p->stock <= $p->reorder_level)
            ->sortBy('stock')
            ->take(10)
            ->values()
            ->map(fn ($p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'category' => $p->category,
                'stock' => (int) $p->stock,
                'reorder_level' => (int) $p->reorder_level,
                'unit' => $p->unit,
                'price' => (float) $p->price,
            ]);

        /* ------------------------------------------------------------------ */
        /* Out of stock list */
        /* ------------------------------------------------------------------ */
        $outOfStockList = $allProducts
            ->where('stock', 0)
            ->sortBy('name')
            ->take(10)
            ->values()
            ->map(fn ($p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'category' => $p->category,
                'unit' => $p->unit,
                'price' => (float) $p->price,
            ]);

        /* ------------------------------------------------------------------ */
        /* Paginated product list (respects filters + sort) */
        /* ------------------------------------------------------------------ */
        $products = (clone $base)
            ->orderBy($sort, $dir)
            ->paginate(20)
            ->withQueryString()
            ->through(fn ($p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'category' => $p->category,
                'brand' => $p->brand,
                'unit' => $p->unit,
                'stock' => (int) $p->stock,
                'reorder_level' => (int) $p->reorder_level,
                'price' => (float) $p->price,
                'cost' => (float) $p->cost,
                'stock_value' => (float) $p->stock * (float) $p->price,
                'state' => $p->stock === 0
                    ? 'out_of_stock'
                    : ($p->stock <= $p->reorder_level ? 'low_stock' : 'in_stock'),
            ]);

        return Inertia::render('Reports/InventoryReport', [
            'summary' => [
                'total_products' => $allProducts->count(),
                'total_stock' => $totalStock,
                'total_value' => $totalValue,
                'total_cost' => $totalCost,
                'potential_profit' => $totalValue - $totalCost,
                'in_stock' => $inStockCount,
                'low_stock' => $lowStockCount,
                'out_of_stock' => $outOfStockCount,
                'sellable_count' => $allProducts->where('sellable', true)->count(),
                'non_sellable_count' => $allProducts->where('sellable', false)->count(),
            ],
            'categoryBreakdown' => $categoryBreakdown,
            'lowStockList' => $lowStockList,
            'outOfStockList' => $outOfStockList,
            'products' => $products,
            'categories' => $categoryOptions,
            'filters' => [
                'q' => $search,
                'category' => $category,
                'stock_state' => $stockState,
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }
}
