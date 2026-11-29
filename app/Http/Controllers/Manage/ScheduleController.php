<?php

namespace App\Http\Controllers\Manage;

use App\Enum\BookingStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingSchedule;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleController extends Controller
{
    public const TIME_SLOTS = [
        '08:00 AM', '09:00 AM', '10:00 AM', '11:00 AM', '12:00 PM',
        '01:00 PM', '02:00 PM', '03:00 PM', '04:00 PM',
        '05:00 PM', '06:00 PM', '07:00 PM', '08:00 PM',
    ];

    public const DEFAULT_MAX_BOOKINGS = 1;

    public function index(Request $request): Response
    {
        $month = $request->query('month', now()->format('Y-m'));
        $selectedDate = $request->query('date', now()->toDateString());

        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $rows = BookingSchedule::query()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get(['date', 'time_slot', 'is_available', 'max_bookings', 'note']);

        // Count active bookings per date+slot for the visible month
        $activeCounts = Booking::query()
            ->whereBetween('booking_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status', [
                BookingStatusEnum::Pending->value,
                BookingStatusEnum::Confirmed->value,
                BookingStatusEnum::Completed->value,
            ])
            ->selectRaw('DATE(booking_date) as d, time_slot, COUNT(*) as total')
            ->groupBy('d', 'time_slot')
            ->get()
            ->keyBy(fn ($r) => $r->d.'|'.$r->time_slot);

        $dayMap = [];
        foreach ($rows as $row) {
            $dayKey = $row->date->toDateString();
            $key = $dayKey.'|'.$row->time_slot;
            $booked = (int) ($activeCounts[$key]->total ?? 0);

            $dayMap[$dayKey][$row->time_slot] = [
                'is_available' => $row->is_available,
                'max_bookings' => $row->max_bookings,
                'booked' => $booked,
                'remaining' => max(0, $row->max_bookings - $booked),
                'note' => $row->note,
            ];
        }

        $takenPerDay = [];
        foreach ($dayMap as $dayKey => $slots) {
            $takenPerDay[$dayKey] = collect($slots)->filter(function ($s) {
                return $s['is_available'] === false || $s['remaining'] <= 0;
            })->count();
        }

        return Inertia::render('Manage/ManageSchedule', [
            'month' => $month,
            'selectedDate' => $selectedDate,
            'timeSlots' => self::TIME_SLOTS,
            'dayMap' => $dayMap,
            'takenPerDay' => $takenPerDay,
            'defaultMaxBookings' => self::DEFAULT_MAX_BOOKINGS,
        ]);
    }

    public function toggle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time_slot' => ['required', 'string', 'in:'.implode(',', self::TIME_SLOTS)],
            'is_available' => ['required', 'boolean'],
            'max_bookings' => ['nullable', 'integer', 'min:1', 'max:50'],
            'note' => ['nullable', 'string', 'max:100'],
        ]);

        $existing = BookingSchedule::query()
            ->whereDate('date', $data['date'])
            ->where('time_slot', $data['time_slot'])
            ->first();

        BookingSchedule::updateOrCreate(
            ['date' => $data['date'], 'time_slot' => $data['time_slot']],
            [
                'is_available' => $data['is_available'],
                'max_bookings' => $data['max_bookings']
                    ?? $existing?->max_bookings
                    ?? self::DEFAULT_MAX_BOOKINGS,
                'note' => $data['note'] ?? null,
                'updated_by' => $request->user()->id,
            ]
        );

        return back()->with('success', 'Schedule updated.');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'is_available' => ['required', 'boolean'],
            'max_bookings' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $max = $data['max_bookings'] ?? self::DEFAULT_MAX_BOOKINGS;

        DB::transaction(function () use ($data, $max) {
            foreach (self::TIME_SLOTS as $slot) {
                BookingSchedule::updateOrCreate(
                    ['date' => $data['date'], 'time_slot' => $slot],
                    [
                        'is_available' => $data['is_available'],
                        'max_bookings' => $max,
                    ]
                );
            }
        });

        return back()->with('success', 'Day schedule updated.');
    }

    /**
     * Availability map for the customer page. A slot is available when
     * it is not blocked AND there is remaining capacity.
     */
    public static function availabilityMap(string $fromDate, string $toDate): array
    {
        $schedules = BookingSchedule::query()
            ->whereBetween('date', [$fromDate, $toDate])
            ->get(['date', 'time_slot', 'is_available', 'max_bookings'])
            ->groupBy(fn ($r) => $r->date->toDateString());

        // Active bookings per slot within the range
        $bookings = Booking::query()
            ->whereBetween('booking_date', [$fromDate, $toDate])
            ->whereIn('status', [
                BookingStatusEnum::Pending->value,
                BookingStatusEnum::Confirmed->value,
                BookingStatusEnum::Completed->value,
            ])
            ->selectRaw('DATE(booking_date) as d, time_slot, COUNT(*) as total')
            ->groupBy('d', 'time_slot')
            ->get()
            ->keyBy(fn ($r) => $r->d.'|'.$r->time_slot);

        $out = [];
        foreach ($schedules as $dateKey => $rows) {
            foreach ($rows as $row) {
                $key = $dateKey.'|'.$row->time_slot;
                $booked = (int) ($bookings[$key]->total ?? 0);
                $remaining = max(0, $row->max_bookings - $booked);

                $out[$dateKey][$row->time_slot] = $row->is_available && $remaining > 0;
            }
        }

        return $out;
    }

    public static function slotMetaMap(string $fromDate, string $toDate): array
    {
        $schedules = BookingSchedule::query()
            ->whereBetween('date', [$fromDate, $toDate])
            ->get(['date', 'time_slot', 'max_bookings']);

        $bookings = Booking::query()
            ->whereBetween('booking_date', [$fromDate, $toDate])
            ->whereIn('status', [
                BookingStatusEnum::Pending->value,
                BookingStatusEnum::Confirmed->value,
                BookingStatusEnum::Completed->value,
            ])
            ->selectRaw('DATE(booking_date) as d, time_slot, COUNT(*) as total')
            ->groupBy('d', 'time_slot')
            ->get()
            ->keyBy(fn ($r) => $r->d.'|'.$r->time_slot);

        $out = [];
        foreach ($schedules as $row) {
            $key = $row->date->toDateString().'|'.$row->time_slot;
            $booked = (int) ($bookings[$key]->total ?? 0);
            $out[$row->date->toDateString()][$row->time_slot] = [
                'max' => $row->max_bookings,
                'booked' => $booked,
                'remaining' => max(0, $row->max_bookings - $booked),
            ];
        }

        return $out;
    }
}
