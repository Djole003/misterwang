<?php

namespace App\Console\Commands;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CloseOldOrders extends Command
{
    /**
     * Naziv komande
     */
    protected $signature = 'orders:close-old';

    /**
     * Opis
     */
    protected $description = 'Automatski zatvara stare porudžbine';

    public function handle()
    {
        // Zaštita starih porudžbina: otkazuju se samo porudžbine nastale od podešenog trenutka
        // (config/ordering.php → auto_cancel_orders_from, .env ORDERS_AUTO_CANCEL_FROM).
        // Dok trenutak nije podešen, komanda ne menja ništa.
        $cancelFrom = config('ordering.auto_cancel_orders_from');

        if (blank($cancelFrom)) {
            $this->info('Automatsko otkazivanje nije uključeno (ORDERS_AUTO_CANCEL_FROM nije podešen).');

            return 0;
        }

        $limitTime = Carbon::now()->subMinutes(60);

        // Aplikacija upisuje 'primljena' (malim slovima). Ranije poređenje sa 'Primljena' je radilo samo
        // na MySQL-u (poređenje bez razlike u veličini slova), a na SQLite-u nije nalazilo ništa.
        $orders = Order::whereIn('status', ['primljena', 'Primljena'])
            ->where('created_at', '>=', Carbon::parse($cancelFrom))
            ->where('created_at', '<=', $limitTime)
            ->get();

        foreach ($orders as $order) {
            $order->status = 'Otkazana';
            $order->save();
        }

        $this->info('Zatvoreno porudžbina: '.$orders->count());

        return 0;
    }
}
