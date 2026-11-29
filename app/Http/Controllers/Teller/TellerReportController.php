<?php

namespace App\Http\Controllers\Teller;

use App\Enum\RoleEnum;
use App\Http\Controllers\Controller;
use App\Models\Denomination;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TellerReportController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user->role === RoleEnum::Admin;

        $from = $request->query('from');
        $to = $request->query('to');
        $cashierId = $request->query('cashier_id');

        // Admins can filter by any cashier; staff can only see themselves.
        if (! $isAdmin) {
            $cashierId = $user->id;
        } elseif ($cashierId === 'all' || $cashierId === null || $cashierId === '') {
            $cashierId = null; // means "all cashiers" for admin
        }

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

        // Collect cashier names so the frontend can show them per row.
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

        $dates = $rawRows->map(function ($row) use ($cashierNames) {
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

        // Admin-only list of cashiers to filter by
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

    /* ------------------------------------------------------------------ */
    /* Helpers */
    /* ------------------------------------------------------------------ */

    private function ensureOwnership(string $businessDate): void
    {
        $user = Auth::user();

        if ($user->role === RoleEnum::Admin) {
            // Admins can view any date that has records at all.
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

        // Staff: only their own records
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

        // Admin: summarise across all cashiers for the date.
        // Staff: only their own.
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
