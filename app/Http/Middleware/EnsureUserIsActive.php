<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Korisnik koji je deaktiviran dok je bio prijavljen odmah se odjavljuje.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // NULL = vrednost nije učitana (kolona ima podrazumevano "aktivan"), pa se tretira kao aktivan
        if ($user && $user->getAttribute('active') !== null && ! $user->active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Ovaj nalog je deaktiviran. Obratite se administratoru.']);
        }

        return $next($request);
    }
}
