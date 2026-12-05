<?php

namespace App\Http\Controllers\Teller;

use App\Enum\BookingStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Denomination;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TellerController extends Controller
{
    public function index()
    {
        $businessDate = now()->toDateString();
        $cashierId = Auth::id();

        /* ------------------------------------------------------------------ */
        /* Catalog */
        /* ------------------------------------------------------------------ */
        $services = Service::active()
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(fn (Service $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'category' => $s->category,
                'price' => (float) $s->price,
                'duration_minutes' => $s->duration_minutes,
            ]);

        $products = Product::query()
            ->sellable()
            ->where('stock', '>', 0)
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'category' => $p->category,
                'brand' => $p->brand,
                'price' => (float) $p->price,
                'stock' => $p->stock,
                'unit' => $p->unit,
            ]);

        /* ------------------------------------------------------------------ */
        /* Confirmed appointments */
        /* ------------------------------------------------------------------ */
        $confirmed = Booking::query()
            ->where('status', BookingStatusEnum::Confirmed->value)
            ->whereDate('booking_date', '>=', $businessDate)
            ->orderBy('booking_date')
            ->orderBy('time_slot')
            ->limit(50)
            ->get()
            ->map(fn (Booking $b) => [
                'id' => $b->id,
                'reference_no' => $b->reference_no,
                'full_name' => $b->full_name,
                'phone' => $b->phone,
                'service_name' => $b->service_name,
                'service_category' => $b->service_category,
                'service_price' => (float) $b->service_price,
                'service_duration' => $b->service_duration,
                'booking_date' => $b->booking_date->format('Y-m-d'),
                'time_slot' => $b->time_slot,
            ]);

        /* ------------------------------------------------------------------ */
        /* Sales */
        /* ------------------------------------------------------------------ */
        $todaySales = Sale::query()
            ->where('cashier_id', $cashierId)
            ->where('status', 'completed')
            ->whereDate('business_date', $businessDate)
            ->get();

        /* ------------------------------------------------------------------ */
        /* Drawer movements */
        /* */
        /* Cash beginning is the only opening amount. Everything after that */
        /* (both manual and sale-driven) is recorded as cash_in / cash_out. */
        /* A cash sale with change therefore produces BOTH: */
        /*   - cash_in  = amount_paid  (bills physically received) */
        /*   - cash_out = change_due   (bills physically returned) */
        /* */
        /* The expected drawer is simply: */
        /*   beginning + total cash_in − total cash_out */
        /* ------------------------------------------------------------------ */
        $cashBeginning = (float) Denomination::query()
            ->where('cashier_id', $cashierId)
            ->where('type', 'cash_beginning')
            ->whereDate('business_date', $businessDate)
            ->sum('amount');

        $cashInTotal = (float) Denomination::query()
            ->where('cashier_id', $cashierId)
            ->where('type', 'cash_in')
            ->whereDate('business_date', $businessDate)
            ->sum('amount');

        $cashOutTotal = (float) Denomination::query()
            ->where('cashier_id', $cashierId)
            ->where('type', 'cash_out')
            ->whereDate('business_date', $businessDate)
            ->sum('amount');

        $cashInManual = (float) Denomination::query()
            ->where('cashier_id', $cashierId)
            ->where('type', 'cash_in')
            ->whereNull('sale_id')
            ->whereDate('business_date', $businessDate)
            ->sum('amount');

        $cashOutManual = (float) Denomination::query()
            ->where('cashier_id', $cashierId)
            ->where('type', 'cash_out')
            ->whereNull('sale_id')
            ->whereDate('business_date', $businessDate)
            ->sum('amount');

        $drawerCount = Denomination::query()
            ->where('cashier_id', $cashierId)
            ->where('type', 'drawer_count')
            ->whereDate('business_date', $businessDate)
            ->latest()
            ->first();

        /* Net cash sales (informational; equals sum of cash sale totals) */
        $cashSalesNet = (float) $todaySales
            ->where('payment_method', 'cash')
            ->sum('total');

        /* ------------------------------------------------------------------ */
        /* Expected drawer */
        /*   = beginning + (all cash in) − (all cash out) */
        /* ------------------------------------------------------------------ */
        $expectedDrawer = $cashBeginning + $cashInTotal - $cashOutTotal;

        /* ------------------------------------------------------------------ */
        /* Counted & variance */
        /* ------------------------------------------------------------------ */
        $countedAmount = $drawerCount ? (float) $drawerCount->amount : null;
        $hasDrawerCount = $countedAmount !== null;

        $variance = $hasDrawerCount ? round($countedAmount - $expectedDrawer, 2) : null;

        $varianceState = match (true) {
            ! $hasDrawerCount => 'uncounted',
            $variance === 0.0 => 'balanced',
            $variance > 0 => 'over',
            default => 'short',
        };

        $hasBeginning = Denomination::query()
            ->where('cashier_id', $cashierId)
            ->where('type', 'cash_beginning')
            ->whereDate('business_date', $businessDate)
            ->exists();

        return Inertia::render('Teller/Teller', [
            'services' => $services,
            'products' => $products,
            'confirmedAppointments' => $confirmed,
            'recentSales' => $todaySales
                ->sortByDesc('created_at')
                ->take(10)
                ->values()
                ->map(fn (Sale $s) => [
                    'id' => $s->id,
                    'reference_no' => $s->reference_no,
                    'total' => (float) $s->total,
                    'payment_method' => $s->payment_method,
                    'created_at' => $s->created_at?->format('H:i'),
                ]),
            'stats' => [
                'business_date' => $businessDate,

                /* sales */
                'today_count' => $todaySales->count(),
                'today_revenue' => (float) $todaySales->sum('total'),
                'cash_sales_net' => $cashSalesNet,

                /* drawer */
                'cash_beginning' => $cashBeginning,
                'cash_in_total' => $cashInTotal,
                'cash_out_total' => $cashOutTotal,
                'cash_in_manual' => $cashInManual,
                'cash_out_manual' => $cashOutManual,
                'expected_drawer' => $expectedDrawer,
                'counted_amount' => $countedAmount,
                'variance' => $variance,
                'variance_state' => $varianceState,

                /* flags */
                'has_beginning' => $hasBeginning,
                'has_drawer_count' => $hasDrawerCount,
                'confirmed_appointments' => $confirmed->count(),
            ],
        ]);
    }

    public function checkout(Request $request)
    {
        /* ------------------------------------------------------------------ */
        /* 1. Validate */
        /* ------------------------------------------------------------------ */
        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.item_type' => ['required_with:items', 'in:service,product'],
            'items.*.item_id' => ['required_with:items', 'uuid'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1', 'max:1000'],

            'booking_ids' => ['nullable', 'array'],
            'booking_ids.*' => ['nullable', 'uuid', 'exists:bookings,id'],

            'discount' => ['nullable', 'numeric', 'min:0'],
            'amount_paid' => ['required', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:cash,card,gcash,other'],
            'notes' => ['nullable', 'string', 'max:500'],

            /* Cash breakdown of what the customer handed over (display only) */
            'denomination' => ['nullable', 'array'],
            'denomination.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $hasItems = ! empty($data['items']);
        $hasBookings = ! empty($data['booking_ids']);

        if (! $hasItems && ! $hasBookings) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product, service, or appointment to the cart.',
            ]);
        }

        try {
            DB::beginTransaction();

            $businessDate = now()->toDateString();
            $resolved = [];
            $subtotal = 0;

            /* ------------------------------------------------------------------ */
            /* 2. Resolve services / products */
            /* ------------------------------------------------------------------ */
            foreach ($data['items'] ?? [] as $row) {
                $quantity = (int) $row['quantity'];

                if ($row['item_type'] === 'service') {
                    $service = Service::findOrFail($row['item_id']);
                    $unitPrice = (float) $service->price;

                    $resolved[] = [
                        'item_type' => 'service',
                        'item_id' => $service->id,
                        'item_name' => $service->name,
                        'item_sku' => null,
                        'unit_price' => $unitPrice,
                        'quantity' => $quantity,
                        'line_total' => $unitPrice * $quantity,
                    ];
                } else {
                    $product = Product::lockForUpdate()->findOrFail($row['item_id']);

                    if (! $product->sellable) {
                        throw ValidationException::withMessages([
                            'items' => "{$product->name} is not available for sale.",
                        ]);
                    }

                    if ($product->stock < $quantity) {
                        throw ValidationException::withMessages([
                            'items' => "Not enough stock for {$product->name}. Only {$product->stock} left.",
                        ]);
                    }

                    $unitPrice = (float) $product->price;
                    $resolved[] = [
                        'item_type' => 'product',
                        'item_id' => $product->id,
                        'item_name' => $product->name,
                        'item_sku' => $product->sku,
                        'unit_price' => $unitPrice,
                        'quantity' => $quantity,
                        'line_total' => $unitPrice * $quantity,
                    ];

                    $product->decrement('stock', $quantity);
                }

                $subtotal += end($resolved)['line_total'];
            }

            /* ------------------------------------------------------------------ */
            /* 3. Resolve appointments → SaleItems */
            /* ------------------------------------------------------------------ */
            $bookingsForSale = collect();
            if ($hasBookings) {
                $bookingsForSale = Booking::query()
                    ->whereIn('id', $data['booking_ids'])
                    ->where('status', BookingStatusEnum::Confirmed->value)
                    ->lockForUpdate()
                    ->get();

                foreach ($bookingsForSale as $booking) {
                    $unitPrice = (float) $booking->service_price;

                    $resolved[] = [
                        'item_type' => 'service',
                        'item_id' => $booking->service_id ?? $booking->id,
                        'item_name' => $booking->service_name,
                        'item_sku' => $booking->reference_no,
                        'unit_price' => $unitPrice,
                        'quantity' => 1,
                        'line_total' => $unitPrice,
                    ];

                    $subtotal += $unitPrice;
                }
            }

            $discount = (float) ($data['discount'] ?? 0);
            $total = max(0, $subtotal - $discount);
            $amountPaid = (float) $data['amount_paid'];

            if ($amountPaid < $total) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'Amount paid is less than the total.',
                ]);
            }

            $changeDue = round($amountPaid - $total, 2);

            /* ------------------------------------------------------------------ */
            /* 4. Create sale + line items */
            /* ------------------------------------------------------------------ */
            $sale = Sale::create([
                'reference_no' => Sale::generateReference($businessDate),
                'cashier_id' => Auth::id(),
                'business_date' => $businessDate,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $total,
                'amount_paid' => $amountPaid,
                'change_due' => $changeDue,
                'payment_method' => $data['payment_method'],
                'status' => 'completed',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($resolved as $item) {
                SaleItem::create(array_merge($item, ['sale_id' => $sale->id]));
            }

            /* ------------------------------------------------------------------ */
            /* 5. Mark linked bookings completed */
            /* ------------------------------------------------------------------ */
            if ($bookingsForSale->isNotEmpty()) {
                Booking::query()
                    ->whereIn('id', $bookingsForSale->pluck('id'))
                    ->where('status', BookingStatusEnum::Confirmed->value)
                    ->update(['status' => BookingStatusEnum::Completed->value]);
            }

            /* ------------------------------------------------------------------ */
            /* 6. Record cash drawer movements for cash sales */
            /* */
            /* The customer physically hands over `amount_paid` → cash_in. */
            /* The cashier physically returns `change_due`     → cash_out. */
            /* */
            /* Both are persisted so the physical drawer reconciles exactly. */
            /* Net effect = amount_paid − change_due = sale.total */
            /* ------------------------------------------------------------------ */
            if ($data['payment_method'] === 'cash') {
                $cashierId = Auth::id();

                $breakdown = collect($data['denomination'] ?? [])
                    ->filter(fn ($q) => (int) $q > 0)
                    ->mapWithKeys(fn ($q, $d) => [(int) $d => (int) $q])
                    ->all();

                if ($amountPaid > 0) {
                    Denomination::create([
                        'cashier_id' => $cashierId,
                        'sale_id' => $sale->id,
                        'type' => 'cash_in',
                        'business_date' => $businessDate,
                        'amount' => $amountPaid,
                        'breakdown' => $breakdown ?: null,
                        'notes' => "Sale {$sale->reference_no} – cash received",
                    ]);
                }

                if ($changeDue > 0) {
                    Denomination::create([
                        'cashier_id' => $cashierId,
                        'sale_id' => $sale->id,
                        'type' => 'cash_out',
                        'business_date' => $businessDate,
                        'amount' => $changeDue,
                        'breakdown' => null,
                        'notes' => "Sale {$sale->reference_no} – change given",
                    ]);
                }
            }

            DB::commit();

            return back()->with([
                'success' => "Sale {$sale->reference_no} completed.",
                'receipt_sale_id' => $sale->id,
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            throw ValidationException::withMessages([
                'checkout' => 'Checkout failed. Please try again.',
            ]);
        }
    }

    public function receipt(Sale $sale)
    {
        if (Auth::user()->role->value === 'cashier' && $sale->cashier_id !== Auth::id()) {
            abort(403);
        }

        $sale->load(['items', 'cashier.profile']);

        return response()->json([
            'reference_no' => $sale->reference_no,
            'business_date' => $sale->business_date?->format('Y-m-d'),
            'created_at' => $sale->created_at?->toIso8601String(),
            'cashier' => [
                'name' => trim(
                    ($sale->cashier?->profile?->firstname ?? '').' '.
                    ($sale->cashier?->profile?->lastname ?? '')
                ) ?: $sale->cashier?->email,
            ],
            'items' => $sale->items->map(fn (SaleItem $i) => [
                'item_type' => $i->item_type,
                'item_name' => $i->item_name,
                'item_sku' => $i->item_sku,
                'unit_price' => (float) $i->unit_price,
                'quantity' => $i->quantity,
                'line_total' => (float) $i->line_total,
            ]),
            'subtotal' => (float) $sale->subtotal,
            'discount' => (float) $sale->discount,
            'total' => (float) $sale->total,
            'amount_paid' => (float) $sale->amount_paid,
            'change_due' => (float) $sale->change_due,
            'payment_method' => $sale->payment_method,
        ]);
    }

    public function printReceipt(Sale $sale)
    {
        if (Auth::user()->role->value === 'cashier' && $sale->cashier_id !== Auth::id()) {
            abort(403);
        }

        $sale->load(['items', 'cashier.profile']);

        return view('teller.receipt', [
            'sale' => $sale,
            'businessDate' => $sale->business_date?->format('Y-m-d'),
            'cashierName' => trim(
                ($sale->cashier?->profile?->firstname ?? '').' '.
                ($sale->cashier?->profile?->lastname ?? '')
            ) ?: $sale->cashier?->email,
        ]);
    }

    public function denomination(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:cash_beginning,cash_in,cash_out,drawer_count'],
            'breakdown' => ['required', 'array'],
            'breakdown.*' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $breakdown = array_filter($data['breakdown'], fn ($q) => (int) $q > 0);
        $total = 0;

        foreach ($breakdown as $denomination => $count) {
            $total += ((int) $denomination) * ((int) $count);
        }

        if ($total <= 0) {
            return back()->withErrors(['breakdown' => 'Enter at least one denomination.']);
        }

        $businessDate = now()->toDateString();

        if ($data['type'] === 'cash_beginning') {
            $exists = Denomination::query()
                ->where('cashier_id', Auth::id())
                ->where('type', 'cash_beginning')
                ->whereDate('business_date', $businessDate)
                ->exists();

            if ($exists) {
                return back()->withErrors([
                    'breakdown' => 'Cash beginning is already recorded for today.',
                ]);
            }
        }

        if ($data['type'] === 'drawer_count') {
            $exists = Denomination::query()
                ->where('cashier_id', Auth::id())
                ->where('type', 'drawer_count')
                ->whereDate('business_date', $businessDate)
                ->exists();

            if ($exists) {
                return back()->withErrors([
                    'breakdown' => 'Drawer is already counted for today.',
                ]);
            }
        }

        Denomination::create([
            'cashier_id' => Auth::id(),
            'sale_id' => null,
            'type' => $data['type'],
            'business_date' => $businessDate,
            'amount' => $total,
            'breakdown' => $breakdown,
            'notes' => $data['notes'] ?? null,
        ]);

        $label = match ($data['type']) {
            'cash_beginning' => 'Cash beginning',
            'cash_in' => 'Cash in',
            'cash_out' => 'Cash out',
            'drawer_count' => 'Drawer count',
        };

        return back()->with('success', "{$label} recorded.");
    }
}
