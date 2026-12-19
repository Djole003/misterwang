<?php

namespace App\Services;

use App\Models\Order;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Statistika jednog lokala za admin dashboard. Sve se računa iz stvarnih porudžbina tog lokala.
 * Promet i prosek računaju samo prihvaćene porudžbine (Order::REVENUE_STATUSES) – isto kao istorija porudžbina.
 */
class RestaurantStatsService
{
    /**
     * @return array{
     *     today_revenue: float,
     *     today_orders: int,
     *     today_realized_orders: int,
     *     average_order_value: float,
     *     pending: int,
     *     preparing: int,
     *     delivering: int,
     *     rejected_today: int
     * }
     */
    public function summary(int $restaurantId, ?CarbonInterface $now = null): array
    {
        $now = $now ? Carbon::instance($now) : Carbon::now();
        $today = $this->forRestaurant($restaurantId)->whereDate('created_at', $now->toDateString());

        $realizedToday = (clone $today)->countedInRevenue();
        $revenue = (float) (clone $realizedToday)->sum('total_price');
        $realizedCount = (clone $realizedToday)->count();

        return [
            'today_revenue' => $revenue,
            'today_orders' => (clone $today)->count(),
            'today_realized_orders' => $realizedCount,
            'average_order_value' => $realizedCount > 0 ? round($revenue / $realizedCount) : 0.0,
            'pending' => $this->forRestaurant($restaurantId)->where('status', 'primljena')->count(),
            'preparing' => $this->forRestaurant($restaurantId)->where('status', 'u_pripremi')->count(),
            'delivering' => $this->forRestaurant($restaurantId)->where('status', 'dostavlja_se')->count(),
            'rejected_today' => (clone $today)->where('status', 'rejected')->count(),
        ];
    }

    /**
     * Promet po danima (poslednjih N dana, uključujući danas). Dani bez porudžbina imaju 0.
     *
     * @return Collection<int, array{date: string, label: string, revenue: float, orders: int}>
     */
    public function revenueByDay(int $restaurantId, int $days = 14, ?CarbonInterface $now = null): Collection
    {
        $now = $now ? Carbon::instance($now) : Carbon::now();

        return $this->revenueByDayBetween($restaurantId, $now->copy()->subDays($days - 1), $now);
    }

    /**
     * Promet po danima za period od–do (oba dana uključena). Dani bez porudžbina imaju 0.
     * Bez lokala (null) računa sve lokale zajedno – koristi samo editor.
     *
     * @return Collection<int, array{date: string, label: string, revenue: float, orders: int}>
     */
    public function revenueByDayBetween(?int $restaurantId, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $from = Carbon::instance($from)->startOfDay();
        $to = Carbon::instance($to)->endOfDay();

        $rows = $this->forRestaurant($restaurantId)
            ->countedInRevenue()
            ->whereBetween('created_at', [$from, $to])
            ->get(['created_at', 'total_price'])
            ->groupBy(fn (Order $order) => Carbon::parse($order->created_at)->toDateString());

        $days = (int) $from->diffInDays($to->copy()->startOfDay()) + 1;

        return collect(range(0, $days - 1))->map(function (int $offset) use ($from, $rows) {
            $date = $from->copy()->addDays($offset);
            $dayOrders = $rows->get($date->toDateString(), collect());

            return [
                'date' => $date->toDateString(),
                'label' => $date->format('d.m.'),
                'revenue' => (float) $dayOrders->sum('total_price'),
                'orders' => $dayOrders->count(),
            ];
        });
    }

    /**
     * Najprodavaniji proizvodi (po količini) u realizovanim porudžbinama za poslednjih N dana.
     *
     * @return Collection<int, object{name: string, quantity: int, revenue: float}>
     */
    public function topProducts(int $restaurantId, int $days = 30, int $limit = 5, ?CarbonInterface $now = null): Collection
    {
        $now = $now ? Carbon::instance($now) : Carbon::now();

        return $this->topProductsBetween($restaurantId, $now->copy()->subDays($days)->startOfDay(), null, $limit);
    }

