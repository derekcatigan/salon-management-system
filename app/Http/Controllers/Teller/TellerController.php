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

class TellerController extends Controller
{
    public function index()
    {
        $businessDate = now()->toDateString();
        $cashierId = Auth::id();

        /* Catalog */
        $services = Service::active()
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $products = Product::query()
            ->sellable()
            ->where('stock', '>', 0)
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        /* Active promos */
        $promos = Promo::query()
            ->active()
            ->with('targets')
            ->orderByDesc('value')
            ->get();

        $promoPayload = $promos->map(fn ($p) => [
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
        ]);

        $bestPromo = function ($model, string $kind) use ($promos) {
            $bestDiscount = 0.0;
            $bestPromo = null;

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
                    $bestPromo = $promo;
                }
            }

            return [$bestDiscount, $bestPromo];
        };

        $serviceTiles = $services->map(function (Service $s) use ($bestPromo) {
            [$discount, $promo] = $bestPromo($s, 'service');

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

        $productTiles = $products->map(function (Product $p) use ($bestPromo) {
            [$discount, $promo] = $bestPromo($p, 'product');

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

        /* Confirmed appointments */
        $confirmed = Booking::query()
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

        /* Sales */
        $todaySales = Sale::query()
            ->where('cashier_id', $cashierId)
            ->where('status', 'completed')
            ->whereDate('business_date', $businessDate)
            ->get();

        /* Drawer movements */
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

        $cashSalesNet = (float) $todaySales->where('payment_method', 'cash')->sum('total');
        $expectedDrawer = $cashBeginning + $cashInTotal - $cashOutTotal;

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
            'services' => $serviceTiles,
            'products' => $productTiles,
            'confirmedAppointments' => $confirmed,
            'promos' => $promoPayload,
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
                'today_count' => $todaySales->count(),
                'today_revenue' => (float) $todaySales->sum('total'),
                'cash_sales_net' => $cashSalesNet,
                'cash_beginning' => $cashBeginning,
                'cash_in_total' => $cashInTotal,
                'cash_out_total' => $cashOutTotal,
                'cash_in_manual' => $cashInManual,
                'cash_out_manual' => $cashOutManual,
                'expected_drawer' => $expectedDrawer,
                'counted_amount' => $countedAmount,
                'variance' => $variance,
                'variance_state' => $varianceState,
                'has_beginning' => $hasBeginning,
                'has_drawer_count' => $hasDrawerCount,
                'confirmed_appointments' => $confirmed->count(),
            ],
        ]);
    }

    public function checkout(Request $request)
    {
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

            'denomination' => ['nullable', 'array'],
            'denomination.*' => ['nullable', 'integer', 'min:0'],

            'applied_promos' => ['nullable', 'array'],
            'applied_promos.*.code' => ['required_with:applied_promos', 'string'],
            'applied_promos.*.title' => ['nullable', 'string'],
            'applied_promos.*.amount' => ['required_with:applied_promos', 'numeric', 'min:0'],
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
            $promos = Promo::query()->active()->with('targets')->get();

            /* Resolve services / products */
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
                        'base_price' => $unitPrice,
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
                        'base_price' => $unitPrice,
                        'unit_price' => $unitPrice,
                        'quantity' => $quantity,
                        'line_total' => $unitPrice * $quantity,
                    ];

                    $product->decrement('stock', $quantity);
                }
            }

            /* Resolve appointments → SaleItems */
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
                        'base_price' => $unitPrice,
                        'unit_price' => $unitPrice,
                        'quantity' => 1,
                        'line_total' => $unitPrice,
                    ];
                }
            }

            /* Apply promos — best promo per line */
            $promoDiscount = 0.0;
            $appliedPromos = [];

            foreach ($resolved as &$line) {
                $model = $line['item_type'] === 'service'
                    ? Service::find($line['item_id'])
                    : Product::find($line['item_id']);

                if (! $model) {
                    continue;
                }

                $bestDiscountPerUnit = 0.0;
                $best = null;

                foreach ($promos as $promo) {
                    $applies = $line['item_type'] === 'service'
                        ? $promo->appliesToService($model->id)
                        : $promo->appliesToProduct($model->id);

                    if (! $applies) {
                        continue;
                    }

                    $d = $promo->discountFor((float) $line['base_price']);
                    if ($d > $bestDiscountPerUnit) {
                        $bestDiscountPerUnit = $d;
                        $best = $promo;
                    }
                }

                $lineDiscount = round($bestDiscountPerUnit * $line['quantity'], 2);

                if ($best && $lineDiscount > 0) {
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
            }
            unset($line);

            $promoDiscount = round($promoDiscount, 2);

            /* Totals */
            $subtotalBeforePromo = 0.0;
            $subtotalAfterPromo = 0.0;
            foreach ($resolved as $line) {
                $subtotalBeforePromo += $line['base_price'] * $line['quantity'];
                $subtotalAfterPromo += $line['line_total'];
            }
            $subtotalBeforePromo = round($subtotalBeforePromo, 2);
            $subtotalAfterPromo = round($subtotalAfterPromo, 2);

            $manualDiscount = (float) ($data['discount'] ?? 0);
            $totalDiscount = round($promoDiscount + $manualDiscount, 2);
            $total = max(0, round($subtotalAfterPromo - $manualDiscount, 2));

            $amountPaid = (float) $data['amount_paid'];
            if ($amountPaid < $total) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'Amount paid is less than the total.',
                ]);
            }
            $changeDue = round($amountPaid - $total, 2);

            /* Sale */
            $sale = Sale::create([
                'reference_no' => Sale::generateReference($businessDate),
                'cashier_id' => Auth::id(),
                'business_date' => $businessDate,
                'subtotal' => $subtotalBeforePromo,
                'discount' => $totalDiscount,
                'promo_discount' => $promoDiscount,
                'total' => $total,
                'amount_paid' => $amountPaid,
                'change_due' => $changeDue,
                'payment_method' => $data['payment_method'],
                'status' => 'completed',
                'notes' => $data['notes'] ?? null,
                'applied_promos' => array_values($appliedPromos) ?: null,
            ]);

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

            /* Mark linked bookings completed */
            if ($bookingsForSale->isNotEmpty()) {
                Booking::query()
                    ->whereIn('id', $bookingsForSale->pluck('id'))
                    ->where('status', BookingStatusEnum::Confirmed->value)
                    ->update(['status' => BookingStatusEnum::Completed->value]);
            }

            /* Increment promo usage */
            if (! empty($appliedPromos)) {
                Promo::whereIn('id', array_keys($appliedPromos))
                    ->increment('used_count');
            }

            /* Cash drawer movements */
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
            'promo_discount' => (float) ($sale->promo_discount ?? 0),
            'applied_promos' => $sale->applied_promos,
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
