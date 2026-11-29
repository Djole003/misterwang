<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Podešavanja naloga u admin panelu. Promenu lozinke čuva postojeći
 * PasswordController (ruta password.update) – uvek za prijavljenog korisnika.
 */
class AccountController extends Controller
{
    public function password(): View
    {
        return view('admin.account.password');
    }
}