    /**
     * Najprodavaniji proizvodi (po količini) u prihvaćenim porudžbinama za period.
     * Iznos je iz sačuvanih cena stavki (order_product.line_total), ne iz trenutnog cenovnika.
     *
     * @return Collection<int, object{name: string, quantity: int, revenue: float}>
     */
    public function topProductsBetween(?int $restaurantId, CarbonInterface $from, ?CarbonInterface $to = null, int $limit = 10): Collection
    {
        return DB::table('order_product')
            ->join('orders', 'orders.id', '=', 'order_product.order_id')
            ->join('products', 'products.id', '=', 'order_product.product_id')
            ->when($restaurantId !== null, fn ($query) => $query->where('orders.restaurant_id', $restaurantId))
            ->whereIn('orders.status', Order::REVENUE_STATUSES)
            ->where('orders.created_at', '>=', $from)
            ->when($to !== null, fn ($query) => $query->where('orders.created_at', '<=', Carbon::instance($to)->endOfDay()))
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('quantity')
            ->orderBy('products.name')
            ->limit($limit)
            ->get([
                'products.name as name',
                DB::raw('SUM(order_product.quantity) as quantity'),
                DB::raw('COALESCE(SUM(order_product.line_total), 0) as revenue'),
            ])
            ->map(fn ($row) => (object) [
                'name' => (string) $row->name,
                'quantity' => (int) $row->quantity,
                'revenue' => (float) $row->revenue,
            ]);
    }

    /**
     * Izveštaj za period od–do (oba dana uključena).
     * Promet, broj i prosek računaju samo prihvaćene porudžbine (Order::REVENUE_STATUSES).
     *
     * @return array{
     *     revenue: float,
     *     accepted_orders: int,
     *     average_order_value: float,
     *     rejected_orders: int,
     *     cancelled_orders: int,
     *     total_orders: int,
     *     by_day: Collection<int, array{date: string, label: string, revenue: float, orders: int}>,
     *     top_products: Collection<int, object{name: string, quantity: int, revenue: float}>
     * }
     */
    public function report(?int $restaurantId, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = Carbon::instance($from)->startOfDay();
        $to = Carbon::instance($to)->endOfDay();

        $inPeriod = $this->forRestaurant($restaurantId)->whereBetween('created_at', [$from, $to]);
        $accepted = (clone $inPeriod)->countedInRevenue();

        $revenue = (float) (clone $accepted)->sum('total_price');
        $acceptedCount = (clone $accepted)->count();

        return [
            'revenue' => $revenue,
            'accepted_orders' => $acceptedCount,
            'average_order_value' => $acceptedCount > 0 ? round($revenue / $acceptedCount) : 0.0,
            'rejected_orders' => (clone $inPeriod)->whereIn('status', Order::REJECTED_STATUSES)->count(),
            'cancelled_orders' => (clone $inPeriod)->whereIn('status', Order::CANCELLED_STATUSES)->count(),
            'total_orders' => (clone $inPeriod)->count(),
            'by_day' => $this->revenueByDayBetween($restaurantId, $from, $to),
            'top_products' => $this->topProductsBetween($restaurantId, $from, $to),
        ];
    }

    /**
     * Porudžbine koje čekaju prihvatanje (najstarije prve – njih treba prve obraditi).
     *
     * @return Collection<int, Order>
     */
    public function pendingOrders(int $restaurantId, int $limit = 10): Collection
    {
        return $this->forRestaurant($restaurantId)
            ->with('orderProducts.product')
            ->where('status', 'primljena')
            ->oldest()
            ->limit($limit)
            ->get();
    }

    /**
     * @return Collection<int, Order>
     */
    public function recentOrders(int $restaurantId, int $limit = 8): Collection
    {
        return $this->forRestaurant($restaurantId)->latest()->limit($limit)->get();
    }

    private function forRestaurant(?int $restaurantId)
    {
        return Order::query()->when($restaurantId !== null, fn ($query) => $query->where('restaurant_id', $restaurantId));
    }
}
