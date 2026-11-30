<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AdminCategoryController;
use App\Http\Controllers\Admin\AdminFcmController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminProductController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RestaurantSettingsController;
use App\Http\Controllers\Admin\RestaurantStatusController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RestaurantSelectController;
use App\Http\Middleware\EnsureRestaurantSelected;
use App\Http\Middleware\RestrictAdminToRestaurant;
use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';

/*
|--------------------------------------------------------------------------
| ROOT – ODMAH NA STRANICU ZA PORUČIVANJE
|--------------------------------------------------------------------------
| Zadržava lokal iz sesije, a ako ga nema bira podrazumevani (config/ordering.php).
| Lokal se menja iz header-a; stara stranica za izbor lokala je na GET /izaberi-lokal.
*/
Route::get('/', function () {

    // Ako je ulogovan admin – ide direktno na početnu (njegov lokal postavlja EnsureRestaurantSelected)
    if (auth()->check() && auth()->user()->role === 'admin') {
        return redirect()->route('index');
    }

    // Bez nijednog aktivnog lokala ostaje stara stranica za izbor lokala
    if (! app(\App\Services\RestaurantSelectionService::class)->ensureSelected()) {
        return redirect()->route('select.restaurant');
    }

    return redirect()->route('index');

})->name('home');

/*
|--------------------------------------------------------------------------
| GET – STARA STRANICA ZA IZBOR LOKALA (dostupna, ali se ne prikazuje pri otvaranju sajta)
|--------------------------------------------------------------------------
*/
Route::get('/izaberi-lokal', function () {

    if (auth()->check() && auth()->user()->role === 'admin') {
        return redirect()->route('index');
    }

    return app(RestaurantSelectController::class)->index(
        app(\App\Services\RestaurantStatusService::class)
    );

})->name('select.restaurant');

/*
|--------------------------------------------------------------------------
| POST – ČUVANJE IZBORA LOKALA
|--------------------------------------------------------------------------
*/
Route::post('/izaberi-lokal', function () {

    // Admin nikad ne bira lokal
    if (auth()->check() && auth()->user()->role === 'admin') {
        return redirect()->route('index');
    }

    return app(RestaurantSelectController::class)->select(request());

})->name('select.restaurant.store');

