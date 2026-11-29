<?php

namespace App\Http\Controllers\Notification;

use App\Enum\BookingStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class NotificationController extends Controller
{
    /**
     * Returns notifications for the business-side navbar.
     * Scoped to admin & staff (the route is behind role:admin,staff).
     */
    public function index(Request $request): JsonResponse
    {
        // Pending bookings — the actionable ones
        /** @var Collection<int, Booking> $pendingBookings */
        $pendingBookings = Booking::query()
            ->where('status', BookingStatusEnum::Pending->value)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get()
            ->map(fn (Booking $b) => [
                'id' => $b->id,
                'title' => 'New booking · '.$b->reference_no,
                'subtitle' => $b->full_name.' · '.$b->service_name,
                'meta' => $b->booking_date->format('M j').' · '.$b->time_slot,
                'url' => route('manage.booking.index'),
            ]);

        // Low stock (still has some left, but at/below reorder level)
        /** @var Collection<int, Product> $lowStock */
        $lowStock = Product::query()
            ->lowStock()
            ->orderBy('stock')
            ->limit(5)
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'title' => 'Low stock · '.$p->name,
                'subtitle' => 'SKU: '.$p->sku,
                'meta' => $p->stock.' left (reorder at '.$p->reorder_level.')',
                'url' => route('manage.inventory'),
            ]);

        // Out of stock
        /** @var Collection<int, Product> $outOfStock */
        $outOfStock = Product::query()
            ->outOfStock()
            ->orderBy('name')
            ->limit(5)
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'title' => 'Out of stock · '.$p->name,
                'subtitle' => 'SKU: '.$p->sku,
                'meta' => 'Needs restock',
                'url' => route('manage.inventory'),
            ]);

        // Counts
        $counts = [
            'bookings' => Booking::query()
                ->where('status', BookingStatusEnum::Pending->value)
                ->count(),
            'low_stock' => Product::query()->lowStock()->count(),
            'out_of_stock' => Product::query()->outOfStock()->count(),
        ];

        return response()->json([
            'counts' => $counts,
            'total' => $counts['bookings'] + $counts['low_stock'] + $counts['out_of_stock'],
            'bookings' => $pendingBookings,
            'low_stock' => $lowStock,
            'out_of_stock' => $outOfStock,
        ]);
    }
}
