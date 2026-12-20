<?php

namespace App\Http\Controllers\Teller;

use App\Enum\RoleEnum;
use App\Http\Controllers\Controller;
use App\Models\Denomination;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TellerReportController extends Controller
{
    /* ================================================================== */
    /* LANDING */
    /* ================================================================== */

    public function index(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user->role === RoleEnum::Admin;

        [$from, $to, $cashierId] = $this->resolveFilters($request, $isAdmin, $user->id);

        $dates = $this->buildDateRows($cashierId, $from, $to);
        $cashiers = $this->loadCashiers($isAdmin);

        return Inertia::render('Teller/TellerReport', [
            'dates' => $dates,
            'cashiers' => $cashiers,
            'isAdmin' => $isAdmin,
            'filters' => [
                'from' => $from,
                'to' => $to,
                'cashier_id' => $cashierId,
            ],
        ]);
    }

    /* ================================================================== */
    /* SUMMARY (JSON + print) */
    /* ================================================================== */

    public function show(string $businessDate)
    {
        $this->ensureOwnership($businessDate);

        return response()->json($this->buildSummary($businessDate));
    }

    public function print(string $businessDate)
    {
        $this->ensureOwnership($businessDate);

        $summary = $this->buildSummary($businessDate);
        $cashier = Auth::user();

        return view('teller.report', [
            'summary' => $summary,
            'cashierName' => $this->personName($cashier),
            'generatedAt' => now()->format('M d, Y h:i A'),
        ]);
    }

    /* ================================================================== */
    /* EXPORTS */
    /* ================================================================== */

    public function exportExcel(Request $request): StreamedResponse
    {
        [$dates, $meta] = $this->resolveExportData($request);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Teller Report');

        $this->writeExcelHeader($sheet, $meta);
        $row = $this->writeExcelTable($sheet, $dates);

        $this->styleExcel($sheet, $row);

        $filename = 'teller-report-'.now()->format('Ymd-His').'.xlsx';
        $writer = new XlsxWriter($spreadsheet);

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function exportPdf(Request $request): HttpResponse
    {
        [$dates, $meta] = $this->resolveExportData($request);

        $totals = $this->totalsFor($dates);

        $pdf = Pdf::loadView('teller.report-export', [
            'dates' => $dates,
            'meta' => $meta,
            'totals' => $totals,
            'generatedAt' => now()->format('M d, Y h:i A'),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('teller-report-'.now()->format('Ymd-His').'.pdf');
    }

    /* ================================================================== */
    /* FILTER RESOLUTION */
    /* ================================================================== */

    /**
     * Returns [from, to, cashierId] — enforced for staff (always self).
     */
    private function resolveFilters(Request $request, bool $isAdmin, string $selfId): array
    {
        $from = $request->query('from');
        $to = $request->query('to');
        $cashierId = $request->query('cashier_id');

        if (! $isAdmin) {
            $cashierId = $selfId;
        } elseif (in_array($cashierId, ['all', '', null], true)) {
            $cashierId = null;
        }

        return [$from, $to, $cashierId];
    }

    private function loadCashiers(bool $isAdmin): array
    {
        if (! $isAdmin) {
            return [];
        }

        return User::query()
            ->where('role', RoleEnum::Staff->value)
            ->with('profile')
            ->orderBy('email')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $this->personName($u),
            ])
            ->all();
    }

    /* ================================================================== */
    /* DATE ROWS */
    /* ================================================================== */

    private function buildDateRows(?string $cashierId, ?string $from, ?string $to)
    {
        $query = Sale::query()
            ->select(
                'business_date',
                'cashier_id',
                DB::raw('COUNT(*) as sale_count'),
                DB::raw('SUM(total) as total_revenue'),
                DB::raw('SUM(subtotal) as subtotal'),
                DB::raw('SUM(discount) as discount_total'),
                DB::raw('SUM(promo_discount) as promo_discount'),
                DB::raw('SUM(percentage_discount) as percentage_discount'),
                DB::raw('SUM(referral_discount) as referral_discount'),
                DB::raw('SUM(commission) as commission_total'),
            )
            ->where('status', 'completed')
            ->groupBy('business_date', 'cashier_id')
            ->orderByDesc('business_date');

        if ($cashierId) {
            $query->where('cashier_id', $cashierId);
        }
        if ($from) {
            $query->whereDate('business_date', '>=', $from);
        }
        if ($to) {
            $query->whereDate('business_date', '<=', $to);
        }

        $rows = $query->get();
        $cashierNames = $this->cashierNameMap($rows->pluck('cashier_id')->filter()->unique()->all());

        return $rows->map(function ($row) use ($cashierNames) {
            $date = Carbon::parse($row->business_date)->format('Y-m-d');

            $beginning = $this->denominationSum($row->cashier_id, $date, 'cash_beginning');
            $cashIn = $this->denominationSum($row->cashier_id, $date, 'cash_in');
            $cashOut = $this->denominationSum($row->cashier_id, $date, 'cash_out');

            return [
                'business_date' => $date,
                'cashier_id' => $row->cashier_id,
                'cashier_name' => $cashierNames[$row->cashier_id] ?? '—',
                'sale_count' => (int) $row->sale_count,
                'total_revenue' => (float) $row->total_revenue,
                'subtotal' => (float) $row->subtotal,
                'discount_total' => (float) $row->discount_total,
                'promo_discount' => (float) $row->promo_discount,
                'percentage_discount' => (float) $row->percentage_discount,
                'referral_discount' => (float) $row->referral_discount,
                'commission_total' => (float) $row->commission_total,
                'cash_beginning' => $beginning,
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'expected_drawer' => $beginning + $cashIn - $cashOut,
            ];
        });
    }

    private function totalsFor($dates): array
    {
        return [
            'sale_count' => (int) collect($dates)->sum('sale_count'),
            'total_revenue' => (float) collect($dates)->sum('total_revenue'),
            'subtotal' => (float) collect($dates)->sum('subtotal'),
            'discount_total' => (float) collect($dates)->sum('discount_total'),
            'promo_discount' => (float) collect($dates)->sum('promo_discount'),
            'percentage_discount' => (float) collect($dates)->sum('percentage_discount'),
            'referral_discount' => (float) collect($dates)->sum('referral_discount'),
            'commission_total' => (float) collect($dates)->sum('commission_total'),
            'cash_beginning' => (float) collect($dates)->sum('cash_beginning'),
            'cash_in' => (float) collect($dates)->sum('cash_in'),
            'cash_out' => (float) collect($dates)->sum('cash_out'),
            'expected_drawer' => (float) collect($dates)->sum('expected_drawer'),
        ];
    }

    /* ================================================================== */
    /* EXPORT DATA */
    /* ================================================================== */

    private function resolveExportData(Request $request): array
    {
        $user = Auth::user();
        $isAdmin = $user->role === RoleEnum::Admin;

        [$from, $to, $cashierId] = $this->resolveFilters($request, $isAdmin, $user->id);

        $dates = $this->buildDateRows($cashierId, $from, $to);

        $cashierLabel = 'All cashiers';
        if ($cashierId) {
            $target = User::query()->with('profile')->find($cashierId);
            $cashierLabel = $target ? $this->personName($target) : '—';
        }

        return [
            $dates,
            [
                'cashier_label' => $cashierLabel,
                'period_label' => 'Period: '.($from ?? '—').' to '.($to ?? '—'),
                'from' => $from,
                'to' => $to,
                'cashier_id' => $cashierId,
                'is_admin' => $isAdmin,
            ],
        ];
    }

    /* ================================================================== */
    /* EXCEL HELPERS */
    /* ================================================================== */

    private function writeExcelHeader($sheet, array $meta): void
    {
        $sheet->setCellValue('A1', 'MI BELLA VIDA — TELLER REPORT');
        $sheet->mergeCells('A1:L1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', $meta['period_label']);
        $sheet->mergeCells('A2:L2');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A3', 'Cashier: '.$meta['cashier_label']);
        $sheet->mergeCells('A3:L3');
        $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    private function writeExcelTable($sheet, $dates): int
    {
        $headerRow = 5;
        $headers = [
            'Business Date', 'Cashier', 'Txns', 'Revenue',
            'Subtotal', 'Total Discount', 'Promo', '% Discount', 'Referral',
            'Commission', 'Beginning', 'Expected Drawer',
        ];

        foreach ($headers as $i => $label) {
            $col = chr(ord('A') + $i);
            $sheet->setCellValue("{$col}{$headerRow}", $label);
        }

        $row = $headerRow + 1;
        $totals = $this->totalsFor($dates);

        foreach ($dates as $d) {
            $sheet->setCellValue("A{$row}", $d['business_date']);
            $sheet->setCellValue("B{$row}", $d['cashier_name']);
            $sheet->setCellValue("C{$row}", $d['sale_count']);
            $sheet->setCellValue("D{$row}", number_format($d['total_revenue'], 2));
            $sheet->setCellValue("E{$row}", number_format($d['subtotal'], 2));
            $sheet->setCellValue("F{$row}", number_format($d['discount_total'], 2));
            $sheet->setCellValue("G{$row}", number_format($d['promo_discount'], 2));
            $sheet->setCellValue("H{$row}", number_format($d['percentage_discount'], 2));
            $sheet->setCellValue("I{$row}", number_format($d['referral_discount'], 2));
            $sheet->setCellValue("J{$row}", number_format($d['commission_total'], 2));
            $sheet->setCellValue("K{$row}", number_format($d['cash_beginning'], 2));
            $sheet->setCellValue("L{$row}", number_format($d['expected_drawer'], 2));
            $row++;
        }

        /* Totals row */
        $sheet->setCellValue("A{$row}", 'TOTALS');
        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->setCellValue("C{$row}", $totals['sale_count']);
        $sheet->setCellValue("D{$row}", number_format($totals['total_revenue'], 2));
        $sheet->setCellValue("E{$row}", number_format($totals['subtotal'], 2));
        $sheet->setCellValue("F{$row}", number_format($totals['discount_total'], 2));
        $sheet->setCellValue("G{$row}", number_format($totals['promo_discount'], 2));
        $sheet->setCellValue("H{$row}", number_format($totals['percentage_discount'], 2));
        $sheet->setCellValue("I{$row}", number_format($totals['referral_discount'], 2));
        $sheet->setCellValue("J{$row}", number_format($totals['commission_total'], 2));
        $sheet->setCellValue("K{$row}", number_format($totals['cash_beginning'], 2));
        $sheet->setCellValue("L{$row}", number_format($totals['expected_drawer'], 2));

        return $row;
    }

    private function styleExcel($sheet, int $totalRow): void
    {
        $headerRow = 5;
        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4E9EC']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ];
        $sheet->getStyle("A{$headerRow}:L{$headerRow}")->applyFromArray($headerStyle);

        $totalStyle = [
            'font' => ['bold' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_DOUBLE]],
        ];
        $sheet->getStyle("A{$totalRow}:L{$totalRow}")->applyFromArray($totalStyle);

        foreach (range('A', 'L') as $letter) {
            $sheet->getColumnDimension($letter)->setAutoSize(true);
        }
    }

    /* ================================================================== */
    /* OWNERSHIP */
    /* ================================================================== */

    private function ensureOwnership(string $businessDate): void
    {
        $user = Auth::user();

        if ($user->role === RoleEnum::Admin) {
            $hasSale = Sale::query()
                ->where('status', 'completed')
                ->whereDate('business_date', $businessDate)
                ->exists();

            $hasDenom = Denomination::query()
                ->whereDate('business_date', $businessDate)
                ->exists();

            if (! $hasSale && ! $hasDenom) {
                abort(404, 'No record for this business date.');
            }

            return;
        }

        $hasSale = Sale::query()
            ->where('cashier_id', $user->id)
            ->where('status', 'completed')
            ->whereDate('business_date', $businessDate)
            ->exists();

        $hasDenom = Denomination::query()
            ->where('cashier_id', $user->id)
            ->whereDate('business_date', $businessDate)
            ->exists();

        if (! $hasSale && ! $hasDenom) {
            abort(404, 'No record for this business date.');
        }
    }

    /* ================================================================== */
    /* SUMMARY */
    /* ================================================================== */

    private function buildSummary(string $businessDate): array
    {
        $user = Auth::user();
        $isAdmin = $user->role === RoleEnum::Admin;

        $sales = $this->summarySales($businessDate, $isAdmin, $user->id);
        $cash = $this->summaryCash($businessDate, $isAdmin, $user->id);
        $payments = $this->summaryPayments($businessDate, $isAdmin, $user->id);
        $items = $this->summaryItems($businessDate, $isAdmin, $user->id);

        return [
            'business_date' => $businessDate,
            'sales' => $this->salesAggregate($sales),
            'cash' => $cash,
            'payment_breakdown' => $payments,
            'item_breakdown' => $items,
        ];
    }

    private function summarySales(string $businessDate, bool $isAdmin, string $selfId)
    {
        return Sale::query()
            ->where('status', 'completed')
            ->whereDate('business_date', $businessDate)
            ->when(! $isAdmin, fn ($q) => $q->where('cashier_id', $selfId))
            ->with('items')
            ->orderBy('created_at')
            ->get();
    }

    private function salesAggregate($sales): array
    {
        return [
            'count' => $sales->count(),
            'subtotal' => round((float) $sales->sum('subtotal'), 2),
            'discount_total' => round((float) $sales->sum('discount'), 2),
            'promo_discount' => round((float) $sales->sum('promo_discount'), 2),
            'percentage_discount' => round((float) $sales->sum('percentage_discount'), 2),
            'referral_discount' => round((float) $sales->sum('referral_discount'), 2),
            'commission_total' => round((float) $sales->sum('commission'), 2),
            'gross_total' => round((float) $sales->sum('total'), 2),
            'items' => $sales->map(fn (Sale $s) => [
                'reference_no' => $s->reference_no,
                'created_at' => $s->created_at?->format('H:i'),
                'subtotal' => (float) $s->subtotal,
                'discount' => (float) $s->discount,
                'promo_discount' => (float) ($s->promo_discount ?? 0),
                'percentage_discount' => (float) ($s->percentage_discount ?? 0),
                'referral_discount' => (float) ($s->referral_discount ?? 0),
                'referral_name' => $s->referral_name,
                'commission' => (float) ($s->commission ?? 0),
                'commission_type' => $s->commission_type ?? 'fixed',
                'commission_note' => $s->commission_note,
                'total' => (float) $s->total,
                'payment_method' => $s->payment_method,
                'items_count' => $s->items->count(),
            ])->values()->all(),
        ];
    }

    private function summaryCash(string $businessDate, bool $isAdmin, string $selfId): array
    {
        $base = fn () => Denomination::query()
            ->whereDate('business_date', $businessDate)
            ->when(! $isAdmin, fn ($q) => $q->where('cashier_id', $selfId));

        $beginning = (float) ($base()->where('type', 'cash_beginning')->value('amount') ?? 0);
        $cashIn = (float) $base()->where('type', 'cash_in')->sum('amount');
        $cashOut = (float) $base()->where('type', 'cash_out')->sum('amount');

        return [
            'beginning' => $beginning,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_drawer' => $beginning + $cashIn - $cashOut,
        ];
    }

    private function summaryPayments(string $businessDate, bool $isAdmin, string $selfId): array
    {
        return Sale::query()
            ->where('status', 'completed')
            ->whereDate('business_date', $businessDate)
            ->when(! $isAdmin, fn ($q) => $q->where('cashier_id', $selfId))
            ->select(
                'payment_method',
                DB::raw('COUNT(*) as count'),
                DB::raw('SUM(total) as total'),
            )
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($p) => [
                'payment_method' => $p->payment_method,
                'count' => (int) $p->count,
                'total' => (float) $p->total,
            ])
            ->all();
    }

    private function summaryItems(string $businessDate, bool $isAdmin, string $selfId): array
    {
        return SaleItem::query()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')
            ->whereDate('sales.business_date', $businessDate)
            ->when(! $isAdmin, fn ($q) => $q->where('sales.cashier_id', $selfId))
            ->select(
                'sale_items.item_type',
                'sale_items.item_name',
                'sale_items.item_sku',
                DB::raw('SUM(sale_items.quantity) as quantity_sold'),
                DB::raw('SUM(sale_items.line_total) as total_sales'),
            )
            ->groupBy('sale_items.item_type', 'sale_items.item_name', 'sale_items.item_sku')
            ->orderByDesc('total_sales')
            ->get()
            ->map(fn ($i) => [
                'item_type' => $i->item_type,
                'item_name' => $i->item_name,
                'item_sku' => $i->item_sku,
                'quantity_sold' => (int) $i->quantity_sold,
                'total_sales' => (float) $i->total_sales,
            ])
            ->all();
    }

    /* ================================================================== */
    /* SMALL UTILITIES */
    /* ================================================================== */

    private function denominationSum(string $cashierId, string $date, string $type): float
    {
        return (float) Denomination::query()
            ->where('cashier_id', $cashierId)
            ->where('type', $type)
            ->whereDate('business_date', $date)
            ->sum('amount');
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
