<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ProductService
{
    public function __construct(
        private readonly ProductCacheService $cache,
    ) {
    }

    public function list(ProductFilter $filter, int $page, int $perPage = 15): LengthAwarePaginator
    {
        $cacheKey = 'products:list:' . sha1(
            $filter->cacheKeyFragment() . '|' . $page . '|' . $perPage
        );

        return $this->cache->safeRemember($cacheKey, function () use ($filter, $page, $perPage): LengthAwarePaginator {
            $query = Product::query()->with(['category', 'suppliers']);

            if ($filter->categoryId !== null) {
                $query->where('category_id', $filter->categoryId);
            }

            if ($filter->minPrice !== null) {
                $query->where('price', '>=', $filter->minPrice);
            }

            if ($filter->maxPrice !== null) {
                $query->where('price', '<=', $filter->maxPrice);
            }

            if ($filter->stockLevel !== null) {
                $query->stockLevel($filter->stockLevel);
            }

            return $query->orderBy('id')->paginate($perPage, ['*'], 'page', $page);
        });
    }

    public function create(array $attributes, array $supplierIds = []): Product
    {
        $product = DB::transaction(function () use ($attributes, $supplierIds): Product {
            $product = Product::create($attributes);
            $product->suppliers()->sync($supplierIds);

            return $product;
        });

        $this->cache->flush();

        return $product->load(['category', 'suppliers']);
    }

    public function update(Product $product, array $attributes, ?array $supplierIds = null): Product
    {
        DB::transaction(function () use ($product, $attributes, $supplierIds): void {
            $product->fill($attributes)->save();

            if ($supplierIds !== null) {
                $product->suppliers()->sync($supplierIds);
            }
        });

        $this->cache->flush();

        return $product->refresh()->load(['category', 'suppliers']);
    }

    public function delete(Product $product): void
    {
        $product->delete();

        $this->cache->flush();
    }
}
