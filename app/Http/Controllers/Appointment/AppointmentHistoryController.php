<?php

namespace App\Http\Controllers\Appointment;

use App\Enum\BookingStatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Manage\ScheduleController;
use App\Models\Booking;
use App\Models\BookingAction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentHistoryController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        /* ------------------------------------------------------------------ */
        /* Auto-cancel pending bookings whose date has already passed. */
        /* This runs on every history page load — cheap (single UPDATE) and */
        /* ensures the customer can no longer edit/reschedule a past pending */
        /* appointment. */
        /* ------------------------------------------------------------------ */
        $this->autoCancelPastPending($user->id);

        $status = $request->query('status', 'all');
        $from = $request->query('from');
        $to = $request->query('to');
        $search = trim((string) $request->query('q', ''));

        $query = Booking::query()->forCustomer($user->id)->with(['items', 'actions']);

        if ($status !== 'all' && in_array($status, BookingStatusEnum::values(), true)) {
            $query->where('status', $status);
        }
        if ($from) {
            $query->whereDate('booking_date', '>=', $from);
        }
        if ($to) {
            $query->whereDate('booking_date', '<=', $to);
        }
        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('reference_no', 'like', $term)
                    ->orWhere('service_name', 'like', $term)
                    ->orWhere('service_category', 'like', $term)
                    ->orWhereHas('items', function ($iq) use ($term) {
                        $iq->where('service_name', 'like', $term);
                    });
            });
        }

        $bookings = $query
            ->orderByDesc('booking_date')
            ->orderByDesc('time_slot')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Booking $b) => [
                'id' => $b->id,
                'reference_no' => $b->reference_no,
                'service_name' => $b->service_name,
                'service_category' => $b->service_category,
                'service_price' => (float) $b->service_price,
                'service_duration' => $b->service_duration,
                'booking_date' => $b->booking_date->format('Y-m-d'),
                'time_slot' => $b->time_slot,
                'status' => $b->status->value,
                'status_label' => $b->status->label(),
                'status_color' => $b->status->color(),
                'notes' => $b->notes,
                'created_at' => $b->created_at?->format('Y-m-d'),
                'is_editable' => $b->isEditable(),
                'is_cancellable' => $b->isCancellable(),
                'is_reschedulable' => $b->isReschedulable(),
                'items' => $b->items->map(fn ($i) => [
                    'id' => $i->id,
                    'service_id' => $i->service_id,
                    'service_name' => $i->service_name,
                    'service_category' => $i->service_category,
                    'service_price' => (float) $i->service_price,
                    'service_duration' => $i->service_duration,
                ])->values(),
                'actions' => $b->actions->map(fn ($a) => [
                    'id' => $a->id,
                    'action' => $a->action,
                    'reason' => $a->reason,
                    'notes' => $a->notes,
                    'meta' => $a->meta,
                    'created_at' => $a->created_at?->format('Y-m-d H:i'),
                ])->values(),
            ]);

        $statsBase = Booking::query()->forCustomer($user->id);
        if ($from) {
            $statsBase->whereDate('booking_date', '>=', $from);
        }
        if ($to) {
            $statsBase->whereDate('booking_date', '<=', $to);
        }

        $counts = (clone $statsBase)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $stats = [
            'total' => (clone $statsBase)->count(),
            'pending' => (int) ($counts[BookingStatusEnum::Pending->value] ?? 0),
            'confirmed' => (int) ($counts[BookingStatusEnum::Confirmed->value] ?? 0),
            'completed' => (int) ($counts[BookingStatusEnum::Completed->value] ?? 0),
            'cancelled' => (int) ($counts[BookingStatusEnum::Cancelled->value] ?? 0),
        ];

        $availFrom = now()->toDateString();
        $availTo = now()->addDays(60)->toDateString();

        return Inertia::render('Website/AppointmentHistoryWeb', [
            'bookings' => $bookings,
            'stats' => $stats,
            'filters' => [
                'status' => $status,
                'from' => $from,
                'to' => $to,
                'q' => $search,
            ],
            'statusOptions' => collect(BookingStatusEnum::cases())->map(fn ($c) => [
                'value' => $c->value,
                'label' => $c->label(),
            ]),
            'timeSlots' => ScheduleController::TIME_SLOTS,
            'availability' => ScheduleController::availabilityMap($availFrom, $availTo),
        ]);
    }

    /**
     * Cancel every pending booking for this customer whose date has
     * already passed, and write a BookingAction row for each.
     */
    private function autoCancelPastPending(string $customerId): void
    {
        $today = now()->toDateString();

        $stale = Booking::query()
            ->forCustomer($customerId)
            ->where('status', BookingStatusEnum::Pending->value)
            ->whereDate('booking_date', '<', $today)
            ->get();

        if ($stale->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($stale) {
            foreach ($stale as $booking) {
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
            }
        });
    }
}
