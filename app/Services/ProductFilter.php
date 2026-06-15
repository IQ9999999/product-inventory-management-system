<?php

namespace App\Services;

final class ProductFilter
{
    public function __construct(
        public readonly ?int $categoryId = null,
        public readonly ?float $minPrice = null,
        public readonly ?float $maxPrice = null,
        public readonly ?string $stockLevel = null,
    ) {
    }

    public static function fromArray(array $validated): self
    {
        return new self(
            categoryId: isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            minPrice: isset($validated['min_price']) ? (float) $validated['min_price'] : null,
            maxPrice: isset($validated['max_price']) ? (float) $validated['max_price'] : null,
            stockLevel: $validated['stock_level'] ?? null,
        );
    }

    public function cacheKeyFragment(): string
    {
        $parts = [
            'category_id=' . ($this->categoryId ?? ''),
            'min_price=' . ($this->minPrice !== null ? $this->normalizePrice($this->minPrice) : ''),
            'max_price=' . ($this->maxPrice !== null ? $this->normalizePrice($this->maxPrice) : ''),
            'stock_level=' . ($this->stockLevel ?? ''),
        ];

        return implode('|', $parts);
    }

    private function normalizePrice(float $price): string
    {
        return number_format($price, 2, '.', '');
    }
}
