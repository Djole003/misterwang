<?php

namespace App\Services;

use App\Mail\OrderAcceptedMail;
use App\Mail\OrderRejectedMail;
use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Email obaveštenja kupcu – SAMO za prihvatanje i odbijanje porudžbine.
 *
 * Svaki događaj se šalje najviše jednom: pre slanja se atomično upisuje vreme
 * (accepted_email_sent_at / rejected_email_sent_at). Ako je vreme već upisano, email se ne šalje.
 * Greška pri slanju se samo beleži u log – promena statusa porudžbine se nikad ne poništava.
 */
class OrderNotificationService
{
    public function orderAccepted(Order $order): bool
    {
        return $this->sendOnce($order, 'accepted_email_sent_at', new OrderAcceptedMail($order));
    }

    public function orderRejected(Order $order): bool
    {
        return $this->sendOnce($order, 'rejected_email_sent_at', new OrderRejectedMail($order));
    }

    private function sendOnce(Order $order, string $sentAtColumn, Mailable $mail): bool
    {
        $email = $order->user?->email;

        // Porudžbine gostiju nemaju email adresu (checkout ne traži email)
        if (! $email) {
            Log::info('Email obaveštenje nije poslato – porudžbina nema email kupca', [
                'order_id' => $order->id,
                'event' => $sentAtColumn,
            ]);

            return false;
        }

        // Atomično "zauzimanje" događaja: samo jedan zahtev može da upiše vreme
        $claimed = Order::whereKey($order->id)
            ->whereNull($sentAtColumn)
            ->update([$sentAtColumn => now()]);

        if ($claimed === 0) {
            return false;
        }

        try {
            Mail::to($email)->send($mail->locale('sr'));

            return true;
        } catch (\Throwable $e) {
            Log::error('Slanje email obaveštenja nije uspelo', [
                'order_id' => $order->id,
                'event' => $sentAtColumn,
                'error' => $e->getMessage(),
            ]);

            // Email nije otišao – oznaka se vraća, da bi eventualno ponovno slanje bilo moguće
            Order::whereKey($order->id)->update([$sentAtColumn => null]);

            return false;
        }
    }
}
