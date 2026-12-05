<?php

namespace App\Http\Controllers\Reports;

use App\Enum\RoleEnum;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        $payment = $request->query('payment');
        $cashierId = $request->query('cashier_id');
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

    /* ------------------------------------------------------------------ */
    /* Excel export */
    /* ------------------------------------------------------------------ */
    public function exportSalesExcel(Request $request): StreamedResponse
    {
        $user = auth()->user();

        if ($user->role !== RoleEnum::Admin) {
            abort(403, 'Sales report is admin-only.');
        }

        $data = $this->buildSalesReportData($request);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sales Report');

        /* ---------- Title block ---------- */
        $sheet->setCellValue('A1', 'MI BELLA VIDA — SALES REPORT');
        $sheet->mergeCells('A1:F1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', 'Period: '.$data['filters']['from'].' to '.$data['filters']['to']);
        $sheet->mergeCells('A2:F2');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        if ($data['filters']['payment']) {
            $sheet->setCellValue('A3', 'Payment method: '.$data['filters']['payment']);
            $sheet->mergeCells('A3:F3');
        }
        if ($data['filters']['cashier_id']) {
            $cashierLabel = collect($data['cashiers'])->firstWhere('id', $data['filters']['cashier_id'])['name'] ?? '—';
            $sheet->setCellValue('A3', 'Cashier: '.$cashierLabel);
            $sheet->mergeCells('A3:F3');
        }

        $row = 5;

        /* ---------- Summary block ---------- */
        $sheet->setCellValue("A{$row}", 'SUMMARY');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $summaryRows = [
            ['Transactions', $data['summary']['count']],
            ['Subtotal', number_format($data['summary']['subtotal'], 2)],
            ['Discounts', number_format($data['summary']['discount'], 2)],
            ['Gross Total', number_format($data['summary']['gross_total'], 2)],
            ['Average Sale', number_format($data['summary']['average_sale'], 2)],
        ];

        foreach ($summaryRows as $i => $pair) {
            $sheet->setCellValue("A{$row}", $pair[0]);
            $sheet->setCellValue("B{$row}", $pair[1]);
            $row++;
        }

        $row += 1;

        /* ---------- Daily trend ---------- */
        $sheet->setCellValue("A{$row}", 'DAILY REVENUE');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Date');
        $sheet->setCellValue("B{$row}", 'Sales');
        $sheet->setCellValue("C{$row}", 'Total');
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4E9EC']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ];
        $sheet->getStyle("A{$row}:C{$row}")->applyFromArray($headerStyle);
        $row++;

        foreach ($data['daily'] as $d) {
            $sheet->setCellValue("A{$row}", $d['date']);
            $sheet->setCellValue("B{$row}", $d['count']);
            $sheet->setCellValue("C{$row}", number_format($d['total'], 2));
            $row++;
        }

        $row += 1;

        /* ---------- Payment breakdown ---------- */
        $sheet->setCellValue("A{$row}", 'BY PAYMENT METHOD');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Method');
        $sheet->setCellValue("B{$row}", 'Count');
        $sheet->setCellValue("C{$row}", 'Total');
        $sheet->getStyle("A{$row}:C{$row}")->applyFromArray($headerStyle);
        $row++;

        foreach ($data['paymentBreakdown'] as $p) {
            $sheet->setCellValue("A{$row}", ucfirst($p['payment_method']));
            $sheet->setCellValue("B{$row}", $p['count']);
            $sheet->setCellValue("C{$row}", number_format($p['total'], 2));
            $row++;
        }

        $row += 1;

        /* ---------- Cashier breakdown ---------- */
        $sheet->setCellValue("A{$row}", 'BY CASHIER');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Cashier');
        $sheet->setCellValue("B{$row}", 'Sales');
        $sheet->setCellValue("C{$row}", 'Total');
        $sheet->getStyle("A{$row}:C{$row}")->applyFromArray($headerStyle);
        $row++;

        foreach ($data['cashierBreakdown'] as $c) {
            $sheet->setCellValue("A{$row}", $c['cashier_name']);
            $sheet->setCellValue("B{$row}", $c['count']);
            $sheet->setCellValue("C{$row}", number_format($c['total'], 2));
            $row++;
        }

        $row += 1;

        /* ---------- Top items ---------- */
        $sheet->setCellValue("A{$row}", 'TOP ITEMS');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Rank');
        $sheet->setCellValue("B{$row}", 'Item');
        $sheet->setCellValue("C{$row}", 'Type');
        $sheet->setCellValue("D{$row}", 'Qty');
        $sheet->setCellValue("E{$row}", 'Total');
        $sheet->getStyle("A{$row}:E{$row}")->applyFromArray($headerStyle);
        $row++;

        foreach ($data['topItems'] as $i => $item) {
            $sheet->setCellValue("A{$row}", $i + 1);
            $sheet->setCellValue("B{$row}", $item['item_name']);
            $sheet->setCellValue("C{$row}", ucfirst($item['item_type']));
            $sheet->setCellValue("D{$row}", $item['quantity_sold']);
            $sheet->setCellValue("E{$row}", number_format($item['total_sales'], 2));
            $row++;
        }

        $row += 1;

        /* ---------- Transactions ---------- */
        $sheet->setCellValue("A{$row}", 'TRANSACTIONS');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Reference');
        $sheet->setCellValue("B{$row}", 'Date');
        $sheet->setCellValue("C{$row}", 'Cashier');
        $sheet->setCellValue("D{$row}", 'Payment');
        $sheet->setCellValue("E{$row}", 'Items');
        $sheet->setCellValue("F{$row}", 'Total');
        $sheet->getStyle("A{$row}:F{$row}")->applyFromArray($headerStyle);
        $row++;

        foreach ($data['transactions'] as $t) {
            $sheet->setCellValue("A{$row}", $t['reference_no']);
            $sheet->setCellValue("B{$row}", $t['business_date']);
            $sheet->setCellValue("C{$row}", $t['cashier_name']);
            $sheet->setCellValue("D{$row}", ucfirst($t['payment_method']));
            $sheet->setCellValue("E{$row}", $t['items_count']);
            $sheet->setCellValue("F{$row}", number_format($t['total'], 2));
            $row++;
        }

        /* ---------- Auto width ---------- */
        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        /* ---------- Stream to browser ---------- */
        $filename = 'sales-report-'.$data['filters']['from'].'-to-'.$data['filters']['to'].'.xlsx';

        $writer = new XlsxWriter($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* PDF export */
    /* ------------------------------------------------------------------ */
    public function exportSalesPdf(Request $request): HttpResponse
    {
        $user = auth()->user();

        if ($user->role !== RoleEnum::Admin) {
            abort(403, 'Sales report is admin-only.');
        }

        $data = $this->buildSalesReportData($request);

        $pdf = Pdf::loadView('reports.sales-pdf', [
            'data' => $data,
            'generatedAt' => now()->format('M d, Y h:i A'),
        ])->setPaper('a4', 'portrait');

        $filename = 'sales-report-'.$data['filters']['from'].'-to-'.$data['filters']['to'].'.pdf';

        return $pdf->download($filename);
    }

    /* ------------------------------------------------------------------ */
    /* Shared data builder — used by Excel + PDF */
    /* ------------------------------------------------------------------ */
    private function buildSalesReportData(Request $request): array
    {
        $defaultFrom = now()->startOfMonth()->toDateString();
        $defaultTo = now()->toDateString();

        $from = $request->query('from', $defaultFrom);
        $to = $request->query('to', $defaultTo);
        $payment = $request->query('payment');
        $cashierId = $request->query('cashier_id');

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $base = Sale::query()
            ->where('status', 'completed')
            ->whereBetween('business_date', [$from, $to]);

        if ($payment) {
            $base->where('payment_method', $payment);
        }
        if ($cashierId) {
            $base->where('cashier_id', $cashierId);
        }

        $summary = (clone $base)
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('COALESCE(SUM(subtotal), 0) as subtotal')
            ->selectRaw('COALESCE(SUM(discount), 0) as discount')
            ->selectRaw('COALESCE(SUM(total), 0) as gross_total')
            ->first();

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

        $cashierBreakdownRaw = (clone $base)
            ->select(
                'cashier_id',
                DB::raw('COUNT(*) as count'),
                DB::raw('COALESCE(SUM(total), 0) as total'),
            )
            ->groupBy('cashier_id')
            ->orderByDesc('total')
            ->get();

        $cashierNames = User::query()
            ->whereIn('id', $cashierBreakdownRaw->pluck('cashier_id'))
            ->with('profile')
            ->get()
            ->mapWithKeys(function (User $u) {
                $name = trim(
                    ($u->profile?->firstname ?? '').' '.($u->profile?->lastname ?? '')
                );

                return [$u->id => $name !== '' ? $name : $u->email];
            });

        $cashierBreakdown = $cashierBreakdownRaw->map(fn ($row) => [
            'cashier_id' => $row->cashier_id,
            'cashier_name' => $cashierNames[$row->cashier_id] ?? '—',
            'count' => (int) $row->count,
            'total' => (float) $row->total,
        ]);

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

        $transactions = (clone $base)
            ->with('cashier.profile')
            ->withCount('items')
            ->orderByDesc('business_date')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Sale $s) => [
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

        return [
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
        ];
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

    /* ------------------------------------------------------------------ */
    /* Inventory report — Excel export */
    /* ------------------------------------------------------------------ */
    public function exportInventoryExcel(Request $request): StreamedResponse
    {
        $user = auth()->user();

        if (! in_array($user->role, [RoleEnum::Admin, RoleEnum::Staff], true)) {
            abort(403, 'Inventory report is not available for your role.');
        }

        $data = $this->buildInventoryReportData($request);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Inventory Report');

        /* -------- Title block -------- */
        $sheet->setCellValue('A1', 'MI BELLA VIDA — INVENTORY REPORT');
        $sheet->mergeCells('A1:F1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', 'Generated: '.now()->format('M d, Y h:i A'));
        $sheet->mergeCells('A2:F2');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $filterBits = [];
        if ($data['filters']['q']) {
            $filterBits[] = 'Search: "'.$data['filters']['q'].'"';
        }
        if ($data['filters']['category'] && $data['filters']['category'] !== 'All') {
            $filterBits[] = 'Category: '.$data['filters']['category'];
        }
        if ($data['filters']['stock_state'] !== 'all') {
            $filterBits[] = 'Stock: '.str_replace('_', ' ', ucfirst($data['filters']['stock_state']));
        }
        if (! empty($filterBits)) {
            $sheet->setCellValue('A3', implode('  ·  ', $filterBits));
            $sheet->mergeCells('A3:F3');
            $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4E9EC']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ];

        $row = 5;

        /* -------- Summary -------- */
        $sheet->setCellValue("A{$row}", 'SUMMARY');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $summaryPairs = [
            ['Total Products', $data['summary']['total_products']],
            ['Total Units in Stock', $data['summary']['total_stock']],
            ['Sellable Products', $data['summary']['sellable_count']],
            ['Non-Sellable Products', $data['summary']['non_sellable_count']],
            ['Total Value (Selling Price)', number_format($data['summary']['total_value'], 2)],
            ['Total Cost', number_format($data['summary']['total_cost'], 2)],
            ['Potential Profit', number_format($data['summary']['potential_profit'], 2)],
            ['In Stock (above reorder)', $data['summary']['in_stock']],
            ['Low Stock', $data['summary']['low_stock']],
            ['Out of Stock', $data['summary']['out_of_stock']],
        ];

        foreach ($summaryPairs as $pair) {
            $sheet->setCellValue("A{$row}", $pair[0]);
            $sheet->setCellValue("B{$row}", $pair[1]);
            $row++;
        }

        $row += 1;

        /* -------- Category breakdown -------- */
        $sheet->setCellValue("A{$row}", 'BY CATEGORY');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Category');
        $sheet->setCellValue("B{$row}", 'Products');
        $sheet->setCellValue("C{$row}", 'Total Stock');
        $sheet->setCellValue("D{$row}", 'Total Value');
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray($headerStyle);
        $row++;

        foreach ($data['categoryBreakdown'] as $c) {
            $sheet->setCellValue("A{$row}", $c['category']);
            $sheet->setCellValue("B{$row}", $c['count']);
            $sheet->setCellValue("C{$row}", $c['total_stock']);
            $sheet->setCellValue("D{$row}", number_format($c['total_value'], 2));
            $row++;
        }

        $row += 1;

        /* -------- Low stock -------- */
        $sheet->setCellValue("A{$row}", 'LOW STOCK ALERTS');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Product');
        $sheet->setCellValue("B{$row}", 'SKU');
        $sheet->setCellValue("C{$row}", 'Category');
        $sheet->setCellValue("D{$row}", 'Stock');
        $sheet->setCellValue("E{$row}", 'Reorder Level');
        $sheet->setCellValue("F{$row}", 'Unit');
        $sheet->getStyle("A{$row}:F{$row}")->applyFromArray($headerStyle);
        $row++;

        if (empty($data['lowStockList'])) {
            $sheet->setCellValue("A{$row}", 'No low-stock items.');
            $sheet->mergeCells("A{$row}:F{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setItalic(true);
            $row++;
        } else {
            foreach ($data['lowStockList'] as $p) {
                $sheet->setCellValue("A{$row}", $p['name']);
                $sheet->setCellValue("B{$row}", $p['sku']);
                $sheet->setCellValue("C{$row}", $p['category']);
                $sheet->setCellValue("D{$row}", $p['stock']);
                $sheet->setCellValue("E{$row}", $p['reorder_level']);
                $sheet->setCellValue("F{$row}", $p['unit']);
                $row++;
            }
        }

        $row += 1;

        /* -------- Out of stock -------- */
        $sheet->setCellValue("A{$row}", 'OUT OF STOCK');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Product');
        $sheet->setCellValue("B{$row}", 'SKU');
        $sheet->setCellValue("C{$row}", 'Category');
        $sheet->setCellValue("D{$row}", 'Unit');
        $sheet->setCellValue("E{$row}", 'Price');
        $sheet->getStyle("A{$row}:E{$row}")->applyFromArray($headerStyle);
        $row++;

        if (empty($data['outOfStockList'])) {
            $sheet->setCellValue("A{$row}", 'No products are out of stock.');
            $sheet->mergeCells("A{$row}:E{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setItalic(true);
            $row++;
        } else {
            foreach ($data['outOfStockList'] as $p) {
                $sheet->setCellValue("A{$row}", $p['name']);
                $sheet->setCellValue("B{$row}", $p['sku']);
                $sheet->setCellValue("C{$row}", $p['category']);
                $sheet->setCellValue("D{$row}", $p['unit']);
                $sheet->setCellValue("E{$row}", number_format($p['price'], 2));
                $row++;
            }
        }

        $row += 1;

        /* -------- All products (respects filters) -------- */
        $sheet->setCellValue("A{$row}", 'ALL PRODUCTS');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'SKU');
        $sheet->setCellValue("B{$row}", 'Product');
        $sheet->setCellValue("C{$row}", 'Category');
        $sheet->setCellValue("D{$row}", 'Stock');
        $sheet->setCellValue("E{$row}", 'Unit');
        $sheet->setCellValue("F{$row}", 'Price');
        $sheet->setCellValue("G{$row}", 'Stock Value');
        $sheet->setCellValue("H{$row}", 'State');
        $sheet->getStyle("A{$row}:H{$row}")->applyFromArray($headerStyle);
        $row++;

        if (empty($data['products'])) {
            $sheet->setCellValue("A{$row}", 'No products match the current filters.');
            $sheet->mergeCells("A{$row}:H{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setItalic(true);
            $row++;
        } else {
            foreach ($data['products'] as $p) {
                $sheet->setCellValue("A{$row}", $p['sku']);
                $sheet->setCellValue("B{$row}", $p['name']);
                $sheet->setCellValue("C{$row}", $p['category']);
                $sheet->setCellValue("D{$row}", $p['stock']);
                $sheet->setCellValue("E{$row}", $p['unit']);
                $sheet->setCellValue("F{$row}", number_format($p['price'], 2));
                $sheet->setCellValue("G{$row}", number_format($p['stock_value'], 2));
                $sheet->setCellValue("H{$row}", ucwords(str_replace('_', ' ', $p['state'])));
                $row++;
            }
        }

        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'inventory-report-'.now()->format('Ymd-His').'.xlsx';

        $writer = new XlsxWriter($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Inventory report — PDF export */
    /* ------------------------------------------------------------------ */
    public function exportInventoryPdf(Request $request): HttpResponse
    {
        $user = auth()->user();

        if (! in_array($user->role, [RoleEnum::Admin, RoleEnum::Staff], true)) {
            abort(403, 'Inventory report is not available for your role.');
        }

        $data = $this->buildInventoryReportData($request);

        $pdf = Pdf::loadView('reports.inventory-pdf', [
            'data' => $data,
            'generatedAt' => now()->format('M d, Y h:i A'),
        ])->setPaper('a4', 'portrait');

        $filename = 'inventory-report-'.now()->format('Ymd-His').'.pdf';

        return $pdf->download($filename);
    }

    /* ------------------------------------------------------------------ */
    /* Shared inventory data builder */
    /* ------------------------------------------------------------------ */
    private function buildInventoryReportData(Request $request): array
    {
        $search = trim((string) $request->query('q', ''));
        $category = $request->query('category', 'All');
        $stockState = $request->query('stock_state', 'all');
        $sort = $request->query('sort', 'name');
        $dir = $request->query('dir', 'asc') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['name', 'sku', 'category', 'stock', 'price', 'cost', 'reorder_level'];
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'name';
        }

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

        $categoryBreakdown = $allProducts
            ->groupBy('category')
            ->map(fn ($items, $cat) => [
                'category' => $cat ?: '—',
                'count' => $items->count(),
                'total_stock' => (int) $items->sum('stock'),
                'total_value' => (float) $items->sum(fn ($p) => (float) $p->stock * (float) $p->price),
            ])
            ->sortByDesc('total_value')
            ->values()
            ->all();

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
            ])
            ->all();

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
            ])
            ->all();

        $products = (clone $base)
            ->orderBy($sort, $dir)
            ->get()
            ->map(fn ($p) => [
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
            ])
            ->all();

        return [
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
            'filters' => [
                'q' => $search,
                'category' => $category,
                'stock_state' => $stockState,
                'sort' => $sort,
                'dir' => $dir,
            ],
        ];
    }
}
