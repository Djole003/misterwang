<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantProductStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AdminProductController extends Controller
{
    /**
     * Zajednički katalog sa lokalnim cenama i dostupnošću za lokal iz sesije
     * (admin: uvek njegov lokal; editor: lokal izabran u header-u).
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'category' => 'nullable|integer',
            'availability' => 'nullable|in:available,unavailable',
        ]);

        $restaurant = Restaurant::find(session('restaurant_id'));

        $query = Product::with('category')->orderBy('category_id')->orderBy('name');

        if (! empty($filters['q'])) {
            $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower(str_replace(['%', '_'], '', $filters['q'])).'%']);
        }

        if (! empty($filters['category'])) {
            $query->where('category_id', (int) $filters['category']);
        }

        // Lokalni podaci (cena + dostupnost) za lokal iz sesije, po proizvodu
        $statuses = $restaurant
            ? RestaurantProductStatus::where('restaurant_id', $restaurant->id)->get()->keyBy('product_id')
            : collect();

        if ($restaurant && ! empty($filters['availability'])) {
            $availableIds = $statuses->filter(fn ($status) => $status->is_available)->keys();

            $filters['availability'] === 'available'
                ? $query->whereIn('id', $availableIds)
                : $query->whereNotIn('id', $availableIds);
        }

        return view('admin.products.product', [
            'products' => $query->get(),
            'statuses' => $statuses,
            'restaurant' => $restaurant,
            'categories' => Category::ordered()->get(),
            'filters' => $filters,
            'canEditCatalog' => auth()->user()->role === 'editor',
        ]);
    }

    /**
     * Lokalna cena proizvoda SAMO za lokal iz sesije (admin ne može da izabere drugi lokal).
     * Prazno polje = koristi se opšta cena iz kataloga. Zajednički katalog se ne menja.
     */
    public function updateLocalPrice(Request $request, Product $product)
    {
        $restaurantId = session('restaurant_id');

        abort_unless($restaurantId, 400, 'Lokal nije izabran.');

        $validated = $request->validate([
            'price_delivery' => 'nullable|numeric|min:0|max:100000',
            'price_takeaway' => 'nullable|numeric|min:0|max:100000',
        ], [
            'price_delivery.numeric' => 'Cena za dostavu mora biti broj.',
            'price_takeaway.numeric' => 'Cena za preuzimanje mora biti broj.',
        ]);

        $status = RestaurantProductStatus::firstOrNew([
            'restaurant_id' => (int) $restaurantId,
            'product_id' => $product->id,
        ]);

        if (! $status->exists) {
            $status->is_available = true;
        }

        $status->price_delivery = $validated['price_delivery'] ?? null;
        $status->price_takeaway = $validated['price_takeaway'] ?? null;
        $status->save();

        $message = "Lokalna cena za \"{$product->name}\" je sačuvana.";

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $message])
            : redirect()->back()->with('success', $message);
    }

    public function create()
    {
        $this->ensureCatalogEditor();

        $categories = Category::orderBy('name')->get();

        return view('admin.products.product_create', compact('categories'));
    }

    public function store(Request $request)
    {
        $this->ensureCatalogEditor();

        $validated = $request->validate($this->rules());

        $product = new Product($this->productAttributes($request, $validated));

        if ($request->hasFile('image')) {
            $product->image_path = $this->storeImage($request);
        }

        $product->save();

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Proizvod dodat.');
    }

    public function edit(Product $product)
    {
        $this->ensureCatalogEditor();

        $categories = Category::orderBy('name')->get();

        return view('admin.products.product_edit', compact('product', 'categories'));
    }

    public function update(Request $request, Product $product)
    {
        $this->ensureCatalogEditor();

        $validated = $request->validate($this->rules());

        $product->fill($this->productAttributes($request, $validated));

        if ($request->hasFile('image')) {
            $this->deleteUploadedImage($product->image_path);
            $product->image_path = $this->storeImage($request);
        }

        $product->save();

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Proizvod izmenjen.');
    }

    public function destroy(Product $product)
    {
        $this->ensureCatalogEditor();

        $this->deleteUploadedImage($product->image_path);

        $product->delete();

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Proizvod obrisan.');
    }

    /**
     * ==================================================
     * TOGGLE DOSTUPNOSTI PROIZVODA PO LOKALU
     * ==================================================
     */
    public function toggleAvailability(Product $product)
    {
        $restaurantId = session('restaurant_id');

        if (! $restaurantId) {
            return response()->json([
                'error' => 'Restaurant not selected',
            ], 400);
        }

        $status = RestaurantProductStatus::firstOrNew([
            'restaurant_id' => $restaurantId,
            'product_id' => $product->id,
        ]);

        // Proizvod koji još nije u ponudi lokala se dodaje kao dostupan (cena iz kataloga);
        // postojećem se dostupnost obrće
        $status->is_available = $status->exists ? ! $status->is_available : true;
        $status->save();

        return response()->json([
            'is_available' => (bool) $status->is_available,
        ]);
    }

    /**
     * Zajednički katalog (važi za sve lokale) menja samo editor.
     * Ruta je već zaštićena (role:editor); ovo je dodatna provera u kontroleru.
     */
    private function ensureCatalogEditor(): void
    {
        abort_unless(auth()->user()?->role === 'editor', 403, 'Zajednički katalog proizvoda menja samo centralni administrator.');
    }

    /**
     * Pravila validacije za dodavanje i izmenu proizvoda.
     *
     * @return array<string, string>
     */
    private function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price_delivery' => 'required|numeric|min:0',
            'price_takeaway' => 'required|numeric|min:0',
            'category_id' => 'required|exists:categories,id',
            'image' => 'nullable|image|max:2048',
            'has_size' => 'nullable|boolean',
            'has_sos' => 'nullable|boolean',
            'has_meat' => 'nullable|boolean',
            'has_rice_option' => 'nullable|boolean',
            'has_spice_level' => 'nullable|boolean',
            'spice_allows_none' => 'nullable|boolean',
        ];
    }

    /**
     * Atributi proizvoda iz validiranog zahteva (checkbox koji nije poslat = false).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function productAttributes(Request $request, array $validated): array
    {
        return [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'price_delivery' => $validated['price_delivery'],
            'price_takeaway' => $validated['price_takeaway'],
            'category_id' => $validated['category_id'],
            'has_size' => $request->boolean('has_size'),
            'has_sos' => $request->boolean('has_sos'),
            'has_meat' => $request->boolean('has_meat'),
            'has_rice_option' => $request->boolean('has_rice_option'),
            // Ljutina se menja samo kada je forma pošalje (zahtev bez ovih polja ne briše postojeću ljutinu)
            ...collect(['has_spice_level', 'spice_allows_none'])
                ->filter(fn (string $field) => $request->has($field))
                ->mapWithKeys(fn (string $field) => [$field => $request->boolean($field)])
                ->all(),
        ];
    }

    /**
     * Čuva sliku na public disku i vraća putanju koju asset() direktno prikazuje (storage/products/...).
     */
    private function storeImage(Request $request): string
    {
        return 'storage/'.$request->file('image')->store('products', 'public');
    }

    /**
     * Briše samo slike koje je admin otpremio (public disk). Slike iz public/assets se nikad ne brišu.
     */
    private function deleteUploadedImage(?string $imagePath): void
    {
        if (! $imagePath || str_starts_with($imagePath, 'assets/')) {
            return;
        }

        $diskPath = str_starts_with($imagePath, 'storage/')
            ? substr($imagePath, strlen('storage/'))
            : $imagePath;

        Storage::disk('public')->delete($diskPath);
    }
}
