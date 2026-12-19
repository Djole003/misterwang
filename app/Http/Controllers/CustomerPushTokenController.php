<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Registracija uređaja kupca za push obaveštenja o porudžbini (prihvaćena / odbijena).
 * - Prijavljeni kupac: samo za svoju porudžbinu; token se vezuje i za nalog (važi i za buduće porudžbine).
 * - Gost: samo za porudžbinu koju je upravo napravio u ovoj sesiji (session last_order_id).
 */
class CustomerPushTokenController extends Controller
{
    public function store(Request $request, Order $order): JsonResponse
    {
        $user = $request->user();

        $allowed = $user
            ? (int) $order->user_id === (int) $user->id
            : (int) session('last_order_id') === (int) $order->id;

        abort_unless($allowed, 403);

        // FCM token: slova, brojevi i : _ - (isto pravilo kao za uređaje admina)
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:255', 'regex:/^[A-Za-z0-9_:\-]+$/'],
        ]);

        $existingCreatedAt = DB::table('customer_push_tokens')
            ->where('token', $validated['token'])
            ->where('order_id', $order->id)
            ->value('created_at');

        DB::table('customer_push_tokens')->updateOrInsert(
            ['token' => $validated['token'], 'order_id' => $order->id],
            [
                'user_id' => $user?->id,
                'updated_at' => now(),
                'created_at' => $existingCreatedAt ?? now(),
            ]
        );

        return response()->json(['status' => 'saved']);
    }
}
