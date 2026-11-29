<?php

namespace App\Models;

use App\Services\PriceService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    /**
     * Prihvaćene porudžbine – jedine koje ulaze u promet i prosečnu vrednost (dashboard, grafikon, istorija).
     * Na čekanju (primljena), odbijene (rejected) i otkazane (Otkazana) se nikad ne računaju.
     *
     * @var list<string>
     */
    public const REVENUE_STATUSES = ['u_pripremi', 'dostavlja_se', 'zavrsena'];

    /**
     * Odbijene porudžbine (admin odbio).
     *
     * @var list<string>
     */
    public const REJECTED_STATUSES = ['rejected'];

    /**
     * Otkazane porudžbine (stari podaci imaju oba zapisa).
     *
     * @var list<string>
     */
    public const CANCELLED_STATUSES = ['Otkazana', 'otkazana'];

    /**
     * Samo porudžbine koje se računaju u promet.
     */
    public function scopeCountedInRevenue($query)
    {
        return $query->whereIn($query->qualifyColumn('status'), self::REVENUE_STATUSES);
    }

    protected $fillable = [
        'user_id',
        'restaurant_id',
        'status',
        'total_price',
        'delivery_info',
        'order_type',
        'delivery_zone',
        'delivery_price',
        'cutlery',
    ];

    protected $casts = [
        'delivery_info' => 'array',
    ];

    /* ================= RELACIJE ================= */

    public function orderProducts()
    {
        return $this->hasMany(OrderProduct::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function restaurant()
    {
        return $this->belongsTo(Restaurant::class);
    }

    /* ================= LOGIKA ================= */

    /**
     * Ukupna cena porudžbine (stavke + dostava).
     *
     * Stavke sa sačuvanom cenom (line_total) koriste tu cenu. Za stavke bez nje
     * cena se računa kroz PriceService za lokal i tip ove porudžbine (bez sesije).
     */
    public function calculateTotalPrice(): float
    {
        $this->loadMissing('orderProducts.product');

        $priceService = app(PriceService::class);
        $total = 0.0;

        foreach ($this->orderProducts as $item) {
            if ($item->hasStoredPrice()) {
                $total += (float) $item->line_total;

                continue;
            }

            if (! $item->product) {
                continue;
            }

            $total += $priceService->lineTotal(
                $item->product,
                $this->restaurant_id ? (int) $this->restaurant_id : null,
                $this->order_type ?? PriceService::ORDER_TYPE_DELIVERY,
                is_array($item->details) ? $item->details : [],
                (int) $item->quantity
            );
        }

        if ($this->order_type === PriceService::ORDER_TYPE_DELIVERY) {
            $total += (float) ($this->delivery_price ?? 0);
        }

        return $total;
    }
}
