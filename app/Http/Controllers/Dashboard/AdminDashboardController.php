<?php

namespace App\Http\Controllers\Dashboard;

use App\Enum\BookingStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Denomination;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Dashboard/AdminDashboard', [
            'userStats' => $this->userStats(),
            'inventoryStats' => $this->inventoryStats(),
            'serviceStats' => $this->serviceStats(),
            'appointmentStats' => $this->appointmentStats(),
            'salesStats' => $this->salesStats(),
            'denominationStats' => $this->denominationStats(),
            'topProducts' => $this->topProducts(),
            'servicesByCategory' => $this->servicesByCategory(),
            'salesTrend' => $this->salesTrend(),
        ]);
    }

    /* ================================================================== */
    /* USERS */
    /* ================================================================== */

    private function userStats(): array
    {
        return [
            'total' => User::count(),
            'active' => User::where('status', 'active')->count(),
            'inactive' => User::where('status', '!=', 'active')->count(),
        ];
    }

    /* ================================================================== */
    /* INVENTORY */
    /* ================================================================== */

    private function inventoryStats(): array
    {
        $products = Product::query()->get();

        return [
            'total_products' => $products->count(),
            'total_value' => (float) $products->sum(fn ($p) => (float) $p->price * (int) $p->stock),
            'low_stock' => Product::query()->lowStock()->count(),
            'out_of_stock' => Product::query()->outOfStock()->count(),
        ];
    }

    /* ================================================================== */
    /* SERVICES */
    /* ================================================================== */

    private function serviceStats(): array
    {
        return [
            'total' => Service::count(),
            'active' => Service::where('status', 'active')->count(),
        ];
    }

    /* ================================================================== */
    /* APPOINTMENTS */
    /* ================================================================== */

    private function appointmentStats(): array
    {
        $counts = Booking::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'total' => (int) $counts->sum(),
            'pending' => (int) ($counts[BookingStatusEnum::Pending->value] ?? 0),
            'confirmed' => (int) ($counts[BookingStatusEnum::Confirmed->value] ?? 0),
            'completed' => (int) ($counts[BookingStatusEnum::Completed->value] ?? 0),
            'cancelled' => (int) ($counts[BookingStatusEnum::Cancelled->value] ?? 0),
        ];
    }

    /* ================================================================== */
    /* SALES */
    /* ================================================================== */

    private function salesStats(): array
    {
        $completed = Sale::query()->where('status', 'completed');

        $sales = (clone $completed)->get();

        $gross = (float) $sales->sum('total');
        $subtotal = (float) $sales->sum('subtotal');
        $promo = (float) $sales->sum('promo_discount');
        $percentage = (float) $sales->sum('percentage_discount');
        $referral = (float) $sales->sum('referral_discount');
        $commission = (float) $sales->sum('commission');

        $todayRevenue = (float) Sale::query()
            ->where('status', 'completed')
            ->whereDate('business_date', today())
            ->sum('total');

        $todayCount = Sale::query()
            ->where('status', 'completed')
            ->whereDate('business_date', today())
            ->count();

        $monthRevenue = (float) Sale::query()
            ->where('status', 'completed')
            ->whereYear('business_date', now()->year)
            ->whereMonth('business_date', now()->month)
            ->sum('total');

        $monthCount = Sale::query()
            ->where('status', 'completed')
            ->whereYear('business_date', now()->year)
            ->whereMonth('business_date', now()->month)
            ->count();

        return [
            'total_count' => $sales->count(),
            'subtotal' => round($subtotal, 2),
            'gross_sales' => round($gross, 2),
            'promo_discount' => round($promo, 2),
            'percentage_discount' => round($percentage, 2),
            'referral_discount' => round($referral, 2),
            'total_discounts' => round($promo + $percentage + $referral, 2),
            'commission' => round($commission, 2),
            'net_sales' => round($gross - $commission, 2),
            'today_revenue' => round($todayRevenue, 2),
            'today_count' => (int) $todayCount,
            'month_revenue' => round($monthRevenue, 2),
            'month_count' => (int) $monthCount,
        ];
    }

    /* ================================================================== */
    /* DENOMINATIONS */
    /* ================================================================== */

    private function denominationStats(): array
    {
        $today = now()->toDateString();

        return [
            'today_cash_in' => (float) Denomination::query()
                ->where('type', 'cash_in')
                ->whereDate('business_date', $today)
                ->sum('amount'),
            'today_cash_out' => (float) Denomination::query()
                ->where('type', 'cash_out')
                ->whereDate('business_date', $today)
                ->sum('amount'),
        ];
    }

    /* ================================================================== */
    /* CHARTS */
    /* ================================================================== */

    private function topProducts(): array
    {
        return Product::query()
            ->orderByDesc(DB::raw('price * stock'))
            ->limit(6)
            ->get()
            ->map(fn (Product $p) => [
                'name' => $p->name,
                'value' => round((float) $p->price * (int) $p->stock, 2),
            ])
            ->all();
    }

    private function servicesByCategory(): array
    {
        return Service::query()
            ->select('category', DB::raw('COUNT(*) as value'))
            ->groupBy('category')
            ->orderByDesc('value')
            ->get()
            ->map(fn ($s) => [
                'label' => $s->category ?: 'Uncategorized',
                'value' => (int) $s->value,
            ])
            ->all();
    }

    private function salesTrend(): array
    {
        $rows = Sale::query()
            ->where('status', 'completed')
            ->whereDate('business_date', '>=', now()->subDays(6)->toDateString())
            ->select('business_date', DB::raw('SUM(total) as revenue'))
            ->groupBy('business_date')
            ->orderBy('business_date')
            ->get()
            ->keyBy(fn ($r) => Carbon::parse($r->business_date)->format('Y-m-d'));

        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $trend[] = [
                'label' => now()->subDays($i)->format('M j'),
                'value' => (float) ($rows[$date]->revenue ?? 0),
            ];
        }

        return $trend;
    }
}
