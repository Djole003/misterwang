<?php

namespace App\Http\Controllers;

use App\Exceptions\OrderPlacementException;
use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use App\Services\CartPresenter;
use App\Services\DeliveryZoneService;
use App\Services\FirebasePushService;
use App\Services\GeocodingService;
use App\Services\OrderPlacementService;
use App\Services\PriceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(
        private PriceService $priceService,
        private GeocodingService $geocodingService,
    ) {}

    /** Najveća dozvoljena količina jedne stavke u korpi. */
    private const MAX_QUANTITY = 50;

    public function addToCart(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
            ...$this->cartItemRules(),
        ]);

        if ($validator->fails()) {

            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors(),
                ], 422);
            }

            return redirect()->back()->withErrors($validator);
        }

        $product = Product::with('category')->findOrFail($request->product_id);

        // Ne može u korpu: proizvod iz neaktivne kategorije ili proizvod koji nije dostupan u izabranom lokalu
        if (! $this->isOrderableInCurrentRestaurant($product)) {
            $message = 'Ovaj proizvod trenutno nije dostupan za poručivanje.';

            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'errors' => ['product_id' => [$message]],
                ], 422);
            }

            return redirect()->back()->with('error', $message);
        }

        // Sečuan jelo (ili sečuan sos): ljutina je obavezna
        if ($spiceError = $this->spiceLevelError($request, $product)) {
            return $spiceError;
        }

        // U korpu se čuvaju samo proizvod, količina i opcije – cena se uvek računa na serveru
        $cart = session('cart', []);
        $cart[] = [
            'product_id' => $product->id,
            'quantity' => (int) $request->quantity,
            'details' => $this->detailsFromRequest($request, $product),
        ];

        session(['cart' => $cart]);

        // 🔥 KLJUČNO
        if ($request->ajax()) {
            return $this->cartResponse($cart);
        }

        return back()->with('success', 'Proizvod je dodat u korpu.');
    }

    /**
     * Sadržaj korpe sa cenama iz PriceService (za bočnu korpu).
     */
    public function cartData()
    {
        return $this->cartResponse(session('cart', []));
    }

    /**
     * Promena količine stavke u korpi (bočna korpa).
     */
    public function updateCartQuantity(Request $request, int $index)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1|max:'.self::MAX_QUANTITY,
        ]);

        $cart = session('cart', []);

        abort_unless(isset($cart[$index]), 404, 'Stavka ne postoji u korpi.');

        $cart[$index]['quantity'] = (int) $request->quantity;
        session(['cart' => $cart]);

        return $this->cartResponse($cart);
    }

    /**
     * Izmena opcija i količine postojeće stavke (proizvod ostaje isti).
     */
    public function updateCartItem(Request $request, int $index)
    {
        $request->validate($this->cartItemRules());

        $cart = session('cart', []);

        abort_unless(isset($cart[$index]), 404, 'Stavka ne postoji u korpi.');

        $product = Product::find($cart[$index]['product_id'] ?? null);

        if ($product && ($spiceError = $this->spiceLevelError($request, $product))) {
            return $spiceError;
        }

        $cart[$index]['quantity'] = (int) $request->quantity;
        $cart[$index]['details'] = $this->detailsFromRequest($request, $product);
        session(['cart' => $cart]);

        return $this->cartResponse($cart);
    }

    public function showCart()
    {
        $cart = session('cart', []);

        return view('order.cart', [
            'cart' => $cart,
            'summary' => $this->cartSummaryForSession($cart),
        ]);
    }

    public function checkout()
    {
        $cart = session('cart', []);
        if (empty($cart)) {
            return redirect()->route('order.cart');
        }

        // Pregled porudžbine (stavke, opcije, ušteda) – iste cene iz PriceService kao u bočnoj korpi
        $cartView = app(CartPresenter::class)->forSession($cart);
        $restaurantId = $this->priceService->currentRestaurantId();

        return view('order.checkout', [
            'cart' => $cart,
            'cartView' => $cartView,
            'restaurant' => $restaurantId ? Restaurant::find($restaurantId) : null,
            'orderType' => $this->priceService->currentOrderType(),
            'user' => auth()->user(),
            'productsTotal' => $cartView['products_total'],
        ]);
    }

    /**
     * Slanje porudžbine. Stara forma (/checkout) dobija redirect kao i ranije,
     * a checkout na /pocetna (AJAX/JSON) dobija JSON sa brojem porudžbine ili 422 sa greškama.
     * Sva provera i obračun su u OrderPlacementService – ovde nema paralelne logike.
     */
    public function submitOrder(Request $request, OrderPlacementService $orderPlacementService)
    {
        $wantsJson = $request->expectsJson();
        $isDelivery = $this->priceService->currentOrderType() === PriceService::ORDER_TYPE_DELIVERY;

        // Isti obrazac poslat dva puta (dupli klik, refresh) ne pravi drugu porudžbinu
        $orderToken = (string) $request->input('order_token', '');

        if ($orderToken !== '' && $orderToken === session('placed_order_token') && session('last_order_id')) {
            $existingOrder = Order::with('orderProducts.product')->find(session('last_order_id'));

            if ($existingOrder) {
                return $wantsJson
                    ? $this->orderPlacedResponse($existingOrder, true)
                    : redirect()->route('order.thankyou');
            }
        }

        $validator = \Validator::make($request->all(), [
            'ime' => 'required|string|max:100',
            'telefon' => [$isDelivery ? 'required' : 'nullable', 'string', 'max:30'],
            'adresa' => [$isDelivery ? 'required' : 'nullable', 'string', 'max:255'],
            'napomena' => 'nullable|string|max:500',
        ], [
            'ime.required' => 'Unesite ime i prezime.',
            'telefon.required' => 'Unesite broj telefona.',
            'adresa.required' => 'Adresa je obavezna za dostavu.',
        ]);

        if ($validator->fails()) {
            return $this->orderFailedResponse($request, $validator->errors()->toArray());
        }

        // Zaključavanje po sesiji: dva istovremena zahteva ne mogu da naprave dve porudžbine
        $lock = Cache::lock('order-submit:'.session()->getId(), 20);

        if (! $lock->get()) {
            return $this->orderFailedResponse($request, ['cart' => 'Porudžbina se već šalje, sačekajte trenutak.'], 409);
        }

        try {
            $order = $orderPlacementService->place(
                session('cart', []),
                $validator->validated(),
                $this->priceService->currentRestaurantId(),
                $this->priceService->currentOrderType(),
                auth()->id()
            );
        } catch (OrderPlacementException $e) {
            // Korpa i uneti podaci ostaju – korisnik ispravi i pošalje ponovo
            return $this->orderFailedResponse($request, $e->errors());
        } catch (\Throwable $e) {
            \Log::error('Slanje porudžbine nije uspelo', ['error' => $e->getMessage()]);

            return $this->orderFailedResponse($request, ['cart' => 'Porudžbina trenutno ne može da se pošalje. Pokušajte ponovo.'], 500);
        } finally {
            $lock->release();
        }

        // Push adminima ide posle slanja odgovora kupcu – spor ili neuspešan FCM ne utiče na porudžbinu
        $orderId = (int) $order->id;

        defer(function () use ($orderId) {
            try {
                app(FirebasePushService::class)->sendNewOrderNotification($orderId);
            } catch (\Throwable $e) {
                \Log::error('FCM push failed', [
                    'order_id' => $orderId,
                    'error' => $e->getMessage(),
                ]);
            }
        });

        session()->forget('cart');
        session([
            'last_order_id' => $order->id,
            'placed_order_token' => $orderToken !== '' ? $orderToken : null,
        ]);

        return $wantsJson
            ? $this->orderPlacedResponse($order->load('orderProducts.product'))
            : redirect()->route('order.thankyou');
    }

    /**
     * @param  array<string, string|list<string>>  $errors
     */
    private function orderFailedResponse(Request $request, array $errors, int $status = 422)
    {
        $errors = array_map(fn ($messages) => (array) $messages, $errors);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => (string) collect($errors)->flatten()->first(),
                'errors' => $errors,
            ], $status);
        }

        // Greške za korpu/lokal su opšte poruke, ostale idu uz polja forme
        $general = collect($errors)->only(['cart', 'restaurant'])->flatten()->first();

        $redirect = redirect()->back()->withInput()->withErrors(collect($errors)->except(['cart', 'restaurant'])->all());

        return $general ? $redirect->with('error', $general) : $redirect;
    }

    private function orderPlacedResponse(Order $order, bool $duplicate = false)
    {
        return response()->json([
            'success' => true,
            'duplicate' => $duplicate,
            'order' => [
                'id' => $order->id,
                'order_type' => $order->order_type,
                'products_total' => (float) $order->total_price - (float) $order->delivery_price,
                'delivery_price' => (float) $order->delivery_price,
                'delivery_zone' => $order->delivery_zone,
                'total' => (float) $order->total_price,
                'name' => $order->delivery_info['ime'] ?? null,
                'address' => $order->delivery_info['adresa'] ?? null,
                'items' => $order->orderProducts->map(fn ($item) => [
                    'name' => $item->product->name ?? 'Proizvod',
                    'quantity' => (int) $item->quantity,
                    'line_total' => (float) $item->line_total,
                ])->values(),
            ],
            'cart' => app(CartPresenter::class)->forSession([]),
        ]);
    }

    /**
     * Obračun korpe za lokal i tip porudžbine iz sesije.
     *
     * @param  array<int, array<string, mixed>>  $cart
     * @return array{items: array<int, array<string, mixed>>, products_total: float, discount_total: float}
     */
    private function cartSummaryForSession(array $cart): array
    {
        return $this->priceService->cartSummary(
            $cart,
            $this->priceService->currentRestaurantId(),
            $this->priceService->currentOrderType()
        );
    }

    /**
     * Koordinate adrese (keširano u GeocodingService – provera zone i slanje porudžbine dele isti rezultat).
     *
     * @return array{0: float, 1: float}|null
     */
    private function getCoordinatesFromAddress(string $address): ?array
    {
        return $this->geocodingService->coordinatesFor($address);
    }

    public function checkDeliveryZone(Request $request)
    {
        if (! $request->filled('address')) {
            return response()->json(['success' => false]);
        }

        // Prekratke adrese ne šaljemo Nominatimu
        if (mb_strlen(trim((string) $request->address)) < 5) {
            return response()->json([
                'success' => false,
                'message' => 'Unesite punu adresu (ulica i broj).',
            ]);
        }

        $coords = $this->getCoordinatesFromAddress((string) $request->address);
        if (! $coords) {
            return response()->json([
                'success' => false,
                'message' => 'Adresa nije pronađena',
            ]);
        }

        $zoneService = new DeliveryZoneService;
        $zone = $zoneService->getZoneForCoordinates($coords[0], $coords[1]);

        if (! $zone) {
            return response()->json([
                'success' => false,
                'message' => 'Ne vršimo dostavu na ovu adresu',
            ]);
        }

        $price = $this->priceService->deliveryPrice($this->priceService->currentRestaurantId(), $zone);

        // Celi dinari se šalju kao ceo broj (prikaz "250", ne "250.0").
        $price = fmod($price, 1.0) === 0.0 ? (int) $price : $price;

        return response()->json([
            'success' => true,
            'zone' => $zone['name'],
            'price' => $price,
            'minimum' => $zone['minimum'],
        ]);
    }

    public function removeFromOrder(Request $request, $index)
    {
        $cart = session()->get('cart', []);

        if (! isset($cart[$index])) {
            // Bočna korpa (JSON) dobija 404, stara stranica korpe redirect kao i ranije
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Stavka ne postoji u korpi.'], 404);
            }

            return redirect()->route('order.cart')
                ->with('error', 'Stavka ne postoji u korpi.');
        }

        unset($cart[$index]);
        $cart = array_values($cart);

        session()->put('cart', $cart);

        if ($request->expectsJson()) {
            return $this->cartResponse($cart);
        }

        return redirect()->route('order.cart')
            ->with('success', 'Proizvod je uklonjen iz korpe.');
    }

    /**
     * Proizvod može da se naruči samo ako mu je kategorija aktivna i ako je dostupan u lokalu iz sesije.
     * (Pri slanju porudžbine OrderPlacementService proverava isto još jednom.)
     */
    private function isOrderableInCurrentRestaurant(Product $product): bool
    {
        if (! $product->category?->is_active) {
            return false;
        }

        $restaurantId = $this->priceService->currentRestaurantId();

        return $restaurantId !== null && RestaurantProductStatus::query()
            ->where('restaurant_id', $restaurantId)
            ->where('product_id', $product->id)
            ->where('is_available', true)
            ->exists();
    }

    /**
     * Pravila za opcije stavke (dodavanje i izmena). Cena se nikad ne prima od klijenta.
     *
     * @return array<string, mixed>
     */
    private function cartItemRules(): array
    {
        return [
            'size' => 'nullable|in:mala,velika',
            // Samo ponuđeni sosevi i meso (config/ordering.php)
            'sos' => ['nullable', 'string', Rule::in(config('ordering.sauces', []))],
            'meat' => ['nullable', 'string', Rule::in(config('ordering.meats', []))],
            // Ljutina samo iz ponuđenih vrednosti (config/ordering.php → spice_levels, spice_level_none);
            // da li jelo nudi baš tu vrednost proverava spiceLevelError()
            'spice' => ['nullable', 'string', Rule::in(Product::allSpiceLevels())],
            'addons' => 'nullable|array',
            'addons.*' => 'integer',
            'quantity' => 'required|integer|min:1|max:'.self::MAX_QUANTITY,
            'notes' => 'nullable|string|max:255',
            'mix_rice' => 'nullable|string|in:da,ne',
            'cutlery' => 'nullable|in:stapici,plasticni,bez',
        ];
    }

    /**
     * Opcije stavke iz zahteva, u istom obliku kao do sada (details u korpi i order_product).
     *
     * @return array<string, mixed>
     */
    private function detailsFromRequest(Request $request, ?Product $product = null): array
    {
        return [
            'size' => $request->size,
            // Sos se čuva samo za jela koja imaju izbor sosa (npr. "Meso u kari sosu" ga nema)
            'sos' => $product && ! $product->has_sos ? null : $request->sos,
            'meat' => $request->meat,
            // Ljutina se čuva samo kada je stavka traži (sečuan jelo ili sečuan sos)
            'spice' => $product?->requiresSpiceLevel($request->sos) ? $request->spice : null,
            'addons' => array_values(array_map('intval', $request->addons ?? [])),
            'notes' => $request->notes,
            'mix_rice' => $request->mix_rice,
            'cutlery' => $request->cutlery ?? 'bez',
        ];
    }

    /**
     * Greška kada stavka koja traži ljutinu nema izabranu vrednost koju to jelo nudi
     * (npr. "Neljuto" postoji samo kod Peking jela).
     */
    private function spiceLevelError(Request $request, Product $product)
    {
        if (! $product->requiresSpiceLevel($request->sos)
            || in_array($request->spice, $product->spiceLevelOptions(), true)) {
            return null;
        }

        $message = 'Izaberite ljutinu.';

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => ['spice' => [$message]],
            ], 422);
        }

        return redirect()->back()->withErrors(['spice' => $message])->with('error', $message);
    }

    /**
     * JSON odgovor sa kompletnom korpom (header i bočna korpa se crtaju iz ovih podataka).
     *
     * @param  array<int, array<string, mixed>>  $cart
     */
    private function cartResponse(array $cart)
    {
        $payload = app(CartPresenter::class)->forSession($cart);

        return response()->json([
            'success' => true,
            'cart_count' => $payload['count'],
            'cart_total' => $payload['products_total'],
            'cart' => $payload,
        ]);
    }

    public function thankyou()
    {
        return view('order.thankyou');
    }
}
