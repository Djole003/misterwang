<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderProduct extends Model
{
    use HasFactory;

    protected $table = 'order_product';

    protected $fillable = [
        'order_id',
        'product_id',
        'quantity',
        'details',
        'unit_price',
        'line_total',
        'price_breakdown',
    ];

    protected $casts = [
        'details' => 'array',
        'unit_price' => 'decimal:2',
        'line_total' => 'decimal:2',
        'price_breakdown' => 'array',
    ];

    /**
     * Da li stavka ima sačuvanu cenu (porudžbine pre uvođenja snimka cena je nemaju).
     */
    public function hasStoredPrice(): bool
    {
        return $this->line_total !== null;
    }

    /**
     * Nazivi dodataka: iz sačuvanog obračuna ako postoji, inače iz trenutne tabele dodataka.
     *
     * @return list<string>
     */
    public function addOnNames(): array
    {
        if (is_array($this->price_breakdown) && isset($this->price_breakdown['addons'])) {
            return array_values(array_column($this->price_breakdown['addons'], 'name'));
        }

        $addOnIds = $this->details['addons'] ?? [];

        if (empty($addOnIds) || ! is_array($addOnIds)) {
            return [];
        }

        return AddOn::whereIn('id', $addOnIds)->pluck('name')->all();
    }

    /* ========== RELACIJE ========== */

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
