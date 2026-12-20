<?php

namespace App\Http\Controllers\Appointment;

use App\Enum\BookingStatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Manage\ScheduleController;
use App\Http\Requests\Website\CancelBookingRequest;
use App\Http\Requests\Website\RescheduleBookingRequest;
use App\Http\Requests\Website\StoreBookingRequest;
use App\Models\Booking;
use App\Models\BookingAction;
use App\Models\BookingItem;
use App\Models\BookingSchedule;
use App\Models\Promo;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function index(Request $request): Response
    {
        $from = now()->toDateString();
        $to = now()->addDays(60)->toDateString();

        $services = Service::query()
            ->orderByDesc('status')
            ->orderBy('category')
            ->orderBy('name')
            ->get(['id', 'name', 'category', 'price', 'duration_minutes', 'description', 'status'])
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'category' => $s->category,
                'price' => (float) $s->price,
                'duration' => $s->duration_minutes,
                'description' => $s->description,
                'is_active' => $s->status === 'active',
            ]);

        $categories = collect(['all'])
            ->merge($services->pluck('category')->unique()->values())
            ->map(fn ($c) => [
                'key' => $c,
                'label' => $c === 'all' ? 'All' : $c,
            ])
            ->values();

        $user = $request->user();
        $defaults = ['full_name' => '', 'phone' => '', 'email' => ''];

        if ($user) {
            $profile = $user->profile;
            $parts = array_filter([
                $profile?->firstname,
                $profile?->middlename,
                $profile?->lastname,
                $profile?->suffix,
            ]);
            $defaults = [
                'full_name' => trim(implode(' ', $parts)),
                'phone' => $profile?->contact ?? '',
                'email' => $user->email,
            ];
        }

        // If the user came from "Edit booking", pre-fill the selection.
        $editing = null;
        if ($request->filled('edit')) {
            $booking = Booking::with('items')
                ->forCustomer($user?->id ?? '')
                ->find($request->input('edit'));

            if ($booking && $booking->isEditable() && $booking->isAutoCancellable()) {
                DB::transaction(function () use ($booking) {
                    $booking->update(['status' => BookingStatusEnum::Cancelled->value]);

                    BookingAction::create([
                        'booking_id' => $booking->id,
                        'user_id' => $booking->customer_id,
                        'action' => 'cancelled',
                        'reason' => 'Auto-cancelled — appointment date passed',
                        'notes' => null,
                        'meta' => [
                            'old_status' => BookingStatusEnum::Pending->value,
                            'new_status' => BookingStatusEnum::Cancelled->value,
                            'booking_date' => $booking->booking_date->format('Y-m-d'),
                            'time_slot' => $booking->time_slot,
                            'auto' => true,
                        ],
                    ]);
                });

                $booking = null;
            }

            if ($booking && $booking->isEditable()) {
                $editing = [
                    'id' => $booking->id,
                    'reference_no' => $booking->reference_no,
                    'service_ids' => $booking->items->pluck('service_id')->values(),
                    'booking_date' => $booking->booking_date->format('Y-m-d'),
                    'time_slot' => $booking->time_slot,
                    'notes' => $booking->notes,
                    'full_name' => $booking->full_name,
                    'phone' => $booking->phone,
                    'email' => $booking->email,
                ];
            }
        }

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

        // Attach discounted price to each service
        $servicesWithDiscount = $services->map(function ($s) use ($promos) {
            $service = Service::find($s['id']);
            $bestDiscount = 0;
            $bestPromo = null;

            foreach ($promos as $promo) {
                if (! $promo->appliesToService($service->id)) {
                    continue;
                }
                $discount = $promo->discountFor((float) $service->price);
                if ($discount > $bestDiscount) {
                    $bestDiscount = $discount;
                    $bestPromo = $promo;
                }
            }

            $s['discounted_price'] = round((float) $service->price - $bestDiscount, 2);
            $s['discount_amount'] = $bestDiscount;
            $s['promo_code'] = $bestPromo?->code;
            $s['promo_title'] = $bestPromo?->title;

            return $s;
        });

        return Inertia::render('Website/AppointmentWeb', [
            'services' => $servicesWithDiscount,
            'categories' => $categories,
            'promos' => $promoPayload,
            'timeSlots' => ScheduleController::TIME_SLOTS,
            'availability' => ScheduleController::availabilityMap($from, $to),
            'isAuthenticated' => $user !== null,
            'slotMeta' => ScheduleController::slotMetaMap($from, $to),
            'defaults' => $defaults,
            'editing' => $editing,
        ]);
    }

    public function store(StoreBookingRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $services = Service::active()
            ->whereIn('id', $data['service_ids'])
            ->get()
            ->keyBy('id');

        if ($services->count() !== count($data['service_ids'])) {
            return back()
                ->withErrors(['service_ids' => 'One of the selected services is no longer available.'])
                ->withInput();
        }

        if ($this->isPastSlot($data['booking_date'], $data['time_slot'])) {
            return back()
                ->withErrors(['time_slot' => 'That time slot has already passed. Please choose another.'])
                ->withInput();
        }

        try {
            $booking = DB::transaction(function () use ($user, $services, $data) {
                $schedule = BookingSchedule::query()
                    ->whereDate('date', $data['booking_date'])
                    ->where('time_slot', $data['time_slot'])
                    ->lockForUpdate()
                    ->first();

                $max = $schedule?->max_bookings ?? ScheduleController::DEFAULT_MAX_BOOKINGS;
                $blocked = $schedule && ! $schedule->is_available;

                $activeCount = Booking::query()
                    ->whereDate('booking_date', $data['booking_date'])
                    ->where('time_slot', $data['time_slot'])
                    ->whereIn('status', [
                        BookingStatusEnum::Pending->value,
                        BookingStatusEnum::Confirmed->value,
                        BookingStatusEnum::Completed->value,
                    ])
                    ->count();

                if ($blocked) {
                    throw new \RuntimeException('This time slot is not available.');
                }
                if ($activeCount >= $max) {
                    throw new \RuntimeException('This time slot is fully booked.');
                }

                // Prevent exact duplicate: same customer, same date+slot,
                // overlapping services.
                $existingIds = BookingItem::query()
                    ->whereHas('booking', function ($q) use ($user, $data) {
                        $q->where('customer_id', $user->id)
                            ->whereDate('booking_date', $data['booking_date'])
                            ->where('time_slot', $data['time_slot'])
                            ->whereIn('status', [
                                BookingStatusEnum::Pending->value,
                                BookingStatusEnum::Confirmed->value,
                            ]);
                    })
                    ->whereIn('service_id', $services->keys())
                    ->pluck('service_id')
                    ->all();

                if (! empty($existingIds)) {
                    throw new \RuntimeException('You already have an active booking for one of these services at this date and time.');
                }

                $first = $services->first();

                $booking = Booking::create([
                    'reference_no' => Booking::generateReference($data['booking_date']),
                    'customer_id' => $user->id,
                    'service_id' => $first->id,
                    'service_name' => '',
                    'service_category' => null,
                    'service_price' => 0,
                    'service_duration' => 0,
                    'full_name' => $data['full_name'],
                    'phone' => $data['phone'],
                    'email' => $data['email'] ?? null,
                    'booking_date' => $data['booking_date'],
                    'time_slot' => $data['time_slot'],
                    'notes' => $data['notes'] ?? null,
                    'status' => BookingStatusEnum::Pending,
                ]);

                foreach ($services as $service) {
                    BookingItem::create([
                        'booking_id' => $booking->id,
                        'service_id' => $service->id,
                        'service_name' => $service->name,
                        'service_category' => $service->category,
                        'service_price' => $service->price,
                        'service_duration' => $service->duration_minutes,
                    ]);
                }

                $booking->syncTotals();

                BookingSchedule::updateOrCreate(
                    ['date' => $data['booking_date'], 'time_slot' => $data['time_slot']],
                    [
                        'is_available' => true,
                        'max_bookings' => $max,
                        'updated_by' => $user->id,
                    ]
                );

                return $booking;
            });
        } catch (\RuntimeException $e) {
            return back()
                ->withErrors(['time_slot' => $e->getMessage()])
                ->withInput();
        } catch (UniqueConstraintViolationException|QueryException $e) {
            report($e);

            return back()
                ->withErrors(['time_slot' => 'That time slot was just booked. Please choose another.'])
                ->withInput();
        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withErrors(['time_slot' => 'Something went wrong while booking. Please try again.'])
                ->withInput();
        }

        return redirect()
            ->route('appointment.web.index')
            ->with('success', "Your appointment is booked! Reference: {$booking->reference_no}");
    }

    /**
     * Edit a pending booking: update services, date, slot, notes.
     * Only allowed while status = pending.
     */
    public function update(StoreBookingRequest $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();

        if ($booking->customer_id !== $user->id) {
            abort(403);
        }

        if ($booking->isAutoCancellable()) {
            DB::transaction(function () use ($booking) {
                $booking->update(['status' => BookingStatusEnum::Cancelled->value]);

                BookingAction::create([
                    'booking_id' => $booking->id,
                    'user_id' => $booking->customer_id,
                    'action' => 'cancelled',
                    'reason' => 'Auto-cancelled — appointment date passed',
                    'notes' => null,
                    'meta' => [
                        'old_status' => BookingStatusEnum::Pending->value,
                        'new_status' => BookingStatusEnum::Cancelled->value,
                        'booking_date' => $booking->booking_date->format('Y-m-d'),
                        'time_slot' => $booking->time_slot,
                        'auto' => true,
                    ],
                ]);
            });

            return back()->withErrors([
                'service_ids' => 'This appointment date has passed and has been auto-cancelled.',
            ]);
        }

        if (! $booking->isEditable()) {
            return back()->withErrors([
                'service_ids' => 'This booking can no longer be edited because it is '.
                    strtolower($booking->status->label()).'.',
            ]);
        }

        $data = $request->validated();

        $services = Service::active()
            ->whereIn('id', $data['service_ids'])
            ->get()
            ->keyBy('id');

        if ($services->count() !== count($data['service_ids'])) {
            return back()
                ->withErrors(['service_ids' => 'One of the selected services is no longer available.'])
                ->withInput();
        }

        if ($this->isPastSlot($data['booking_date'], $data['time_slot'])) {
            return back()
                ->withErrors(['time_slot' => 'That time slot has already passed. Please choose another.'])
                ->withInput();
        }

        try {
            DB::transaction(function () use ($booking, $services, $data) {
                // Keep original schedule locked during edit
                BookingSchedule::query()
                    ->whereDate('date', $data['booking_date'])
                    ->where('time_slot', $data['time_slot'])
                    ->lockForUpdate()
                    ->first();

                // Remove items no longer selected
                $booking->items()
                    ->whereNotIn('service_id', $services->keys())
                    ->delete();

                // Add new items
                $existingIds = $booking->items()->pluck('service_id')->all();
                foreach ($services as $service) {
                    if (in_array($service->id, $existingIds, true)) {
                        continue;
                    }
                    BookingItem::create([
                        'booking_id' => $booking->id,
                        'service_id' => $service->id,
                        'service_name' => $service->name,
                        'service_category' => $service->category,
                        'service_price' => $service->price,
                        'service_duration' => $service->duration_minutes,
                    ]);
                }

                // Update summary fields
                $booking->fill([
                    'full_name' => $data['full_name'],
                    'phone' => $data['phone'],
                    'email' => $data['email'] ?? null,
                    'booking_date' => $data['booking_date'],
                    'time_slot' => $data['time_slot'],
                    'notes' => $data['notes'] ?? null,
                ])->save();

                $booking->syncTotals();
            });
        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withErrors(['time_slot' => 'Something went wrong while updating. Please try again.'])
                ->withInput();
        }

        return redirect()
            ->route('appointment.history.index')
            ->with('success', 'That appointment date has passed and has been auto-cancelled.');
    }

    private function isPastSlot(string $date, string $slot): bool
    {
        try {
            $slotTime = Carbon::createFromFormat(
                'Y-m-d h:i A',
                trim($date.' '.$slot),
                config('app.timezone'),
            );
        } catch (\Throwable $e) {
            return false;
        }

        return $slotTime->isPast();
    }

    public function cancel(CancelBookingRequest $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();

        if ($booking->customer_id !== $user->id) {
            abort(403);
        }

        if (! $booking->isCancellable()) {
            return back()->withErrors([
                'reason' => 'This booking can no longer be cancelled because it is '.
                    strtolower($booking->status->label()).'.',
            ]);
        }

        $data = $request->validated();

        try {
            DB::transaction(function () use ($booking, $user, $data) {
                // Re-check inside the transaction with a lock to avoid races
                $fresh = Booking::query()->whereKey($booking->id)->lockForUpdate()->first();

                if (! $fresh || ! $fresh->isCancellable()) {
                    throw new \RuntimeException('This booking can no longer be cancelled.');
                }

                $oldStatus = $fresh->status->value;

                $fresh->update(['status' => BookingStatusEnum::Cancelled->value]);

                BookingAction::create([
                    'booking_id' => $fresh->id,
                    'user_id' => $user->id,
                    'action' => 'cancelled',
                    'reason' => $data['reason'],
                    'notes' => $data['notes'] ?? null,
                    'meta' => [
                        'old_status' => $oldStatus,
                        'new_status' => BookingStatusEnum::Cancelled->value,
                        'booking_date' => $fresh->booking_date->format('Y-m-d'),
                        'time_slot' => $fresh->time_slot,
                    ],
                ]);
            });
        } catch (\RuntimeException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['reason' => 'Something went wrong while cancelling. Please try again.']);
        }

        return redirect()
            ->route('appointment.history.index')
            ->with('success', "Booking {$booking->reference_no} has been cancelled.");
    }

    public function reschedule(RescheduleBookingRequest $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();

        if ($booking->customer_id !== $user->id) {
            abort(403);
        }

        if (! $booking->isReschedulable()) {
            return back()->withErrors([
                'booking_date' => $booking->isCancellable()
                    ? 'This appointment date has already passed and can no longer be rescheduled.'
                    : 'This booking can no longer be rescheduled because it is '.
                        strtolower($booking->status->label()).'.',
            ]);
        }

        $data = $request->validated();

        // No-op check
        if (
            $booking->booking_date->format('Y-m-d') === $data['booking_date'] &&
            $booking->time_slot === $data['time_slot']
        ) {
            return back()->withErrors([
                'booking_date' => 'You picked the same date and time. Please choose a different slot.',
            ]);
        }

        if ($this->isPastSlot($data['booking_date'], $data['time_slot'])) {
            return back()
                ->withErrors(['time_slot' => 'That time slot has already passed. Please choose another.'])
                ->withInput();
        }

        try {
            DB::transaction(function () use ($booking, $user, $data) {
                // Lock the booking to prevent concurrent reschedules
                $fresh = Booking::query()->whereKey($booking->id)->lockForUpdate()->first();

                if (! $fresh || ! $fresh->isReschedulable()) {
                    throw new \RuntimeException('This booking can no longer be rescheduled.');
                }

                // Lock the target schedule row for capacity check
                $schedule = BookingSchedule::query()
                    ->whereDate('date', $data['booking_date'])
                    ->where('time_slot', $data['time_slot'])
                    ->lockForUpdate()
                    ->first();

                $max = $schedule?->max_bookings ?? ScheduleController::DEFAULT_MAX_BOOKINGS;
                $blocked = $schedule && ! $schedule->is_available;

                if ($blocked) {
                    throw new \RuntimeException('That time slot is not available.');
                }

                $activeCount = Booking::query()
                    ->whereDate('booking_date', $data['booking_date'])
                    ->where('time_slot', $data['time_slot'])
                    ->whereIn('status', [
                        BookingStatusEnum::Pending->value,
                        BookingStatusEnum::Confirmed->value,
                        BookingStatusEnum::Completed->value,
                    ])
                    ->whereKeyNot($fresh->id)
                    ->count();

                if ($activeCount >= $max) {
                    throw new \RuntimeException('That time slot is fully booked. Please choose another.');
                }

                // Prevent overlapping services on the same slot for this customer
                $overlap = BookingItem::query()
                    ->whereHas('booking', function ($q) use ($user, $fresh, $data) {
                        $q->where('customer_id', $user->id)
                            ->whereKeyNot($fresh->id)
                            ->whereDate('booking_date', $data['booking_date'])
                            ->where('time_slot', $data['time_slot'])
                            ->whereIn('status', [
                                BookingStatusEnum::Pending->value,
                                BookingStatusEnum::Confirmed->value,
                            ]);
                    })
                    ->whereIn('service_id', $fresh->items()->pluck('service_id'))
                    ->exists();

                if ($overlap) {
                    throw new \RuntimeException(
                        'You already have an active booking for one of these services at that date and time.'
                    );
                }

                $oldDate = $fresh->booking_date->format('Y-m-d');
                $oldSlot = $fresh->time_slot;

                $fresh->fill([
                    'booking_date' => $data['booking_date'],
                    'time_slot' => $data['time_slot'],
                ])->save();

                BookingAction::create([
                    'booking_id' => $fresh->id,
                    'user_id' => $user->id,
                    'action' => 'rescheduled',
                    'reason' => $data['reason'],
                    'notes' => $data['notes'] ?? null,
                    'meta' => [
                        'old_date' => $oldDate,
                        'old_slot' => $oldSlot,
                        'new_date' => $data['booking_date'],
                        'new_slot' => $data['time_slot'],
                    ],
                ]);
            });
        } catch (\RuntimeException $e) {
            return back()
                ->withErrors(['time_slot' => $e->getMessage()])
                ->withInput();
        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withErrors(['time_slot' => 'Something went wrong while rescheduling. Please try again.'])
                ->withInput();
        }

        return redirect()
            ->route('appointment.history.index')
            ->with('success', "Booking {$booking->reference_no} has been rescheduled.");
    }
}
