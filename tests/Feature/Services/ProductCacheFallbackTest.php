<?php

namespace Tests\Feature\Services;

use App\Models\Category;
use App\Models\Product;
use App\Services\ProductCacheService;
use App\Services\ProductFilter;
use App\Services\ProductService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Mockery;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class ProductCacheFallbackTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private static int $skuSequence = 0;

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_cache_failures_fall_back_to_the_database_transparently(): void
    {
        $this
            ->forAll(

                Set::sequence(
                    Set::compose(
                        fn (int $stock, int $priceCents): array => ['stock' => $stock, 'price_cents' => $priceCents],
                        Set::integers()->between(0, 40),
                        Set::integers()->between(1, 200000),
                    ),
                )->between(1, 12),

                Set::either(Set::integers()->between(1, 200000), Set::of(null)),
                Set::either(Set::integers()->between(1, 200000), Set::of(null)),

                Set::of('in_stock', 'low_stock', 'out_of_stock', null),

                Set::of(true, false),

                Set::integers()->between(2, 5),
                Set::integers()->between(1, 4),
            )
            ->take(100)
            ->then(function (
                array $specs,
                ?int $minCents,
                ?int $maxCents,
                ?string $stockLevel,
                bool $filterByCategory,
                int $perPage,
                int $page,
            ): void {

                Product::query()->forceDelete();

                $category = Category::factory()->create();

                foreach ($specs as $spec) {
                    Product::factory()->create([
                        'category_id'    => $category->id,
                        'stock_quantity' => $spec['stock'],

                        'price'          => number_format($spec['price_cents'] / 100, 2, '.', ''),
                        'sku'            => 'PROP17-' . (++self::$skuSequence),
                    ]);
                }

                if ($minCents !== null && $maxCents !== null && $maxCents < $minCents) {
                    [$minCents, $maxCents] = [$maxCents, $minCents];
                }

                $filter = new ProductFilter(
                    categoryId: $filterByCategory ? $category->id : null,
                    minPrice: $minCents !== null ? $minCents / 100 : null,
                    maxPrice: $maxCents !== null ? $maxCents / 100 : null,
                    stockLevel: $stockLevel,
                );

                $cache = Mockery::mock(ProductCacheService::class)->makePartial();
                $cache->shouldReceive('remember')
                    ->andThrow(new RuntimeException('Simulated cache outage'));

                $service = new ProductService($cache);

                try {
                    $actual = $service->list($filter, $page, $perPage);
                } catch (Throwable $e) {
                    $this->fail(
                        'Cache failure surfaced to the caller instead of falling back: ' . $e->getMessage()
                    );
                }

                $this->assertInstanceOf(
                    LengthAwarePaginator::class,
                    $actual,
                    'list() must return a paginator even when the cache fails.'
                );

                $expected = $this->directQuery($filter, $page, $perPage);

                $this->assertSame(
                    $expected->total(),
                    $actual->total(),
                    'Fallback total must equal the direct DB query total.'
                );
                $this->assertSame(
                    $expected->lastPage(),
                    $actual->lastPage(),
                    'Fallback last_page must equal the direct DB query last_page.'
                );
                $this->assertSame(
                    $expected->currentPage(),
                    $actual->currentPage(),
                    'Fallback current_page must equal the direct DB query current_page.'
                );

                $expectedIds = collect($expected->items())->pluck('id')->all();
                $actualIds = collect($actual->items())->pluck('id')->all();
                $this->assertSame(
                    $expectedIds,
                    $actualIds,
                    'Fallback page items must be exactly those a direct DB query returns.'
                );
            });
    }

    private function directQuery(ProductFilter $filter, int $page, int $perPage): LengthAwarePaginator
    {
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
    }
}
