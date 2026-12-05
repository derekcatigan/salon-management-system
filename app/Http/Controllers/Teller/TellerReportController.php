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
    public function index(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user->role === RoleEnum::Admin;

        $from = $request->query('from');
        $to = $request->query('to');
        $cashierId = $request->query('cashier_id');

        if (! $isAdmin) {
            $cashierId = $user->id;
        } elseif ($cashierId === 'all' || $cashierId === null || $cashierId === '') {
            $cashierId = null;
        }

        $dates = $this->buildDateRows($cashierId, $from, $to);

        $cashiers = $isAdmin
            ? User::query()
                ->where('role', RoleEnum::Staff->value)
                ->with('profile')
                ->orderBy('email')
                ->get()
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => trim(
                        ($u->profile?->firstname ?? '').' '.($u->profile?->lastname ?? '')
                    ) ?: $u->email,
                ])
            : [];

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
        $cashierName = trim(
            ($cashier->profile?->firstname ?? '').' '.($cashier->profile?->lastname ?? '')
        ) ?: $cashier->email;

        return view('teller.report', [
            'summary' => $summary,
            'cashierName' => $cashierName,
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

        /* -------- Title block -------- */
        $sheet->setCellValue('A1', 'MI BELLA VIDA — TELLER REPORT');
        $sheet->mergeCells('A1:J1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', $meta['period_label']);
        $sheet->mergeCells('A2:J2');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A3', 'Cashier: '.$meta['cashier_label']);
        $sheet->mergeCells('A3:J3');
        $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        /* -------- Table -------- */
        $headerRow = 5;
        $headers = [
            'Business Date',
            'Cashier',
            'Transactions',
            'Revenue',
            'Beginning',
            'Cash In',
            'Cash Out',
            'Expected Drawer',
        ];

        $col = 'A';
        foreach ($headers as $h) {
            $sheet->setCellValue("{$col}{$headerRow}", $h);
            $col++;
        }

        $headerStyle = [
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4E9EC']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ];
        $sheet->getStyle("A{$headerRow}:H{$headerRow}")->applyFromArray($headerStyle);

        $row = $headerRow + 1;
        $totals = [
            'sale_count' => 0,
            'total_revenue' => 0.0,
            'cash_beginning' => 0.0,
            'cash_in' => 0.0,
            'cash_out' => 0.0,
            'expected_drawer' => 0.0,
        ];

        foreach ($dates as $d) {
            $sheet->setCellValue("A{$row}", $d['business_date']);
            $sheet->setCellValue("B{$row}", $d['cashier_name']);
            $sheet->setCellValue("C{$row}", $d['sale_count']);
            $sheet->setCellValue("D{$row}", number_format($d['total_revenue'], 2));
            $sheet->setCellValue("E{$row}", number_format($d['cash_beginning'], 2));
            $sheet->setCellValue("F{$row}", number_format($d['cash_in'], 2));
            $sheet->setCellValue("G{$row}", number_format($d['cash_out'], 2));
            $sheet->setCellValue("H{$row}", number_format($d['expected_drawer'], 2));

            $totals['sale_count'] += $d['sale_count'];
            $totals['total_revenue'] += $d['total_revenue'];
            $totals['cash_beginning'] += $d['cash_beginning'];
            $totals['cash_in'] += $d['cash_in'];
            $totals['cash_out'] += $d['cash_out'];
            $totals['expected_drawer'] += $d['expected_drawer'];

            $row++;
        }

        /* -------- Totals row -------- */
        $sheet->setCellValue("A{$row}", 'TOTALS');
        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->setCellValue("C{$row}", $totals['sale_count']);
        $sheet->setCellValue("D{$row}", number_format($totals['total_revenue'], 2));
        $sheet->setCellValue("E{$row}", number_format($totals['cash_beginning'], 2));
        $sheet->setCellValue("F{$row}", number_format($totals['cash_in'], 2));
        $sheet->setCellValue("G{$row}", number_format($totals['cash_out'], 2));
        $sheet->setCellValue("H{$row}", number_format($totals['expected_drawer'], 2));

        $totalStyle = [
            'font' => ['bold' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_DOUBLE]],
        ];
        $sheet->getStyle("A{$row}:H{$row}")->applyFromArray($totalStyle);

        foreach (range('A', 'H') as $colLetter) {
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $filename = 'teller-report-'.now()->format('Ymd-His').'.xlsx';

        $writer = new XlsxWriter($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportPdf(Request $request): HttpResponse
    {
        [$dates, $meta] = $this->resolveExportData($request);

        $totals = [
            'sale_count' => collect($dates)->sum('sale_count'),
            'total_revenue' => collect($dates)->sum('total_revenue'),
            'cash_beginning' => collect($dates)->sum('cash_beginning'),
            'cash_in' => collect($dates)->sum('cash_in'),
            'cash_out' => collect($dates)->sum('cash_out'),
            'expected_drawer' => collect($dates)->sum('expected_drawer'),
        ];

        $pdf = Pdf::loadView('teller.report-export', [
            'dates' => $dates,
            'meta' => $meta,
            'totals' => $totals,
            'generatedAt' => now()->format('M d, Y h:i A'),
        ])->setPaper('a4', 'landscape');

        $filename = 'teller-report-'.now()->format('Ymd-His').'.pdf';

        return $pdf->download($filename);
    }

    /* ================================================================== */
    /* HELPERS */
    /* ================================================================== */

    /**
     * Resolve the (dates[], meta) pair used by both exports.
     * Enforces role scoping: staff can only ever see their own data.
     */
    private function resolveExportData(Request $request): array
    {
        $user = Auth::user();
        $isAdmin = $user->role === RoleEnum::Admin;

        $from = $request->query('from');
        $to = $request->query('to');
        $cashierId = $request->query('cashier_id');

        if (! $isAdmin) {
            // Staff can only export their own data — no matter what the URL says.
            $cashierId = $user->id;
        } elseif ($cashierId === 'all' || $cashierId === null || $cashierId === '') {
            $cashierId = null;
        }

        $dates = $this->buildDateRows($cashierId, $from, $to);

        if ($cashierId) {
            $target = User::query()->with('profile')->find($cashierId);
            $cashierLabel = $target
                ? trim(
                    ($target->profile?->firstname ?? '').' '.($target->profile?->lastname ?? '')
                ) ?: $target->email
                : '—';
        } else {
            $cashierLabel = 'All cashiers';
        }

        $periodLabel = 'Period: '.($from ?? '—').' to '.($to ?? '—');

        return [
            $dates,
            [
                'cashier_label' => $cashierLabel,
                'period_label' => $periodLabel,
                'from' => $from,
                'to' => $to,
                'cashier_id' => $cashierId,
                'is_admin' => $isAdmin,
            ],
        ];
    }

    /**
     * Shared date-row aggregation used by index() + both exports.
     */
    private function buildDateRows(?string $cashierId, ?string $from, ?string $to)
    {
        $salesQuery = Sale::query()
            ->select(
                'business_date',
                'cashier_id',
                DB::raw('COUNT(*) as sale_count'),
                DB::raw('SUM(total) as total_revenue'),
                DB::raw('SUM(discount) as total_discount'),
            )
            ->where('status', 'completed')
            ->groupBy('business_date', 'cashier_id')
            ->orderByDesc('business_date');

        if ($cashierId) {
            $salesQuery->where('cashier_id', $cashierId);
        }
        if ($from) {
            $salesQuery->whereDate('business_date', '>=', $from);
        }
        if ($to) {
            $salesQuery->whereDate('business_date', '<=', $to);
        }

        $rawRows = $salesQuery->get();

        $cashierIds = $rawRows->pluck('cashier_id')->filter()->unique()->values();
        $cashierNames = User::query()
            ->whereIn('id', $cashierIds)
            ->with('profile')
            ->get()
            ->mapWithKeys(function (User $u) {
                $name = trim(
                    ($u->profile?->firstname ?? '').' '.($u->profile?->lastname ?? '')
                );

                return [$u->id => $name !== '' ? $name : $u->email];
            });

        return $rawRows->map(function ($row) use ($cashierNames) {
            $businessDate = Carbon::parse($row->business_date)->format('Y-m-d');

            $beginning = (float) Denomination::query()
                ->where('cashier_id', $row->cashier_id)
                ->where('type', 'cash_beginning')
                ->whereDate('business_date', $businessDate)
                ->sum('amount');

            $cashIn = (float) Denomination::query()
                ->where('cashier_id', $row->cashier_id)
                ->where('type', 'cash_in')
                ->whereDate('business_date', $businessDate)
                ->sum('amount');

            $cashOut = (float) Denomination::query()
                ->where('cashier_id', $row->cashier_id)
                ->where('type', 'cash_out')
                ->whereDate('business_date', $businessDate)
                ->sum('amount');

            return [
                'business_date' => $businessDate,
                'cashier_id' => $row->cashier_id,
                'cashier_name' => $cashierNames[$row->cashier_id] ?? '—',
                'sale_count' => (int) $row->sale_count,
                'total_revenue' => (float) $row->total_revenue,
                'total_discount' => (float) $row->total_discount,
                'cash_beginning' => $beginning,
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'expected_drawer' => $beginning + $cashIn - $cashOut,
            ];
        });
    }

    private function ensureOwnership(string $businessDate): void
    {
        $user = Auth::user();

        if ($user->role === RoleEnum::Admin) {
            $exists = Sale::query()
                ->where('status', 'completed')
                ->whereDate('business_date', $businessDate)
                ->exists()
                || Denomination::query()
                    ->whereDate('business_date', $businessDate)
                    ->exists();

            if (! $exists) {
                abort(404, 'No record for this business date.');
            }

            return;
        }

        $exists = Sale::query()
            ->where('cashier_id', $user->id)
            ->where('status', 'completed')
            ->whereDate('business_date', $businessDate)
            ->exists();

        $hasDenomination = Denomination::query()
            ->where('cashier_id', $user->id)
            ->whereDate('business_date', $businessDate)
            ->exists();

        if (! $exists && ! $hasDenomination) {
            abort(404, 'No record for this business date.');
        }
    }

    private function buildSummary(string $businessDate): array
    {
        $user = Auth::user();
        $isAdmin = $user->role === RoleEnum::Admin;

        $salesQuery = Sale::query()
            ->where('status', 'completed')
            ->whereDate('business_date', $businessDate)
            ->with(['items'])
            ->orderBy('created_at');

        if (! $isAdmin) {
            $salesQuery->where('cashier_id', $user->id);
        }

        $sales = $salesQuery->get();

        $denominationQuery = fn () => Denomination::query()
            ->whereDate('business_date', $businessDate)
            ->when(! $isAdmin, fn ($q) => $q->where('cashier_id', $user->id));

        $beginning = $denominationQuery()->where('type', 'cash_beginning')->first();
        $cashInTotal = (float) $denominationQuery()->where('type', 'cash_in')->sum('amount');
        $cashOutTotal = (float) $denominationQuery()->where('type', 'cash_out')->sum('amount');

        $beginningAmount = (float) ($beginning?->amount ?? 0);
        $expectedDrawer = $beginningAmount + $cashInTotal - $cashOutTotal;

        $itemBreakdownQuery = SaleItem::query()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')
            ->whereDate('sales.business_date', $businessDate);

        if (! $isAdmin) {
            $itemBreakdownQuery->where('sales.cashier_id', $user->id);
        }

        $itemBreakdown = $itemBreakdownQuery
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
            ]);

        $paymentBreakdownQuery = Sale::query()
            ->where('status', 'completed')
            ->whereDate('business_date', $businessDate);

        if (! $isAdmin) {
            $paymentBreakdownQuery->where('cashier_id', $user->id);
        }

        $paymentBreakdown = $paymentBreakdownQuery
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
            ]);

        return [
            'business_date' => $businessDate,
            'sales' => [
                'count' => $sales->count(),
                'gross_total' => (float) $sales->sum('total'),
                'subtotal' => (float) $sales->sum('subtotal'),
                'discount_total' => (float) $sales->sum('discount'),
                'items' => $sales->map(fn (Sale $s) => [
                    'reference_no' => $s->reference_no,
                    'created_at' => $s->created_at?->format('H:i'),
                    'total' => (float) $s->total,
                    'payment_method' => $s->payment_method,
                    'items_count' => $s->items->count(),
                ]),
            ],
            'cash' => [
                'beginning' => $beginningAmount,
                'cash_in' => $cashInTotal,
                'cash_out' => $cashOutTotal,
                'expected_drawer' => $expectedDrawer,
            ],
            'item_breakdown' => $itemBreakdown,
            'payment_breakdown' => $paymentBreakdown,
        ];
    }
}
