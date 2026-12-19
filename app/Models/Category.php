<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    protected $table = 'categories';

    protected $fillable = [
        'name',
        'slug',
        'image',
        'is_active',
        'sort_order',
    ];

    /**
     * Nova kategorija je aktivna i ide na kraj jelovnika dok editor ne promeni redosled.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Samo kategorije koje se prikazuju na jelovniku i mogu da se naruče.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_active'), true);
    }

    /**
     * Redosled na jelovniku (sort_order, pa ID).
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy($query->qualifyColumn('sort_order'))->orderBy($query->qualifyColumn('id'));
    }

    /**
     * Veza sa proizvodima
     */
    public function products()
    {
        return $this->hasMany(Product::class);
    }

    /**
     * VEZA SA DODACIMA (NOVO)
     */
    public function addOns()
    {
        return $this->belongsToMany(AddOn::class, 'category_add_on');
    }
}
