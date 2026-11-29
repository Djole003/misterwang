<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Registracija uređaja (browser-a) admina/editora za push obaveštenja o novim porudžbinama.
 * Token se vezuje za prijavljenog korisnika; isti token se ne duplira.
 */
class AdminFcmController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        // FCM token: slova, brojevi i : _ - (kolona admin_fcm_tokens.token je varchar 255)
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:255', 'regex:/^[A-Za-z0-9_:\-]+$/'],
        ]);

        $existingCreatedAt = DB::table('admin_fcm_tokens')->where('token', $validated['token'])->value('created_at');

        DB::table('admin_fcm_tokens')->updateOrInsert(
            ['token' => $validated['token']],
            [
                'user_id' => $request->user()->id,
                'updated_at' => now(),
                'created_at' => $existingCreatedAt ?? now(),
            ]
        );

        return response()->json(['status' => 'saved']);
    }
}
