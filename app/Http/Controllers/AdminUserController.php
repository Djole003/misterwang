<?php

namespace App\Http\Controllers;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Upravljanje korisnicima – samo editor (centralni administrator).
 */
class AdminUserController extends Controller
{
    public function index()
    {
        $users = User::orderBy('name')->get();
        $restaurants = Restaurant::orderBy('id')->get();

        return view('admin.users.index', compact('users', 'restaurants'));
    }

    public function updateRole(Request $request, $id)
    {
        $request->validate([
            'role' => 'required|in:user,editor,admin',
            // Admin lokala mora imati dodeljen lokal – bez njega bi dobijao grešku 403 svuda
            'restaurant_id' => 'nullable|required_if:role,admin|exists:restaurants,id',
        ], [
            'restaurant_id.required_if' => 'Admin mora imati dodeljen lokal.',
        ]);

        $user = User::findOrFail($id);

        // Editor ne može sam sebi da ukine editor ulogu (ostao bi bez pristupa)
        if ($user->id === auth()->id() && $request->role !== 'editor') {
            return redirect()->back()->with('error', 'Ne možete ukloniti editor ulogu sa svog naloga.');
        }

        $user->role = $request->role;
        // Lokal se čuva samo za admina; editor i kupac nisu vezani za lokal
        $user->restaurant_id = $request->role === 'admin' ? (int) $request->restaurant_id : null;
        $user->save();

        return redirect()->back()->with('success', 'Uloga korisnika je ažurirana.');
    }

    public function toggleActive($id)
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return redirect()->back()->with('error', 'Ne možete deaktivirati svoj nalog.');
        }

        $user->active = ! $user->active;
        $user->save();

        return redirect()->back()->with('success', 'Status korisnika je ažuriran.');
    }
}
