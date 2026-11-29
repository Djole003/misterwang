<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Restaurant extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'image_path',
        'is_active',
        'charges_delivery',
    ];

    /**
     * Nov lokal ne naplaćuje dostavu dok admin to ne uključi.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'charges_delivery' => false,
    ];

    protected function casts(): array
    {
        return [
            // Da li lokal naplaćuje cenu dostave iz zone (ranije config/ordering.php)
            'charges_delivery' => 'boolean',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | RELATIONS
    |--------------------------------------------------------------------------
    */

    public function contact()
    {
        return $this->hasOne(RestaurantContact::class);
    }

    public function openingHours()
    {
        return $this->hasMany(RadnoVreme::class);
    }

    public function deliveryZones()
    {
        return $this->hasMany(DeliveryZone::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'restaurant_product_status')
            ->withPivot('is_available', 'price_delivery', 'price_takeaway')
            ->withTimestamps();
    }

    /*
    |--------------------------------------------------------------------------
    | BUSINESS LOGIC
    |--------------------------------------------------------------------------
    */

    public function isOpen()
    {
        // ADMIN ima glavnu kontrolu
        if (! $this->is_active) {
            return false;
        }

        // ako je aktivan → radi
        return true;
    }
}
