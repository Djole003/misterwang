<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Restaurant;
use App\Services\FirebasePushService;
use App\Services\OrderNotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminOrderController extends Controller
{
    /**
     * Status koji upisuje orders:close-old (porudžbina nije prihvaćena 60 min).
     *
     * @var list<string>
     */
    private const CANCELLED_STATUSES = Order::CANCELLED_STATUSES;

    /**
     * ============================
     * BASE QUERY (PROFI FILTRIRANJE)
     * ============================
     */
    private function baseOrderQuery()
    {
        $query = Order::with('orderProducts.product');

        // ADMIN → samo svoj restoran
        if (auth()->user()->role === 'admin') {
            $query->where('restaurant_id', auth()->user()->restaurant_id);
        }

        // EDITOR → vidi sve (bez filtera)
        return $query;
    }

    /**
     * ============================
     * LIVE NARUDŽBINE (KUHINJA)
     * /admin/orders
     * ============================
     */
    public function index()
    {
        $waitingOrders = $this->baseOrderQuery()
            ->where('status', 'primljena')
            ->orderBy('created_at', 'asc')
            ->get();

        $preparingOrders = $this->baseOrderQuery()
            ->where('status', 'u_pripremi')
            ->orderBy('ready_at', 'asc')
            ->get();

        // Dostave na putu – automatski prelaze u "zavrsena" kada istekne vreme dostave (orders:finish)
        $deliveringOrders = $this->baseOrderQuery()
            ->where('status', 'dostavlja_se')
            ->orderBy('ready_at', 'asc')
            ->get();

        return view('admin.orders.index', compact(
            'waitingOrders',
            'preparingOrders',
            'deliveringOrders'
        ));
    }

    /**
     * ============================
     * PREGLED / ISTORIJA
     * /admin/orders/history
     * ============================
     */
    /**
     * Filter po statusu → vrednosti u bazi. Isti nazivi kao u istoriji i na stranici kupca.
     *
     * @var array<string, array{label: string, statuses: list<string>}>
     */
    public const STATUS_FILTERS = [
        'primljena' => ['label' => 'Na čekanju', 'statuses' => ['primljena']],
        'u_pripremi' => ['label' => 'U pripremi', 'statuses' => ['u_pripremi']],
        'dostavlja_se' => ['label' => 'U dostavi', 'statuses' => ['dostavlja_se']],
        'zavrsena' => ['label' => 'Završena', 'statuses' => ['zavrsena']],
        'rejected' => ['label' => 'Odbijena', 'statuses' => ['rejected']],
        'otkazana' => ['label' => 'Otkazana', 'statuses' => self::CANCELLED_STATUSES],
    ];

    /**
     * ============================
     * SVE PORUDŽBINE: PRETRAGA I FILTERI
     * /admin/orders/history
     * ============================
     * Admin uvek vidi samo svoj lokal (baseOrderQuery); filter po lokalu postoji samo za editora.
     */
    public function history(Request $request)
    {
        $isEditor = auth()->user()->role === 'editor';

        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => ['nullable', Rule::in(array_keys(self::STATUS_FILTERS))],
            'type' => 'nullable|in:delivery,takeaway',
            'period' => 'nullable|in:today,yesterday,7days,30days',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'restaurant' => 'nullable|integer',
        ]);

        $query = $this->baseOrderQuery()->with('restaurant');

        $this->applySearch($query, trim((string) ($filters['q'] ?? '')));

        if (! empty($filters['status'])) {
            $query->whereIn('status', self::STATUS_FILTERS[$filters['status']]['statuses']);
        }

        if (! empty($filters['type'])) {
            $query->where('order_type', $filters['type']);
        }

        // Lokal: samo editor bira; adminu se parametar ignoriše (već je ograničen na svoj lokal)
        if ($isEditor && ! empty($filters['restaurant'])) {
            $query->where('restaurant_id', (int) $filters['restaurant']);
        }

        switch ($filters['period'] ?? null) {
            case 'today':
                $query->whereDate('created_at', Carbon::today());
                break;

            case 'yesterday':
                $query->whereDate('created_at', Carbon::yesterday());
                break;

            case '7days':
                $query->where('created_at', '>=', Carbon::now()->subDays(7));
                break;

            case '30days':
                $query->where('created_at', '>=', Carbon::now()->subDays(30));
                break;
        }

        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }

        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        $resultCount = (clone $query)->count();

        // Promet = prihvaćene porudžbine (isto kao dashboard): bez čekanja, odbijenih i otkazanih
        $totalRevenue = (clone $query)
            ->countedInRevenue()
            ->sum('total_price');

        $orders = $query
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        return view('admin.orders.history', [
            'orders' => $orders,
            'totalRevenue' => $totalRevenue,
            'resultCount' => $resultCount,
            'filters' => $filters,
            'statusFilters' => self::STATUS_FILTERS,
            'restaurants' => $isEditor ? Restaurant::orderBy('id')->get() : collect(),
            'isEditor' => $isEditor,
        ]);
    }

    /**
     * Pretraga po broju porudžbine, imenu kupca ili telefonu (podaci kupca su u JSON koloni delivery_info).
     * Izrazi za JSON prave se preko gramatike baze, pa rade i na SQLite (lokalno) i na MySQL (server).
     */
    private function applySearch($query, string $term): void
    {
        if ($term === '') {
            return;
        }

        $grammar = $query->getQuery()->getGrammar();
        $nameColumn = $grammar->wrap('delivery_info->ime');
        $phoneColumn = $grammar->wrap('delivery_info->telefon');

        $orderNumber = ltrim($term, '#');
        $digits = preg_replace('/\D+/', '', $term);
        // % i _ se uklanjaju (džoker znaci u LIKE), da pretraga uvek traži tačan tekst
        $like = '%'.mb_strtolower(str_replace(['%', '_'], '', $term)).'%';

        $query->where(function ($inner) use ($orderNumber, $digits, $like, $nameColumn, $phoneColumn) {
            if (ctype_digit($orderNumber)) {
                $inner->orWhere('id', (int) $orderNumber);
            }

            $inner->orWhereRaw("LOWER({$nameColumn}) LIKE ?", [$like]);

            // Telefon: poređenje samo cifara (06x 123-456 = 06x123456)
            if (strlen($digits) >= 3) {
                $inner->orWhereRaw(
                    "REPLACE(REPLACE(REPLACE(REPLACE({$phoneColumn}, ' ', ''), '-', ''), '/', ''), '+', '') LIKE ?",
                    ['%'.$digits.'%']
                );
            }
        });
    }

    /**
     * ============================
     * DETALJI NARUDŽBINE (MODAL)
     * ============================
     */
    public function show($id)
    {
        $query = Order::with('orderProducts.product');

        // 🔒 ADMIN vidi samo svoj restoran
        if (auth()->user()->role === 'admin') {
            $query->where('restaurant_id', auth()->user()->restaurant_id);
        }

        $order = $query->findOrFail($id);

        // Prikaz je u Blade view-u (escape-ovanje opcija kupca radi Blade)
        return view('admin.orders.details', ['order' => $order]);
    }

    /**
     * ============================
     * PRIHVATANJE NARUDŽBINE
     * ============================
     */
    public function accept(Request $request, Order $order)
    {
        if (
            auth()->user()->role === 'admin' &&
            (int) $order->restaurant_id !== (int) auth()->user()->restaurant_id
        ) {
            abort(403);
        }

        if ($order->status !== 'primljena') {
            return response()->json([
                'error' => 'Narudžbina nije u statusu primljena',
            ], 400);
        }

        $request->validate([
            // Ponuđena vremena u modalu idu do 70 min (ranije je max 60 odbijao izbor "70 min")
            'minutes' => 'required|integer|min:5|max:90',
        ]);

        $minutes = (int) $request->minutes;

        $order->status = 'u_pripremi';
        $order->preparation_time = $minutes;
        $order->ready_at = now()->addMinutes($minutes);
        $order->save();

        // Email kupcu (samo jednom; greška u slanju ne utiče na prihvatanje)
        app(OrderNotificationService::class)->orderAccepted($order);

        // Push kupcu posle odgovora (prihvatanje je moguće samo jednom – iz statusa "primljena")
        $this->pushToCustomerLater($order, 'accepted');

        return response()->json([
            'success' => true,
            'order_id' => $order->id,
            'ready_at' => $order->ready_at->toIso8601String(),
        ]);
    }

    /**
     * ============================
     * ODBIJANJE NARUDŽBINE
     * ============================
     */
    public function reject(Request $request, Order $order)
    {
        // 🔒 Zaštita: admin može odbiti samo svoj restoran
        if (
            auth()->user()->role === 'admin' &&
            (int) $order->restaurant_id !== (int) auth()->user()->restaurant_id
        ) {
            abort(403);
        }

        // Ne može se odbiti ako je već obrađena
        if (! in_array($order->status, ['primljena', 'u_pripremi'])) {
            return back()->with('error', 'Ovu porudžbinu više nije moguće odbiti.');
        }

        $request->validate([
            'reason' => 'required|string',
        ]);

        $reason = $request->reason;

        if ($request->filled('custom_reason')) {
            $reason .= ' - '.$request->custom_reason;
        }

        $order->status = 'rejected';
        $order->rejection_reason = $reason;
        $order->save();

        // Email kupcu (samo jednom; greška u slanju ne utiče na odbijanje)
        app(OrderNotificationService::class)->orderRejected($order);

        // Push kupcu posle odgovora (odbijena porudžbina se više ne može ponovo odbiti)
        $this->pushToCustomerLater($order, 'rejected');

        return back()->with('success', 'Porudžbina je uspešno odbijena.');
    }

    /**
     * ============================
     * SPREMNO DUGME
     * ============================
     */
    public function ready(Request $request, Order $order)
    {
        if (
            auth()->user()->role === 'admin' &&
            (int) $order->restaurant_id !== (int) auth()->user()->restaurant_id
        ) {
            abort(403);
        }

        if ($order->status !== 'u_pripremi') {
            return response()->json([
                'error' => 'Narudžbina nije u pripremi',
            ], 400);
        }

        if ($order->order_type === 'takeaway') {
            $order->status = 'zavrsena';
            $order->save();
        }

        if ($order->order_type === 'delivery') {
            // Vreme dostave koje restoran izabere pri "Spremno za dostavu"; posle njega orders:finish
            // automatski prebacuje porudžbinu u "zavrsena" (radi na serveru, bez otvorenog admin panela)
            $validated = $request->validate([
                'minutes' => 'nullable|integer|min:5|max:120',
            ]);

            $minutes = (int) ($validated['minutes'] ?? config('ordering.default_delivery_minutes', 30));

            $order->status = 'dostavlja_se';
            $order->ready_at = now()->addMinutes($minutes);
            $order->save();

            // Push kupcu "na putu" (samo dostava; "Spremno" je moguće samo jednom – iz statusa "u_pripremi")
            $this->pushToCustomerLater($order, 'on_the_way');
        }

        return response()->json([
            'success' => true,
            'status' => $order->status,
            'finishes_at' => $order->status === 'dostavlja_se' ? $order->ready_at?->toIso8601String() : null,
        ]);
    }

    /**
     * Push kupcu (prihvaćena / na putu / odbijena) – šalje se posle odgovora adminu; neuspeh se samo loguje.
     */
    private function pushToCustomerLater(Order $order, string $event): void
    {
        $orderId = (int) $order->id;

        defer(function () use ($orderId, $event) {
            try {
                $order = Order::find($orderId);

                if (! $order) {
                    return;
                }

                $push = app(FirebasePushService::class);

                match ($event) {
                    'accepted' => $push->notifyCustomerOrderAccepted($order),
                    'on_the_way' => $push->notifyCustomerOrderOnTheWay($order),
                    default => $push->notifyCustomerOrderRejected($order),
                };
            } catch (\Throwable $e) {
                \Log::error('FCM push kupcu nije uspeo', ['order_id' => $orderId, 'error' => $e->getMessage()]);
            }
        });
    }

    /**
     * ============================
     * CRON – ZAVRŠI DOSTAVE
     * ============================
     */
    public function finishOrders()
    {
        $query = Order::where('status', 'dostavlja_se')
            ->whereNotNull('ready_at')
            ->where('ready_at', '<=', now());

        if (auth()->user()->role === 'admin') {
            $query->where('restaurant_id', auth()->user()->restaurant_id);
        }

        $query->update([
            'status' => 'zavrsena',
            'updated_at' => now(),
        ]);
    }
}
