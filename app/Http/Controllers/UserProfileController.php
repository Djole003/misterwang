<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Moj profil na javnom sajtu: podaci naloga (samo prikaz) i promena lozinke.
 * Lozinku menja postojeći Breeze PasswordController (ruta password.update) –
 * uvek za prijavljenog korisnika, bez ID-ja iz zahteva.
 */
class UserProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('user.profile.index', [
            'user' => $request->user(),
        ]);
    }
}
