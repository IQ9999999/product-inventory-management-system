<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

class Product extends Model
{

    use HasFactory;
    use SoftDeletes;

    protected $table = 'products';

    protected $fillable = [
        'name',
        'description',
        'price',
        'stock_quantity',
        'sku',
        'category_id',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock_quantity' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'product_supplier')
            ->withTimestamps();
    }

    public function scopeStockLevel(Builder $query, string $state): Builder
    {
        $threshold = config('inventory.low_stock_threshold', 10);

        return match ($state) {
            'in_stock' => $query->where('stock_quantity', '>', $threshold),
            'low_stock' => $query->where('stock_quantity', '>', 0)
                ->where('stock_quantity', '<=', $threshold),
            'out_of_stock' => $query->where('stock_quantity', '=', 0),
            default => throw new InvalidArgumentException("Invalid stock state: {$state}"),
        };
    }

    protected function formattedPrice(): Attribute
    {
        return Attribute::get(
            fn (): string => number_format((float) $this->price, 2, '.', '')
        );
    }

    protected function sku(): Attribute
    {
        return Attribute::set(function (?string $value): string {
            $normalized = strtoupper(trim((string) $value));

            if ($normalized === '') {
                throw new InvalidArgumentException('SKU is required.');
            }

            return $normalized;
        });
    }
}
