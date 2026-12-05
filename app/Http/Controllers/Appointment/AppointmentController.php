<?php

namespace App\Http\Controllers\Appointment;

use App\Enum\BookingStatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Manage\ScheduleController;
use App\Http\Requests\Website\StoreBookingRequest;
use App\Models\Booking;
use App\Models\BookingSchedule;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function index(): Response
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

        $user = auth()->user();
        $defaults = [
            'full_name' => '',
            'phone' => '',
            'email' => '',
        ];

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

        return Inertia::render('Website/AppointmentWeb', [
            'services' => $services,
            'categories' => $categories,
            'timeSlots' => ScheduleController::TIME_SLOTS,
            'availability' => ScheduleController::availabilityMap($from, $to),
            'isAuthenticated' => $user !== null,
            'slotMeta' => ScheduleController::slotMetaMap($from, $to),
            'defaults' => $defaults,
        ]);
    }

    public function store(StoreBookingRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $service = Service::active()->find($data['service_id']);
        if (! $service) {
            return back()
                ->withErrors(['service_id' => 'The selected service is no longer available.'])
                ->withInput();
        }

        // Server-side guard: reject past date+time
        if ($this->isPastSlot($data['booking_date'], $data['time_slot'])) {
            return back()
                ->withErrors(['time_slot' => 'That time slot has already passed. Please choose another.'])
                ->withInput();
        }

        /* ------------------------------------------------------------------ */
        /* No duplicate: same customer + service + date + time */
        /* ------------------------------------------------------------------ */
        // The customer may book the same service on the same day at a
        // DIFFERENT time, or book different services at the same time.
        // Only the exact (service, date, time) triple is disallowed when
        // the existing booking is still active (pending or confirmed).
        $duplicate = Booking::query()
            ->where('customer_id', $user->id)
            ->where('service_id', $service->id)
            ->whereDate('booking_date', $data['booking_date'])
            ->where('time_slot', $data['time_slot'])
            ->whereIn('status', [
                BookingStatusEnum::Pending->value,
                BookingStatusEnum::Confirmed->value,
            ])
            ->exists();

        if ($duplicate) {
            return back()
                ->withErrors([
                    'service_id' => 'You already have an active booking for this service at this date and time.',
                ])
                ->withInput();
        }

        try {
            $booking = DB::transaction(function () use ($user, $service, $data) {
                // Lock the schedule row so concurrent requests can't both
                // pass the capacity check.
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

                $booking = Booking::create([
                    'reference_no' => Booking::generateReference($data['booking_date']),
                    'customer_id' => $user->id,
                    'service_id' => $service->id,
                    'service_name' => $service->name,
                    'service_category' => $service->category,
                    'service_price' => $service->price,
                    'service_duration' => $service->duration_minutes,
                    'full_name' => $data['full_name'],
                    'phone' => $data['phone'],
                    'email' => $data['email'] ?? null,
                    'booking_date' => $data['booking_date'],
                    'time_slot' => $data['time_slot'],
                    'notes' => $data['notes'] ?? null,
                    'status' => BookingStatusEnum::Pending,
                ]);

                // Ensure the schedule row exists so the cap is persisted.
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
}
