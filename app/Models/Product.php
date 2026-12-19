<?php

namespace App\Models;

use App\Services\PriceService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $table = 'products';

    protected $fillable = [
        'name',
        'description',
        'price_delivery',
        'price_takeaway',
        'image_path',
        'category_id',
        'has_size',
        'has_sos',
        'has_meat',
        'has_rice_option',
        'has_spice_level',
        'spice_allows_none',
    ];

    protected function casts(): array
    {
        return [
            // Sečuan jelo: obavezan izbor ljutine (config/ordering.php → spice_levels)
            'has_spice_level' => 'boolean',
            // Peking jela: ljutina nudi i "Neljuto" (config/ordering.php → spice_level_none)
            'spice_allows_none' => 'boolean',
        ];
    }

    /**
     * Da li stavka mora da ima izabranu ljutinu: jelo sa ljutinom (sečuan, peking)
     * ili izabran sečuan sos (sos se gleda samo kod jela koja imaju izbor sosa).
     */
    public function requiresSpiceLevel(?string $sauce = null): bool
    {
        return (bool) $this->has_spice_level
            || ($this->has_sos && $sauce !== null && in_array($sauce, config('ordering.spice_required_sauces', []), true));
    }

    /**
     * Ponuđene vrednosti ljutine za ovo jelo ("Neljuto" samo uz products.spice_allows_none).
     *
     * @return array<int, string>
     */
    public function spiceLevelOptions(): array
    {
        $levels = config('ordering.spice_levels', []);

        if ($this->spice_allows_none && filled(config('ordering.spice_level_none'))) {
            array_unshift($levels, config('ordering.spice_level_none'));
        }

        return array_values($levels);
    }

    /**
     * Sve vrednosti ljutine koje postoje u sistemu (za validaciju zahteva).
     *
     * @return array<int, string>
     */
    public static function allSpiceLevels(): array
    {
        return array_values(array_filter([config('ordering.spice_level_none'), ...config('ordering.spice_levels', [])]));
    }

    /**
     * Naziv za poređenje: mala slova, bez dijakritika i viška razmaka ("Meso sa šampinjonima" = "meso sa sampinjonima").
     */
    public static function normalizeName(string $name): string
    {
        $name = strtr(mb_strtolower(trim($name)), ['š' => 's', 'č' => 'c', 'ć' => 'c', 'ž' => 'z', 'đ' => 'dj']);

        return (string) preg_replace('/\s+/u', ' ', $name);
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORI ZA CENU (tanak omotač oko PriceService)
    |--------------------------------------------------------------------------
    | Koriste lokal i tip porudžbine iz sesije – samo za prikaz u view-ovima.
    | Obračun korpe i porudžbine ide direktno kroz PriceService.
    */

    /**
     * Snižena cena jednog komada za lokal i tip porudžbine iz sesije.
     */
    public function getPriceAttribute(): float
    {
        return app(PriceService::class)->currentDiscountedPrice($this);
    }

    /**
     * Osnovna (nesnižena) cena za lokal i tip porudžbine iz sesije.
     */
    public function getBasePriceAttribute(): float
    {
        return app(PriceService::class)->currentBasePrice($this);
    }

    /**
     * Procenat popusta koji važi za proizvod (0 za piće).
     */
    public function getDiscountPercentAttribute(): int
    {
        return app(PriceService::class)->discountPercent($this);
    }

    /**
     * URL slike: podržava slike iz public/assets, nove otpremljene slike (storage/products/...)
     * i stare otpremljene putanje bez prefiksa (products/...).
     */
    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        if (str_starts_with($this->image_path, 'http')
            || str_starts_with($this->image_path, 'assets/')
            || str_starts_with($this->image_path, 'storage/')) {
            return asset($this->image_path);
        }

        return asset('storage/'.$this->image_path);
    }

    /*
    |--------------------------------------------------------------------------
    | RELATIONS
    |--------------------------------------------------------------------------
    */

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function orders()
    {
        return $this->belongsToMany(Order::class, 'order_product')
            ->withPivot('quantity');
    }

    public function orderProducts()
    {
        return $this->hasMany(OrderProduct::class, 'product_id');
    }

    public function addOns()
    {
        return $this->belongsToMany(AddOn::class, 'product_add_on');
    }

    public function restaurantStatuses()
    {
        return $this->hasMany(
            RestaurantProductStatus::class,
            'product_id'
        );
    }

    public function restaurants()
    {
        return $this->belongsToMany(Restaurant::class, 'restaurant_product_status')
            ->withPivot('is_available', 'price_delivery', 'price_takeaway')
            ->withTimestamps();
    }

    /*
    |--------------------------------------------------------------------------
    | DOSTUPNOST PROIZVODA PO LOKALU
    |--------------------------------------------------------------------------
    */
    public function isAvailableForCurrentRestaurant(): bool
    {
        $restaurantId = session('restaurant_id');

        if (! $restaurantId) {
            return true;
        }

        $status = RestaurantProductStatus::where('product_id', $this->id)
            ->where('restaurant_id', $restaurantId)
            ->first();

        if (! $status) {
            return true;
        }

        return (bool) $status->is_available;
    }
}
