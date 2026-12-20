<?php

namespace App\Http\Controllers\Teller;

use App\Enum\BookingStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Denomination;
use App\Models\Product;
use App\Models\Promo;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TellerController extends Controller
{
    /* ================================================================== */
    /* INDEX */
    /* ================================================================== */

    public function index(): Response
    {
        $businessDate = now()->toDateString();
        $cashierId = Auth::id();

        $promos = $this->loadActivePromos();
        $promoPayload = $this->promoPayload($promos);

        $services = $this->loadServiceTiles($promos);
        $products = $this->loadProductTiles($promos);
        $confirmed = $this->loadConfirmedAppointments($businessDate, $promos);

        $todaySales = $this->loadTodaySales($cashierId, $businessDate);
        $drawer = $this->buildDrawerStats($cashierId, $businessDate, $todaySales);

        return Inertia::render('Teller/Teller', [
            'services' => $services,
            'products' => $products,
            'confirmedAppointments' => $confirmed,
            'promos' => $promoPayload,
            'recentSales' => $this->recentSalesPayload($todaySales),
            'stats' => $drawer + [
                'business_date' => $businessDate,
                'confirmed_appointments' => $confirmed->count(),
            ],
        ]);
    }

    /* ================================================================== */
    /* CHECKOUT */
    /* ================================================================== */

    public function checkout(Request $request)
    {
        $data = $this->validateCheckout($request);

        if (empty($data['items'] ?? []) && empty($data['booking_ids'] ?? [])) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product, service, or appointment to the cart.',
            ]);
        }

        try {
            DB::beginTransaction();

            $resolved = [];
            $bookings = collect();

            $this->resolveItems($data, $resolved);
            $this->resolveBookings($data, $resolved, $bookings);

            $promos = $this->loadActivePromos();
            [$promoDiscount, $appliedPromos] = $this->applyPromos($resolved, $promos);

            $totals = $this->computeTotals($data, $resolved, $promoDiscount);

            $commission = $this->computeCommission($data, $totals['total']);
            $sale = $this->createSale(
                $data, $totals, $promoDiscount, $appliedPromos, $commission,
            );

            $this->createSaleItems($sale, $resolved);
            $this->completeBookings($bookings);
            $this->incrementPromoUsage($appliedPromos);
            $this->recordDenominations($sale, $data, $totals);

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

    /* ================================================================== */
    /* RECEIPT / PRINT */
    /* ================================================================== */

    public function receipt(Sale $sale)
    {
        $this->ensureCashierOwns($sale);
        $sale->load(['items', 'cashier.profile']);

        return response()->json($this->receiptPayload($sale));
    }

    public function printReceipt(Sale $sale)
    {
        $this->ensureCashierOwns($sale);
        $sale->load(['items', 'cashier.profile']);

        return view('teller.receipt', [
            'sale' => $sale,
            'businessDate' => $sale->business_date?->format('Y-m-d'),
            'cashierName' => $this->cashierName($sale->cashier),
        ]);
    }

    /* ================================================================== */
    /* DENOMINATION */
    /* ================================================================== */

    public function denomination(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:cash_beginning,cash_in,cash_out,drawer_count'],
            'breakdown' => ['required', 'array'],
            'breakdown.*' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $breakdown = array_filter($data['breakdown'], fn ($q) => (int) $q > 0);
        $total = $this->sumBreakdown($breakdown);

        if ($total <= 0) {
            return back()->withErrors(['breakdown' => 'Enter at least one denomination.']);
        }

        $businessDate = now()->toDateString();

        if ($err = $this->checkDenominationConflicts($data['type'], $businessDate)) {
            return back()->withErrors(['breakdown' => $err]);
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

        return back()->with('success', $this->denominationLabel($data['type']).' recorded.');
    }

    /* ================================================================== */
    /* --- INDEX HELPERS --- */
    /* ================================================================== */

    private function loadActivePromos()
    {
        return Promo::query()
            ->active()
            ->with('targets')
            ->orderByDesc('value')
            ->get();
    }

    private function promoPayload($promos): array
    {
        return $promos->map(fn (Promo $p) => [
            'id' => $p->id,
            'code' => $p->code,
            'title' => $p->title,
            'description' => $p->description,
            'type' => $p->type,
            'value' => (float) $p->value,
            'min_amount' => $p->min_amount !== null ? (float) $p->min_amount : null,
            'max_discount' => $p->max_discount !== null ? (float) $p->max_discount : null,
            'applies_to' => $p->applies_to,
            'starts_at' => $p->starts_at->format('Y-m-d'),
            'ends_at' => $p->ends_at->format('Y-m-d'),
            'targets' => $p->targets->map(fn ($t) => [
                'target_id' => $t->target_id,
                'target_type' => $t->target_type,
            ])->values(),
        ])->all();
    }

    private function loadServiceTiles($promos)
    {
        return Service::active()
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(function (Service $s) use ($promos) {
                [$discount, $promo] = $this->bestPromoFor($s, 'service', $promos);

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'category' => $s->category,
                    'price' => (float) $s->price,
                    'duration_minutes' => $s->duration_minutes,
                    'discounted_price' => round((float) $s->price - $discount, 2),
                    'discount_amount' => round($discount, 2),
                    'promo_code' => $promo?->code,
                    'promo_title' => $promo?->title,
                ];
            });
    }

    private function loadProductTiles($promos)
    {
        return Product::query()
            ->sellable()
            ->where('stock', '>', 0)
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) use ($promos) {
                [$discount, $promo] = $this->bestPromoFor($p, 'product', $promos);

                return [
                    'id' => $p->id,
                    'sku' => $p->sku,
                    'name' => $p->name,
                    'category' => $p->category,
                    'brand' => $p->brand,
                    'price' => (float) $p->price,
                    'stock' => $p->stock,
                    'unit' => $p->unit,
                    'discounted_price' => round((float) $p->price - $discount, 2),
                    'discount_amount' => round($discount, 2),
                    'promo_code' => $promo?->code,
                    'promo_title' => $promo?->title,
                ];
            });
    }

    private function loadConfirmedAppointments(string $businessDate, $promos)
    {
        return Booking::query()
            ->where('status', BookingStatusEnum::Confirmed->value)
            ->whereDate('booking_date', '>=', $businessDate)
            ->orderBy('booking_date')
            ->orderBy('time_slot')
            ->limit(50)
            ->get()
            ->map(function (Booking $b) use ($promos) {
                $bestDiscount = 0.0;
                $bestPromo = null;

                foreach ($promos as $promo) {
                    if (! $promo->appliesToService($b->service_id)) {
                        continue;
                    }
                    $d = $promo->discountFor((float) $b->service_price);
                    if ($d > $bestDiscount) {
                        $bestDiscount = $d;
                        $bestPromo = $promo;
                    }
                }

                return [
                    'id' => $b->id,
                    'reference_no' => $b->reference_no,
                    'full_name' => $b->full_name,
                    'phone' => $b->phone,
                    'service_id' => $b->service_id,
                    'service_name' => $b->service_name,
                    'service_category' => $b->service_category,
                    'service_price' => (float) $b->service_price,
                    'service_duration' => $b->service_duration,
                    'booking_date' => $b->booking_date->format('Y-m-d'),
                    'time_slot' => $b->time_slot,
                    'discounted_price' => round((float) $b->service_price - $bestDiscount, 2),
                    'discount_amount' => round($bestDiscount, 2),
                    'promo_code' => $bestPromo?->code,
                ];
            });
    }

    private function loadTodaySales(string $cashierId, string $businessDate)
    {
        return Sale::query()
            ->where('cashier_id', $cashierId)
            ->where('status', 'completed')
            ->whereDate('business_date', $businessDate)
            ->get();
    }

    private function buildDrawerStats(string $cashierId, string $businessDate, $todaySales): array
    {
        $sum = fn (string $type, bool $manualOnly = false) => (float) Denomination::query()
            ->where('cashier_id', $cashierId)
            ->where('type', $type)
            ->when($manualOnly, fn ($q) => $q->whereNull('sale_id'))
            ->whereDate('business_date', $businessDate)
            ->sum('amount');

        $beginning = $sum('cash_beginning');
        $cashIn = $sum('cash_in');
        $cashOut = $sum('cash_out');
        $expected = $beginning + $cashIn - $cashOut;

        $drawerCount = Denomination::query()
            ->where('cashier_id', $cashierId)
            ->where('type', 'drawer_count')
            ->whereDate('business_date', $businessDate)
            ->latest()
            ->first();

        $counted = $drawerCount ? (float) $drawerCount->amount : null;
        $hasCount = $counted !== null;
        $variance = $hasCount ? round($counted - $expected, 2) : null;

        $state = match (true) {
            ! $hasCount => 'uncounted',
            $variance === 0.0 => 'balanced',
            $variance > 0 => 'over',
            default => 'short',
        };

        return [
            'today_count' => $todaySales->count(),
            'today_revenue' => (float) $todaySales->sum('total'),
            'cash_sales_net' => (float) $todaySales->where('payment_method', 'cash')->sum('total'),
            'cash_beginning' => $beginning,
            'cash_in_total' => $cashIn,
            'cash_out_total' => $cashOut,
            'cash_in_manual' => $sum('cash_in', true),
            'cash_out_manual' => $sum('cash_out', true),
            'expected_drawer' => $expected,
            'counted_amount' => $counted,
            'variance' => $variance,
            'variance_state' => $state,
            'has_beginning' => Denomination::query()
                ->where('cashier_id', $cashierId)
                ->where('type', 'cash_beginning')
                ->whereDate('business_date', $businessDate)
                ->exists(),
            'has_drawer_count' => $hasCount,
        ];
    }

    private function recentSalesPayload($todaySales): array
    {
        return $todaySales
            ->sortByDesc('created_at')
            ->take(10)
            ->values()
            ->map(fn (Sale $s) => [
                'id' => $s->id,
                'reference_no' => $s->reference_no,
                'total' => (float) $s->total,
                'payment_method' => $s->payment_method,
                'created_at' => $s->created_at?->format('H:i'),
            ])
            ->all();
    }

    /* ================================================================== */
    /* --- CHECKOUT HELPERS --- */
    /* ================================================================== */

    private function validateCheckout(Request $request): array
    {
        return $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.item_type' => ['required_with:items', 'in:service,product'],
            'items.*.item_id' => ['required_with:items', 'uuid'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1', 'max:1000'],

            'booking_ids' => ['nullable', 'array'],
            'booking_ids.*' => ['nullable', 'uuid', 'exists:bookings,id'],

            'discount' => ['nullable', 'numeric', 'min:0'],
            'percentage_discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'referral_discount' => ['nullable', 'numeric', 'min:0'],
            'referral_name' => ['nullable', 'string', 'max:150'],
            'commission' => ['nullable', 'numeric', 'min:0'],
            'commission_type' => ['nullable', 'in:fixed,percentage'],
            'commission_note' => ['nullable', 'string', 'max:150'],

            'amount_paid' => ['required', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:cash,card,gcash,other'],
            'notes' => ['nullable', 'string', 'max:500'],

            'denomination' => ['nullable', 'array'],
            'denomination.*' => ['nullable', 'integer', 'min:0'],

            'applied_promos' => ['nullable', 'array'],
            'applied_promos.*.code' => ['required_with:applied_promos', 'string'],
            'applied_promos.*.title' => ['nullable', 'string'],
            'applied_promos.*.amount' => ['required_with:applied_promos', 'numeric', 'min:0'],
        ]);
    }

    /** Resolve service/product rows from `items` into $resolved. */
    private function resolveItems(array $data, array &$resolved): void
    {
        foreach ($data['items'] ?? [] as $row) {
            $quantity = (int) $row['quantity'];

            if ($row['item_type'] === 'service') {
                $service = Service::findOrFail($row['item_id']);
                $price = (float) $service->price;

                $resolved[] = [
                    'item_type' => 'service',
                    'item_id' => $service->id,
                    'item_name' => $service->name,
                    'item_sku' => null,
                    'base_price' => $price,
                    'unit_price' => $price,
                    'quantity' => $quantity,
                    'line_total' => $price * $quantity,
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

                $price = (float) $product->price;
                $resolved[] = [
                    'item_type' => 'product',
                    'item_id' => $product->id,
                    'item_name' => $product->name,
                    'item_sku' => $product->sku,
                    'base_price' => $price,
                    'unit_price' => $price,
                    'quantity' => $quantity,
                    'line_total' => $price * $quantity,
                ];

                $product->decrement('stock', $quantity);
            }
        }
    }

    /** Resolve confirmed bookings from `booking_ids` into $resolved, collect models. */
    private function resolveBookings(array $data, array &$resolved, &$bookings): void
    {
        if (empty($data['booking_ids'])) {
            $bookings = collect();

            return;
        }

        $bookings = Booking::query()
            ->whereIn('id', $data['booking_ids'])
            ->where('status', BookingStatusEnum::Confirmed->value)
            ->lockForUpdate()
            ->get();

        foreach ($bookings as $booking) {
            $price = (float) $booking->service_price;

            $resolved[] = [
                'item_type' => 'service',
                'item_id' => $booking->service_id ?? $booking->id,
                'item_name' => $booking->service_name,
                'item_sku' => $booking->reference_no,
                'base_price' => $price,
                'unit_price' => $price,
                'quantity' => 1,
                'line_total' => $price,
            ];
        }
    }

    /**
     * Apply the best promo per line, mutating $resolved.
     * Returns [promoDiscount, appliedPromos] where appliedPromos is
     * an assoc array keyed by promo id.
     */
    private function applyPromos(array &$resolved, $promos): array
    {
        $promoDiscount = 0.0;
        $appliedPromos = [];

        foreach ($resolved as &$line) {
            $model = $line['item_type'] === 'service'
                ? Service::find($line['item_id'])
                : Product::find($line['item_id']);

            if (! $model) {
                continue;
            }

            [$bestDiscountPerUnit, $best] = $this->bestPromoFor($model, $line['item_type'], $promos);

            if (! $best || $bestDiscountPerUnit <= 0) {
                continue;
            }

            $lineDiscount = round($bestDiscountPerUnit * $line['quantity'], 2);

            $line['unit_price'] = round((float) $line['base_price'] - $bestDiscountPerUnit, 2);
            $line['line_total'] = round($line['unit_price'] * $line['quantity'], 2);

            $promoDiscount += $lineDiscount;

            if (! isset($appliedPromos[$best->id])) {
                $appliedPromos[$best->id] = [
                    'id' => $best->id,
                    'code' => $best->code,
                    'title' => $best->title,
                    'amount' => 0.0,
                ];
            }
            $appliedPromos[$best->id]['amount'] = round(
                $appliedPromos[$best->id]['amount'] + $lineDiscount, 2
            );
        }
        unset($line);

        return [round($promoDiscount, 2), $appliedPromos];
    }

    /** Compute subtotal, discounts (promo/percentage/referral/manual), and total. */
    private function computeTotals(array $data, array $resolved, float $promoDiscount): array
    {
        $subtotalBeforePromo = 0.0;
        $subtotalAfterPromo = 0.0;

        foreach ($resolved as $line) {
            $subtotalBeforePromo += $line['base_price'] * $line['quantity'];
            $subtotalAfterPromo += $line['line_total'];
        }

        $subtotalBeforePromo = round($subtotalBeforePromo, 2);
        $subtotalAfterPromo = round($subtotalAfterPromo, 2);

        $percentageDiscount = round(
            $subtotalAfterPromo * ((float) ($data['percentage_discount'] ?? 0) / 100),
            2
        );
        $percentageDiscount = min($percentageDiscount, $subtotalAfterPromo);
        $afterPercentage = round($subtotalAfterPromo - $percentageDiscount, 2);

        $referralDiscount = round(
            min((float) ($data['referral_discount'] ?? 0), $afterPercentage),
            2
        );
        $afterReferral = round($afterPercentage - $referralDiscount, 2);

        $manualDiscount = round(
            min((float) ($data['discount'] ?? 0), $afterReferral),
            2
        );

        $totalDiscount = round(
            $promoDiscount + $percentageDiscount + $referralDiscount + $manualDiscount,
            2
        );
        $total = max(0, round($afterReferral - $manualDiscount, 2));

        $amountPaid = (float) $data['amount_paid'];
        if ($amountPaid < $total) {
            throw ValidationException::withMessages([
                'amount_paid' => 'Amount paid is less than the total.',
            ]);
        }

        return [
            'subtotal_before_promo' => $subtotalBeforePromo,
            'promo_discount' => $promoDiscount,
            'percentage_discount' => $percentageDiscount,
            'referral_discount' => $referralDiscount,
            'manual_discount' => $manualDiscount,
            'total_discount' => $totalDiscount,
            'total' => $total,
            'amount_paid' => $amountPaid,
            'change_due' => round($amountPaid - $total, 2),
        ];
    }

    private function computeCommission(array $data, float $total): float
    {
        $type = $data['commission_type'] ?? 'fixed';
        $input = (float) ($data['commission'] ?? 0);

        $commission = $type === 'percentage'
            ? round($total * ($input / 100), 2)
            : round($input, 2);

        return min($commission, $total);
    }

    private function createSale(
        array $data,
        array $totals,
        float $promoDiscount,
        array $appliedPromos,
        float $commission,
    ): Sale {
        return Sale::create([
            'reference_no' => Sale::generateReference(now()->toDateString()),
            'cashier_id' => Auth::id(),
            'business_date' => now()->toDateString(),
            'subtotal' => $totals['subtotal_before_promo'],
            'discount' => $totals['total_discount'],
            'promo_discount' => $promoDiscount,
            'percentage_discount' => $totals['percentage_discount'],
            'referral_discount' => $totals['referral_discount'],
            'referral_name' => $data['referral_name'] ?? null,
            'commission' => $commission,
            'commission_type' => $data['commission_type'] ?? 'fixed',
            'commission_note' => $data['commission_note'] ?? null,
            'total' => $totals['total'],
            'amount_paid' => $totals['amount_paid'],
            'change_due' => $totals['change_due'],
            'payment_method' => $data['payment_method'],
            'status' => 'completed',
            'notes' => $data['notes'] ?? null,
            'applied_promos' => array_values($appliedPromos) ?: null,
        ]);
    }

    private function createSaleItems(Sale $sale, array $resolved): void
    {
        foreach ($resolved as $item) {
            SaleItem::create([
                'sale_id' => $sale->id,
                'item_type' => $item['item_type'],
                'item_id' => $item['item_id'],
                'item_name' => $item['item_name'],
                'item_sku' => $item['item_sku'],
                'unit_price' => $item['unit_price'],
                'quantity' => $item['quantity'],
                'line_total' => $item['line_total'],
            ]);
        }
    }

    private function completeBookings($bookings): void
    {
        if ($bookings->isEmpty()) {
            return;
        }

        Booking::query()
            ->whereIn('id', $bookings->pluck('id'))
            ->where('status', BookingStatusEnum::Confirmed->value)
            ->update(['status' => BookingStatusEnum::Completed->value]);
    }

    private function incrementPromoUsage(array $appliedPromos): void
    {
        if (empty($appliedPromos)) {
            return;
        }

        Promo::whereIn('id', array_keys($appliedPromos))->increment('used_count');
    }

    private function recordDenominations(Sale $sale, array $data, array $totals): void
    {
        if ($data['payment_method'] !== 'cash') {
            return;
        }

        $cashierId = Auth::id();
        $businessDate = now()->toDateString();

        $breakdown = collect($data['denomination'] ?? [])
            ->filter(fn ($q) => (int) $q > 0)
            ->mapWithKeys(fn ($q, $d) => [(int) $d => (int) $q])
            ->all();

        if ($totals['amount_paid'] > 0) {
            Denomination::create([
                'cashier_id' => $cashierId,
                'sale_id' => $sale->id,
                'type' => 'cash_in',
                'business_date' => $businessDate,
                'amount' => $totals['amount_paid'],
                'breakdown' => $breakdown ?: null,
                'notes' => "Sale {$sale->reference_no} – cash received",
            ]);
        }

        if ($totals['change_due'] > 0) {
            Denomination::create([
                'cashier_id' => $cashierId,
                'sale_id' => $sale->id,
                'type' => 'cash_out',
                'business_date' => $businessDate,
                'amount' => $totals['change_due'],
                'breakdown' => null,
                'notes' => "Sale {$sale->reference_no} – change given",
            ]);
        }
    }

    /* ================================================================== */
    /* --- RECEIPT / PRINT HELPERS --- */
    /* ================================================================== */

    private function receiptPayload(Sale $sale): array
    {
        return [
            'reference_no' => $sale->reference_no,
            'business_date' => $sale->business_date?->format('Y-m-d'),
            'created_at' => $sale->created_at?->toIso8601String(),
            'cashier' => ['name' => $this->cashierName($sale->cashier)],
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
            'promo_discount' => (float) ($sale->promo_discount ?? 0),
            'percentage_discount' => (float) ($sale->percentage_discount ?? 0),
            'referral_discount' => (float) ($sale->referral_discount ?? 0),
            'referral_name' => $sale->referral_name,
            'commission' => (float) ($sale->commission ?? 0),
            'commission_type' => $sale->commission_type ?? 'fixed',
            'commission_note' => $sale->commission_note,
            'applied_promos' => $sale->applied_promos,
            'total' => (float) $sale->total,
            'amount_paid' => (float) $sale->amount_paid,
            'change_due' => (float) $sale->change_due,
            'payment_method' => $sale->payment_method,
        ];
    }

    /* ================================================================== */
    /* --- DENOMINATION HELPERS --- */
    /* ================================================================== */

    private function sumBreakdown(array $breakdown): float
    {
        $total = 0;
        foreach ($breakdown as $denomination => $count) {
            $total += ((int) $denomination) * ((int) $count);
        }

        return (float) $total;
    }

    private function checkDenominationConflicts(string $type, string $businessDate): ?string
    {
        if (! in_array($type, ['cash_beginning', 'drawer_count'], true)) {
            return null;
        }

        $exists = Denomination::query()
            ->where('cashier_id', Auth::id())
            ->where('type', $type)
            ->whereDate('business_date', $businessDate)
            ->exists();

        if (! $exists) {
            return null;
        }

        return $type === 'cash_beginning'
            ? 'Cash beginning is already recorded for today.'
            : 'Drawer is already counted for today.';
    }

    private function denominationLabel(string $type): string
    {
        return match ($type) {
            'cash_beginning' => 'Cash beginning',
            'cash_in' => 'Cash in',
            'cash_out' => 'Cash out',
            'drawer_count' => 'Drawer count',
        };
    }

    /* ================================================================== */
    /* --- SHARED HELPERS --- */
    /* ================================================================== */

    /**
     * Find the best promo for a given model.
     * Returns [discountAmount, ?Promo].
     */
    private function bestPromoFor($model, string $kind, $promos): array
    {
        $bestDiscount = 0.0;
        $best = null;

        foreach ($promos as $promo) {
            $applies = $kind === 'service'
                ? $promo->appliesToService($model->id)
                : $promo->appliesToProduct($model->id);

            if (! $applies) {
                continue;
            }

            $d = $promo->discountFor((float) $model->price);
            if ($d > $bestDiscount) {
                $bestDiscount = $d;
                $best = $promo;
            }
        }

        return [$bestDiscount, $best];
    }

    private function ensureCashierOwns(Sale $sale): void
    {
        if (Auth::user()->role->value === 'cashier' && $sale->cashier_id !== Auth::id()) {
            abort(403);
        }
    }

    private function cashierName($user): string
    {
        return trim(
            ($user?->profile?->firstname ?? '').' '.($user?->profile?->lastname ?? '')
        ) ?: ($user?->email ?? 'Unknown');
    }
}
