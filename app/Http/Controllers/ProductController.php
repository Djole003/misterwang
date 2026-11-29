<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Restaurant;
use App\Services\CartPresenter;
use App\Services\MenuService;
use App\Services\PriceService;
use App\Services\RestaurantStatusService;

class ProductController extends Controller
{
    /**
     * Početna stranica = stranica za poručivanje (ceo jelovnik izabranog lokala na jednoj stranici).
     */
    public function index(MenuService $menuService, PriceService $priceService, RestaurantStatusService $restaurantStatusService)
    {
        $orderType = $priceService->currentOrderType();
        $restaurantId = $priceService->currentRestaurantId();
        $restaurant = $restaurantId ? Restaurant::find($restaurantId) : null;

        $restaurants = Restaurant::where('is_active', true)->orderBy('id')->get()
            ->each(fn (Restaurant $item) => $item->setAttribute('status', $restaurantStatusService->getStatusMessage($item)));

        $categories = $restaurant ? $menuService->categoriesFor($restaurant, $orderType) : collect();

        // Korpa sa cenama iz PriceService – bočna korpa se crta odmah, bez dodatnog zahteva
        $cart = app(CartPresenter::class)->present(session('cart', []), $restaurantId, $orderType);

        return view('order.app', [
            'restaurant' => $restaurant,
            'restaurants' => $restaurants,
            'orderType' => $orderType,
            'categories' => $categories,
            'cart' => $cart,
            'cartCount' => $cart['count'],
            'cartTotal' => $cart['products_total'],
            // Checkout u bočnoj korpi: dugme za potvrdu je onemogućeno dok lokal ne radi (server svakako proverava)
            'restaurantOpen' => $restaurant ? $restaurantStatusService->isRestaurantOpen($restaurant) : false,
        ]);
    }

    /**
     * Jelovnik sa grupisanjem po kategorijama
     */
    public function jelovnikPoKategorijama()
    {
        $restaurantId = session('restaurant_id');

        if (! $restaurantId) {
            abort(404);
        }

        $restaurant = Restaurant::with([
            'products.category',
            'products.category.addOns',
        ])->findOrFail($restaurantId);

        $products = $restaurant->products;

        // grupisanje po kategorijama
        $productsByCategory = $products->groupBy(function ($product) {
            return $product->category->id;
        });

        // samo aktivne kategorije, u redosledu iz admina + addons
        $categories = Category::active()->ordered()->with('addOns')->get();

        // Ista lista kao na /pocetna (config/ordering.php → bestseller_products)
        $najprodavanija = app(MenuService::class)->bestsellers(
            $restaurant->products->filter(fn ($product) => $product->category?->is_active)->values()
        );

        return view('jelovnik.jelovnik', compact(
            'productsByCategory',
            'categories',
            'najprodavanija'
        ));
    }

    /**
     * Detalji jela sa predlozima
     */
    public function showWithSuggestions($id)
    {
        $restaurantId = session('restaurant_id');

        if (! $restaurantId) {
            abort(404);
        }

        $restaurant = Restaurant::with('products.category')
            ->findOrFail($restaurantId);

        $jelo = $restaurant->products->where('id', $id)->firstOrFail();

        // Proizvod iz neaktivne kategorije se ne prikazuje (ne može ni da se naruči)
        abort_unless($jelo->category?->is_active, 404);

        $orderType = session('order_type', 'delivery');

        $pice = $restaurant->products
            ->where('category.name', 'Piće')
            ->where('id', '!=', $id)
            ->take(3);

        $dezerti = $restaurant->products
            ->where('category.name', 'Dezerti')
            ->where('id', '!=', $id)
            ->take(3);

        $preporuceno = $restaurant->products
            ->where('id', '!=', $id)
            ->shuffle()
            ->take(4);

        return view('jelovnik.show_with_suggestions', compact(
            'jelo',
            'pice',
            'dezerti',
            'preporuceno',
            'orderType'
        ));
    }

    /**
     * Prikaz proizvoda po kategoriji
     */
    public function showCategory($slug)
    {
        $restaurantId = session('restaurant_id');

        if (! $restaurantId) {
            abort(404);
        }

        $restaurant = Restaurant::with('products.category')
            ->findOrFail($restaurantId);

        // 👇 UČITAVAMO I ADDONS RELACIJU
        // Neaktivna kategorija nije dostupna na sajtu
        $category = Category::active()
            ->where('slug', $slug)
            ->with('addOns')
            ->firstOrFail();

        $products = $restaurant->products
            ->where('category_id', $category->id);

        return view('jelovnik.kategorija', compact('category', 'products'));
    }
}
