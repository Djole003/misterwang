<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Support\Facades\Auth;

class UserOrderController extends Controller
{
    /** Porudžbine koje još traju (prikazuju se odvojeno od istorije). */
    public const ACTIVE_STATUSES = ['primljena', 'u_pripremi', 'dostavlja_se'];

    /**
     * 📦 Prikaz svih narudžbina za prijavljenog korisnika
     */
    public function index()
    {
        // Samo porudžbine prijavljenog korisnika, sa stavkama, proizvodima i lokalom
        $orders = Order::with(['orderProducts.product', 'restaurant'])
            ->where('user_id', Auth::id())
            ->latest()
            ->get();

        // "Ukupno potrošeno" = samo prihvaćene porudžbine (ista definicija kao promet u adminu: Order::REVENUE_STATUSES)
        $spentOrders = $orders->filter(fn (Order $order) => in_array($order->status, Order::REVENUE_STATUSES, true));

        $stats = [
            'total_orders' => $orders->count(),
            'completed_orders' => $spentOrders->count(),
            'total_spent' => (float) $spentOrders->sum('total_price'),
        ];

        return view('user.orders.index', [
            'orders' => $orders,
            'activeOrders' => $orders->filter(fn (Order $order) => in_array($order->status, self::ACTIVE_STATUSES, true))->values(),
            'historyOrders' => $orders->reject(fn (Order $order) => in_array($order->status, self::ACTIVE_STATUSES, true))->values(),
            'stats' => $stats,
        ]);
    }

    /**
     * 🔁 Ponovi porudžbinu (kopira stavke u korpu)
     */
    public function repeat(Order $order)
    {
        // 🔐 Sigurnost: korisnik može ponoviti samo SVOJU porudžbinu
        // (poređenje kao brojeva – neki drajveri baze vraćaju ID kao string)
        if ((int) $order->user_id !== (int) Auth::id()) {
            abort(403);
        }

        // 🧹 Očisti postojeću korpu
        session()->forget('cart');

        $cart = [];

        // 📋 Prebaci stavke iz porudžbine u korpu (cene se ponovo računaju po današnjem cenovniku)
        foreach ($order->orderProducts as $item) {
            $cart[] = [
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'details' => $item->details ?? [],
            ];
        }

        // 🛒 Upis u session
        session(['cart' => $cart]);

        // Nova stranica za poručivanje sa otvorenom bočnom korpom (#korpa), ne stara stranica /korpa
        return redirect()
            ->to(route('index').'#korpa')
            ->with('success', 'Porudžbina je ponovo dodata u korpu. Proverite stavke i nastavite na plaćanje.');
    }
}