/*
|--------------------------------------------------------------------------
| CELOKUPAN SAJT – MORA BITI IZABRAN LOKAL
|--------------------------------------------------------------------------
*/
Route::middleware([EnsureRestaurantSelected::class])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | JAVNI DEO
    |--------------------------------------------------------------------------
    */
    Route::get('/pocetna', [ProductController::class, 'index'])->name('index');

    Route::get('/jelovnik', [ProductController::class, 'jelovnikPoKategorijama'])->name('jelovnik');

    Route::get('/jelovnik/kategorija/{slug}', [ProductController::class, 'showCategory'])
        ->name('jelovnik.kategorija');

    Route::get('/jela/{id}', [ProductController::class, 'showWithSuggestions'])
        ->name('dish.showWithSuggestions');

    Route::get('/kontakt', [ContactController::class, 'show'])->name('contact.show');

    Route::post('/kontakt/recenzija', [ContactController::class, 'submitReview'])
        ->name('contact.review.submit');

    /*
    |--------------------------------------------------------------------------
    | API – STATUS RESTORANA (SADA ISPRAVNO UNUTAR MIDDLEWARE-a)
    |--------------------------------------------------------------------------
    */
    Route::get('/restaurant/status', function () {

        $restaurantId = session('restaurant_id');

        if (! $restaurantId) {
            return response()->json([
                'open' => true,
            ]);
        }

        $restaurant = \App\Models\Restaurant::find($restaurantId);

        if (! $restaurant) {
            return response()->json([
                'open' => true,
            ]);
        }

        $service = app(\App\Services\RestaurantStatusService::class);

        $isOpen = $service->isRestaurantOpen($restaurant);

        return response()->json([
            'open' => $isOpen,
            'opens_at' => $service->getOpeningTime($restaurant),
        ]);

    });

    /*
    |--------------------------------------------------------------------------
    | KORPA / PORUDŽBINE
    |--------------------------------------------------------------------------
    */
    Route::get('/korpa', [OrderController::class, 'showCart'])
        ->name('order.cart');

    Route::post('/cart/add', [OrderController::class, 'addToCart'])
        ->name('cart.add');

    Route::delete('/korpa/ukloni/{index}', [OrderController::class, 'removeFromOrder'])
        ->name('order.remove');

    // Bočna korpa (JSON): sadržaj, promena količine i izmena stavke po indeksu
    Route::get('/korpa/podaci', [OrderController::class, 'cartData'])
        ->name('cart.data');

    Route::patch('/korpa/{index}/kolicina', [OrderController::class, 'updateCartQuantity'])
        ->whereNumber('index')
        ->name('cart.quantity');

    Route::put('/korpa/{index}', [OrderController::class, 'updateCartItem'])
        ->whereNumber('index')
        ->name('cart.update');

    Route::get('/checkout', [OrderController::class, 'checkout'])
        ->middleware('restaurant.open')
        ->name('order.checkout');

    Route::post('/poruci/zavrsi', [OrderController::class, 'submitOrder'])
        ->middleware('restaurant.open')
        ->name('order.submit');

    Route::get('/thankyou', [OrderController::class, 'thankyou'])
        ->name('order.thankyou');

    // Push obaveštenja kupcu o porudžbini (gost: samo porudžbina iz sesije; prijavljen: samo svoja)
    Route::post('/porudzbine/{order}/obavestenja', [\App\Http\Controllers\CustomerPushTokenController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('orders.push-token');

    /*
    |--------------------------------------------------------------------------
    | TIP PORUDŽBINE
    |--------------------------------------------------------------------------
    */
    Route::get('/select-order-type/{type}', function ($type) {

        if (! in_array($type, ['delivery', 'takeaway'])) {
            $type = 'delivery';
        }

        session(['order_type' => $type]);

        return response()->json(['status' => 'ok']);
    });

    Route::post('/check-delivery-zone', [OrderController::class, 'checkDeliveryZone'])
        ->middleware('throttle:delivery-zone-check')
        ->name('delivery.zone.check');

    /*
    |--------------------------------------------------------------------------
    | EDITOR – PROMENA LOKALA
    |--------------------------------------------------------------------------
    */
    Route::post('/switch-restaurant', function (\Illuminate\Http\Request $request) {

        if (auth()->user()->role !== 'editor') {
            abort(403);
        }

        $request->validate([
            'restaurant_id' => 'required|exists:restaurants,id',
        ]);

        session(['restaurant_id' => $request->restaurant_id]);

        return back();

    })->middleware('auth')->name('admin.switchRestaurant');

    /*
    |--------------------------------------------------------------------------
    | ADMIN PANEL – EDITOR
    |--------------------------------------------------------------------------
    */
    Route::middleware(['auth', 'role:editor'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {

            Route::get('/users', [AdminUserController::class, 'index'])
                ->name('users.index');

            Route::post('/users/{id}/role', [AdminUserController::class, 'updateRole'])
                ->name('users.updateRole');

            Route::post('/users/{id}/toggle-active', [AdminUserController::class, 'toggleActive'])
                ->name('users.toggleActive');

            // Kategorije su zajedničke za sve lokale – samo editor
            Route::resource('categories', AdminCategoryController::class)->except(['show']);

            // Zajednički katalog proizvoda (dodavanje, izmena, brisanje) – samo editor.
            // Admin lokala vidi listu i menja dostupnost samo za svoj lokal (grupa ispod).
            Route::resource('products', AdminProductController::class)->except(['index', 'show']);
        });

    /*
    |--------------------------------------------------------------------------
    | ADMIN PANEL – ADMIN + EDITOR
    |--------------------------------------------------------------------------
    */
    Route::middleware([
        'auth',
        'role:admin,editor',
        RestrictAdminToRestaurant::class,
    ])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {

            Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

            // Registracija uređaja za push obaveštenja o novim porudžbinama
            Route::post('/fcm-token', [AdminFcmController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('fcm.token');

            Route::post('/restaurant/toggle', [RestaurantStatusController::class, 'toggle'])
                ->name('restaurant.toggle');

            // Lista proizvoda (admin + editor); izmena kataloga je u editor grupi iznad
            Route::resource('products', AdminProductController::class)->only(['index']);

            Route::post(
                'products/{product}/toggle-availability',
                [AdminProductController::class, 'toggleAvailability']
            )->name('products.toggleAvailability');

            // Lokalna cena – samo za lokal iz sesije (admin je zaključan na svoj lokal)
            Route::patch(
                'products/{product}/local-price',
                [AdminProductController::class, 'updateLocalPrice']
            )->name('products.localPrice');

            // Podešavanja lokala (lokal iz sesije – admin samo svoj, editor izabrani)
            Route::get('/restaurant/settings', [RestaurantSettingsController::class, 'edit'])
                ->name('restaurant.settings');
            Route::put('/restaurant/settings/details', [RestaurantSettingsController::class, 'updateDetails'])
                ->name('restaurant.settings.details');
            Route::put('/restaurant/settings/hours', [RestaurantSettingsController::class, 'updateHours'])
                ->name('restaurant.settings.hours');
            Route::put('/restaurant/settings/delivery', [RestaurantSettingsController::class, 'updateDelivery'])
                ->name('restaurant.settings.delivery');

            // Izveštaji (admin: svoj lokal; editor: izabrani lokal ili svi lokali)
            Route::get('/reports', [ReportController::class, 'index'])->name('reports');

            // Promena lozinke – forma šalje na postojeću Breeze rutu password.update
            Route::get('/account/password', [AccountController::class, 'password'])->name('account.password');

            // ORDER RUTE
            // Samo lista – edit/update/destroy ne postoje u kontroleru (rute su vraćale grešku 500)
            Route::resource('orders', AdminOrderController::class)
                ->only(['index']);

            Route::post('orders/{order}/accept', [AdminOrderController::class, 'accept'])
                ->name('orders.accept');

            Route::post('orders/{order}/ready', [AdminOrderController::class, 'ready'])
                ->name('orders.ready');

            // 👇 NOVA RUTA ZA ODBIJANJE
            Route::post('orders/{order}/reject', [AdminOrderController::class, 'reject'])
                ->name('orders.reject');

            Route::get('/orders/history', [AdminOrderController::class, 'history'])
                ->name('orders.history');

            Route::get('/orders/{id}/details', [AdminOrderController::class, 'show'])
                ->name('orders.details');
        });

    /*
    |--------------------------------------------------------------------------
    | KORISNIK
    |--------------------------------------------------------------------------
    */
    Route::middleware(['auth'])->group(function () {

        // Moj profil: podaci naloga i promena lozinke (forma šalje na Breeze rutu password.update)
        Route::get('/profil', [\App\Http\Controllers\UserProfileController::class, 'show'])
            ->name('user.profile');

        Route::get('/profile/orders', [\App\Http\Controllers\UserOrderController::class, 'index'])
            ->name('user.orders.index');

        Route::post('/profile/orders/{order}/repeat', [\App\Http\Controllers\UserOrderController::class, 'repeat'])
            ->name('orders.repeat');
    });

});
