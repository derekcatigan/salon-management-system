<?php

namespace App\Http\Controllers\Reports;

use App\Enum\RoleEnum;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Pagination\Paginator;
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
    /* ================================================================== */
    /* LANDING */
    /* ================================================================== */

    public function index(): Response
    {
        $user = auth()->user();
        if (! in_array($user->role, [RoleEnum::Admin, RoleEnum::Staff], true)) {
            abort(403);
        }

        return Inertia::render('Reports/ReportPage');
    }

    /* ================================================================== */
    /* SALES REPORT */
    /* ================================================================== */

    public function sales(Request $request): Response
    {
        $this->ensureAdmin();

        $data = $this->buildSalesReportData($request);

        return Inertia::render('Reports/SalesReport', [
            'summary' => $data['summary'],
            'daily' => $data['daily'],
            'dailyMax' => $data['dailyMax'],
            'paymentBreakdown' => $data['paymentBreakdown'],
            'cashierBreakdown' => $data['cashierBreakdown'],
            'topItems' => $data['topItems'],
            'transactions' => $data['transactions'],
            'cashiers' => $data['cashiers'],
            'filters' => $data['filters'],
        ]);
    }

    public function exportSalesExcel(Request $request): StreamedResponse
    {
        $this->ensureAdmin();

        $data = $this->buildSalesReportData($request, false);
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sales Report');

        $this->writeSalesExcel($sheet, $data);

        $filename = 'sales-report-'.$data['filters']['from'].'-to-'.$data['filters']['to'].'.xlsx';
        $writer = new XlsxWriter($spreadsheet);

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function exportSalesPdf(Request $request): HttpResponse
    {
        $this->ensureAdmin();

        $data = $this->buildSalesReportData($request, false);

        $pdf = Pdf::loadView('reports.sales-pdf', [
            'data' => $data,
            'generatedAt' => now()->format('M d, Y h:i A'),
        ])->setPaper('a4', 'landscape');

        $filename = 'sales-report-'.$data['filters']['from'].'-to-'.$data['filters']['to'].'.pdf';

        return $pdf->download($filename);
    }

    /* ================================================================== */
    /* SALES DATA BUILDER */
    /* ================================================================== */

    private function buildSalesReportData(Request $request, bool $paginate = true): array
    {
        [$from, $to, $payment, $cashierId] = $this->resolveSalesFilters($request);

        $base = Sale::query()
            ->where('status', 'completed')
            ->whereBetween('business_date', [$from, $to]);

        if ($payment) {
            $base->where('payment_method', $payment);
        }
        if ($cashierId) {
            $base->where('cashier_id', $cashierId);
        }

        /* ---- Summary (extended with discount breakdown) ---- */
        $summaryRow = (clone $base)
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('COALESCE(SUM(subtotal), 0) as subtotal')
            ->selectRaw('COALESCE(SUM(discount), 0) as discount')
            ->selectRaw('COALESCE(SUM(promo_discount), 0) as promo_discount')
            ->selectRaw('COALESCE(SUM(percentage_discount), 0) as percentage_discount')
            ->selectRaw('COALESCE(SUM(referral_discount), 0) as referral_discount')
            ->selectRaw('COALESCE(SUM(commission), 0) as commission')
            ->selectRaw('COALESCE(SUM(total), 0) as gross_total')
            ->first();

        $count = (int) ($summaryRow->count ?? 0);
        $gross = (float) ($summaryRow->gross_total ?? 0);

        $summary = [
            'count' => $count,
            'subtotal' => (float) ($summaryRow->subtotal ?? 0),
            'discount' => (float) ($summaryRow->discount ?? 0),
            'promo_discount' => (float) ($summaryRow->promo_discount ?? 0),
            'percentage_discount' => (float) ($summaryRow->percentage_discount ?? 0),
            'referral_discount' => (float) ($summaryRow->referral_discount ?? 0),
            'commission' => (float) ($summaryRow->commission ?? 0),
            'gross_total' => $gross,
            'net_sales' => round($gross - (float) ($summaryRow->commission ?? 0), 2),
            'average_sale' => $count > 0 ? round($gross / $count, 2) : 0.0,
        ];

        /* ---- Daily trend (with discounts + commission) ---- */
        $daily = (clone $base)
            ->select(
                'business_date',
                DB::raw('COUNT(*) as count'),
                DB::raw('COALESCE(SUM(subtotal), 0) as subtotal'),
                DB::raw('COALESCE(SUM(discount), 0) as discount'),
                DB::raw('COALESCE(SUM(promo_discount), 0) as promo_discount'),
                DB::raw('COALESCE(SUM(percentage_discount), 0) as percentage_discount'),
                DB::raw('COALESCE(SUM(referral_discount), 0) as referral_discount'),
                DB::raw('COALESCE(SUM(commission), 0) as commission'),
                DB::raw('COALESCE(SUM(total), 0) as total'),
            )
            ->groupBy('business_date')
            ->orderBy('business_date')
            ->get()
            ->map(fn ($row) => [
                'date' => Carbon::parse($row->business_date)->format('Y-m-d'),
                'count' => (int) $row->count,
                'subtotal' => (float) $row->subtotal,
                'discount' => (float) $row->discount,
                'promo_discount' => (float) $row->promo_discount,
                'percentage_discount' => (float) $row->percentage_discount,
                'referral_discount' => (float) $row->referral_discount,
                'commission' => (float) $row->commission,
                'total' => (float) $row->total,
            ]);

        $dailyMax = (float) ($daily->max('total') ?? 0);

        /* ---- Payment breakdown ---- */
        $paymentBreakdown = (clone $base)
            ->select(
                'payment_method',
                DB::raw('COUNT(*) as count'),
                DB::raw('COALESCE(SUM(total), 0) as total'),
                DB::raw('COALESCE(SUM(discount), 0) as discount'),
            )
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'payment_method' => $row->payment_method,
                'count' => (int) $row->count,
                'total' => (float) $row->total,
                'discount' => (float) $row->discount,
            ]);

        /* ---- Cashier breakdown ---- */
        $cashierRows = (clone $base)
            ->select(
                'cashier_id',
                DB::raw('COUNT(*) as count'),
                DB::raw('COALESCE(SUM(total), 0) as total'),
                DB::raw('COALESCE(SUM(commission), 0) as commission'),
            )
            ->groupBy('cashier_id')
            ->orderByDesc('total')
            ->get();

        $cashierNames = $this->cashierNameMap($cashierRows->pluck('cashier_id')->filter()->unique()->all());

        $cashierBreakdown = $cashierRows->map(fn ($row) => [
            'cashier_id' => $row->cashier_id,
            'cashier_name' => $cashierNames[$row->cashier_id] ?? '—',
            'count' => (int) $row->count,
            'total' => (float) $row->total,
            'commission' => (float) $row->commission,
        ]);

        /* ---- Top items ---- */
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

        /* ---- Transactions ---- */
        $txQuery = (clone $base)
            ->with('cashier.profile')
            ->withCount('items')
            ->orderByDesc('business_date')
            ->orderByDesc('created_at');

        if ($paginate) {
            $transactions = $txQuery->paginate(15)->withQueryString()
                ->through(fn (Sale $s) => $this->transactionRow($s));
        } else {
            $transactions = $txQuery->get()->map(fn (Sale $s) => $this->transactionRow($s));
        }

        /* ---- Cashiers list (for dropdown) ---- */
        $cashiers = User::query()
            ->whereIn('role', [RoleEnum::Admin->value, RoleEnum::Staff->value])
            ->with('profile')
            ->orderBy('email')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $this->personName($u),
            ]);

        return [
            'summary' => $summary,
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
        ];
    }

    private function transactionRow(Sale $s): array
    {
        return [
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
            'promo_discount' => (float) ($s->promo_discount ?? 0),
            'percentage_discount' => (float) ($s->percentage_discount ?? 0),
            'referral_discount' => (float) ($s->referral_discount ?? 0),
            'referral_name' => $s->referral_name,
            'commission' => (float) ($s->commission ?? 0),
            'commission_note' => $s->commission_note,
            'total' => (float) $s->total,
        ];
    }

    private function resolveSalesFilters(Request $request): array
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

        return [$from, $to, $payment, $cashierId];
    }

    private function writeSalesExcel($sheet, array $data): void
    {
        /* ---- Title ---- */
        $sheet->setCellValue('A1', 'MI BELLA VIDA — SALES REPORT');
        $sheet->mergeCells('A1:I1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', 'Period: '.$data['filters']['from'].' to '.$data['filters']['to']);
        $sheet->mergeCells('A2:I2');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $subtitle = [];
        if ($data['filters']['payment']) {
            $subtitle[] = 'Payment: '.$data['filters']['payment'];
        }
        if ($data['filters']['cashier_id']) {
            $label = collect($data['cashiers'])->firstWhere('id', $data['filters']['cashier_id'])['name'] ?? '—';
            $subtitle[] = 'Cashier: '.$label;
        }
        if ($subtitle) {
            $sheet->setCellValue('A3', implode('  ·  ', $subtitle));
            $sheet->mergeCells('A3:I3');
        }

        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4E9EC']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ];

        $row = 5;

        /* ---- SUMMARY ---- */
        $sheet->setCellValue("A{$row}", 'SUMMARY');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $summaryPairs = [
            ['Transactions', $data['summary']['count']],
            ['Subtotal', number_format($data['summary']['subtotal'], 2)],
            ['Discounts', number_format($data['summary']['discount'], 2)],
            ['  · Promo', number_format($data['summary']['promo_discount'], 2)],
            ['  · Percentage', number_format($data['summary']['percentage_discount'], 2)],
            ['  · Referral', number_format($data['summary']['referral_discount'], 2)],
            ['Commission', number_format($data['summary']['commission'], 2)],
            ['Gross Total', number_format($data['summary']['gross_total'], 2)],
            ['Net Sales (Gross − Commission)', number_format($data['summary']['net_sales'], 2)],
            ['Average Sale', number_format($data['summary']['average_sale'], 2)],
        ];

        foreach ($summaryPairs as [$label, $value]) {
            $sheet->setCellValue("A{$row}", $label);
            $sheet->setCellValue("B{$row}", $value);
            $row++;
        }

        $row += 1;

        /* ---- DAILY ---- */
        $sheet->setCellValue("A{$row}", 'DAILY REVENUE');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $headers = ['Date', 'Txns', 'Subtotal', 'Discounts', 'Promo', '% Disc', 'Referral', 'Commission', 'Gross'];
        foreach ($headers as $i => $h) {
            $col = chr(ord('A') + $i);
            $sheet->setCellValue("{$col}{$row}", $h);
        }
        $sheet->getStyle("A{$row}:I{$row}")->applyFromArray($headerStyle);
        $row++;

        foreach ($data['daily'] as $d) {
            $sheet->setCellValue("A{$row}", $d['date']);
            $sheet->setCellValue("B{$row}", $d['count']);
            $sheet->setCellValue("C{$row}", number_format($d['subtotal'], 2));
            $sheet->setCellValue("D{$row}", number_format($d['discount'], 2));
            $sheet->setCellValue("E{$row}", number_format($d['promo_discount'], 2));
            $sheet->setCellValue("F{$row}", number_format($d['percentage_discount'], 2));
            $sheet->setCellValue("G{$row}", number_format($d['referral_discount'], 2));
            $sheet->setCellValue("H{$row}", number_format($d['commission'], 2));
            $sheet->setCellValue("I{$row}", number_format($d['total'], 2));
            $row++;
        }

        $row += 1;

        /* ---- PAYMENT ---- */
        $sheet->setCellValue("A{$row}", 'BY PAYMENT METHOD');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Method');
        $sheet->setCellValue("B{$row}", 'Txns');
        $sheet->setCellValue("C{$row}", 'Discounts');
        $sheet->setCellValue("D{$row}", 'Total');
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray($headerStyle);
        $row++;

        foreach ($data['paymentBreakdown'] as $p) {
            $sheet->setCellValue("A{$row}", ucfirst($p['payment_method']));
            $sheet->setCellValue("B{$row}", $p['count']);
            $sheet->setCellValue("C{$row}", number_format($p['discount'], 2));
            $sheet->setCellValue("D{$row}", number_format($p['total'], 2));
            $row++;
        }

        $row += 1;

        /* ---- CASHIER ---- */
        $sheet->setCellValue("A{$row}", 'BY CASHIER');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Cashier');
        $sheet->setCellValue("B{$row}", 'Txns');
        $sheet->setCellValue("C{$row}", 'Commission');
        $sheet->setCellValue("D{$row}", 'Total');
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray($headerStyle);
        $row++;

        foreach ($data['cashierBreakdown'] as $c) {
            $sheet->setCellValue("A{$row}", $c['cashier_name']);
            $sheet->setCellValue("B{$row}", $c['count']);
            $sheet->setCellValue("C{$row}", number_format($c['commission'], 2));
            $sheet->setCellValue("D{$row}", number_format($c['total'], 2));
            $row++;
        }

        $row += 1;

        /* ---- TOP ITEMS ---- */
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

        /* ---- TRANSACTIONS ---- */
        $sheet->setCellValue("A{$row}", 'TRANSACTIONS');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $txHeaders = [
            'Reference', 'Date', 'Cashier', 'Payment',
            'Discounts', 'Commission', 'Total',
        ];
        foreach ($txHeaders as $i => $h) {
            $col = chr(ord('A') + $i);
            $sheet->setCellValue("{$col}{$row}", $h);
        }
        $sheet->getStyle("A{$row}:G{$row}")->applyFromArray($headerStyle);
        $row++;

        $rows = $data['transactions'] instanceof Paginator
            ? $data['transactions']->items()
            : $data['transactions']->all();

        foreach ($rows as $t) {
            $sheet->setCellValue("A{$row}", $t['reference_no']);
            $sheet->setCellValue("B{$row}", $t['business_date']);
            $sheet->setCellValue("C{$row}", $t['cashier_name']);
            $sheet->setCellValue("D{$row}", ucfirst($t['payment_method']));
            $sheet->setCellValue("E{$row}", number_format($t['discount'], 2));
            $sheet->setCellValue("F{$row}", number_format($t['commission'], 2));
            $sheet->setCellValue("G{$row}", number_format($t['total'], 2));
            $row++;
        }

        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }

    /* ================================================================== */
    /* INVENTORY REPORT */
    /* ================================================================== */

    public function inventory(Request $request): Response
    {
        $this->ensureAdminOrStaff();

        $data = $this->buildInventoryReportData($request, true);

        return Inertia::render('Reports/InventoryReport', [
            'summary' => $data['summary'],
            'categoryBreakdown' => $data['categoryBreakdown'],
            'lowStockList' => $data['lowStockList'],
            'outOfStockList' => $data['outOfStockList'],
            'products' => $data['products'],
            'categories' => $data['categories'],
            'filters' => $data['filters'],
        ]);
    }

    public function exportInventoryExcel(Request $request): StreamedResponse
    {
        $this->ensureAdminOrStaff();

        $data = $this->buildInventoryReportData($request, false);
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Inventory Report');

        $this->writeInventoryExcel($sheet, $data);

        $filename = 'inventory-report-'.now()->format('Ymd-His').'.xlsx';
        $writer = new XlsxWriter($spreadsheet);

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function exportInventoryPdf(Request $request): HttpResponse
    {
        $this->ensureAdminOrStaff();

        $data = $this->buildInventoryReportData($request, false);

        $pdf = Pdf::loadView('reports.inventory-pdf', [
            'data' => $data,
            'generatedAt' => now()->format('M d, Y h:i A'),
        ])->setPaper('a4', 'portrait');

        $filename = 'inventory-report-'.now()->format('Ymd-His').'.pdf';

        return $pdf->download($filename);
    }

    private function buildInventoryReportData(Request $request, bool $paginate = true): array
    {
        $search = trim((string) $request->query('q', ''));
        $category = $request->query('category', 'All');
        $stockState = $request->query('stock_state', 'all');
        $sort = $request->query('sort', 'name');
        $dir = $request->query('dir', 'asc') === 'desc' ? 'desc' : 'asc';

        $allowed = ['name', 'sku', 'category', 'stock', 'price', 'cost', 'reorder_level'];
        if (! in_array($sort, $allowed, true)) {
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

        $all = Product::query()->get();

        $totalValue = (float) $all->sum(fn ($p) => (float) $p->stock * (float) $p->price);
        $totalCost = (float) $all->sum(fn ($p) => (float) $p->stock * (float) $p->cost);
        $totalStock = (int) $all->sum('stock');

        $summary = [
            'total_products' => $all->count(),
            'total_stock' => $totalStock,
            'total_value' => $totalValue,
            'total_cost' => $totalCost,
            'potential_profit' => round($totalValue - $totalCost, 2),
            'in_stock' => $all->filter(fn ($p) => $p->stock > $p->reorder_level)->count(),
            'low_stock' => $all->filter(fn ($p) => $p->stock > 0 && $p->stock <= $p->reorder_level)->count(),
            'out_of_stock' => $all->where('stock', 0)->count(),
            'sellable_count' => $all->where('sellable', true)->count(),
            'non_sellable_count' => $all->where('sellable', false)->count(),
        ];

        $categoryBreakdown = $all
            ->groupBy('category')
            ->map(fn ($items, $cat) => [
                'category' => $cat ?: '—',
                'count' => $items->count(),
                'total_stock' => (int) $items->sum('stock'),
                'total_value' => (float) $items->sum(fn ($p) => (float) $p->stock * (float) $p->price),
            ])
            ->sortByDesc('total_value')
            ->values();

        $lowStockList = $all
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

        $outOfStockList = $all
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

        $mapProduct = fn ($p) => [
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
            'sellable' => (bool) $p->sellable,
            'state' => $p->stock === 0
                ? 'out_of_stock'
                : ($p->stock <= $p->reorder_level ? 'low_stock' : 'in_stock'),
        ];

        if ($paginate) {
            $products = (clone $base)->orderBy($sort, $dir)
                ->paginate(20)->withQueryString()->through($mapProduct);
        } else {
            $products = (clone $base)->orderBy($sort, $dir)->get()->map($mapProduct);
        }

        $categories = collect(['All'])
            ->merge($all->pluck('category')->filter()->unique()->sort()->values())
            ->values();

        return [
            'summary' => $summary,
            'categoryBreakdown' => $categoryBreakdown,
            'lowStockList' => $lowStockList,
            'outOfStockList' => $outOfStockList,
            'products' => $products,
            'categories' => $categories,
            'filters' => [
                'q' => $search,
                'category' => $category,
                'stock_state' => $stockState,
                'sort' => $sort,
                'dir' => $dir,
            ],
        ];
    }

    private function writeInventoryExcel($sheet, array $data): void
    {
        $sheet->setCellValue('A1', 'MI BELLA VIDA — INVENTORY REPORT');
        $sheet->mergeCells('A1:H1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', 'Generated: '.now()->format('M d, Y h:i A'));
        $sheet->mergeCells('A2:H2');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4E9EC']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ];

        $row = 4;

        /* ---- SUMMARY ---- */
        $sheet->setCellValue("A{$row}", 'SUMMARY');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $pairs = [
            ['Total Products', $data['summary']['total_products']],
            ['Total Units in Stock', $data['summary']['total_stock']],
            ['Sellable', $data['summary']['sellable_count']],
            ['Non-Sellable', $data['summary']['non_sellable_count']],
            ['Total Value', number_format($data['summary']['total_value'], 2)],
            ['Total Cost', number_format($data['summary']['total_cost'], 2)],
            ['Potential Profit', number_format($data['summary']['potential_profit'], 2)],
            ['In Stock (above reorder)', $data['summary']['in_stock']],
            ['Low Stock', $data['summary']['low_stock']],
            ['Out of Stock', $data['summary']['out_of_stock']],
        ];
        foreach ($pairs as [$k, $v]) {
            $sheet->setCellValue("A{$row}", $k);
            $sheet->setCellValue("B{$row}", $v);
            $row++;
        }
        $row += 1;

        /* ---- BY CATEGORY ---- */
        $sheet->setCellValue("A{$row}", 'BY CATEGORY');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Category');
        $sheet->setCellValue("B{$row}", 'Products');
        $sheet->setCellValue("C{$row}", 'Stock');
        $sheet->setCellValue("D{$row}", 'Value');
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

        /* ---- LOW STOCK ---- */
        $sheet->setCellValue("A{$row}", 'LOW STOCK');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue("A{$row}", 'Product');
        $sheet->setCellValue("B{$row}", 'SKU');
        $sheet->setCellValue("C{$row}", 'Category');
        $sheet->setCellValue("D{$row}", 'Stock');
        $sheet->setCellValue("E{$row}", 'Reorder');
        $sheet->setCellValue("F{$row}", 'Unit');
        $sheet->getStyle("A{$row}:F{$row}")->applyFromArray($headerStyle);
        $row++;

        if (empty($data['lowStockList'])) {
            $sheet->setCellValue("A{$row}", 'No low-stock items.');
            $sheet->mergeCells("A{$row}:F{$row}");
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

        /* ---- OUT OF STOCK ---- */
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
            $sheet->setCellValue("A{$row}", 'No out-of-stock items.');
            $sheet->mergeCells("A{$row}:E{$row}");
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

        /* ---- ALL PRODUCTS ---- */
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

        $rows = $data['products'] instanceof Paginator
            ? $data['products']->items()
            : $data['products']->all();

        if (empty($rows)) {
            $sheet->setCellValue("A{$row}", 'No products match the filters.');
            $sheet->mergeCells("A{$row}:H{$row}");
            $row++;
        } else {
            foreach ($rows as $p) {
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
    }

    /* ================================================================== */
    /* SHARED HELPERS */
    /* ================================================================== */

    private function ensureAdmin(): void
    {
        if (auth()->user()->role !== RoleEnum::Admin) {
            abort(403);
        }
    }

    private function ensureAdminOrStaff(): void
    {
        if (! in_array(auth()->user()->role, [RoleEnum::Admin, RoleEnum::Staff], true)) {
            abort(403);
        }
    }

    private function cashierNameMap(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        return User::query()
            ->whereIn('id', $ids)
            ->with('profile')
            ->get()
            ->mapWithKeys(fn (User $u) => [$u->id => $this->personName($u)])
            ->all();
    }

    private function personName(?User $user): string
    {
        if (! $user) {
            return '—';
        }
        $name = trim(($user->profile?->firstname ?? '').' '.($user->profile?->lastname ?? ''));

        return $name !== '' ? $name : $user->email;
    }
}
