<?php

namespace Tests\Feature\Services;

use App\Models\Category;
use App\Models\Product;
use App\Services\ProductCacheService;
use App\Services\ProductFilter;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class ProductPriceRangeFilterTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private const PER_PAGE = 15;

    private static int $skuSequence = 0;

    public function test_price_range_filter_returns_only_in_range_products(): void
    {

        $categoryId = Category::factory()->create()->id;

        $service = app(ProductService::class);
        $cache = app(ProductCacheService::class);

        $this
            ->forAll(

                Set::sequence(Set::integers()->between(1, 200000))->between(0, 35),

                Set::integers()->between(1, 200000),
                Set::integers()->between(1, 200000),

                Set::integers()->between(0, 3),
            )
            ->take(100)
            ->then(function (array $priceCents, int $boundA, int $boundB, int $snapMode) use ($categoryId, $service, $cache): void {

                Product::query()->forceDelete();
                $cache->flush();

                $idCents = [];
                foreach ($priceCents as $cents) {
                    $product = Product::factory()->create([
                        'category_id'    => $categoryId,
                        'price'          => number_format($cents / 100, 2, '.', ''),
                        'stock_quantity' => 1,
                        'sku'            => 'PROP6-'.(++self::$skuSequence),
                    ]);
                    $idCents[$product->id] = $cents;
                }

                $minCents = min($boundA, $boundB);
                $maxCents = max($boundA, $boundB);

                if ($snapMode !== 0 && $idCents !== []) {
                    $existing = array_values($idCents);
                    if ($snapMode === 1 || $snapMode === 3) {
                        $minCents = $existing[array_rand($existing)];
                    }
                    if ($snapMode === 2 || $snapMode === 3) {
                        $maxCents = $existing[array_rand($existing)];
                    }

                    if ($minCents > $maxCents) {
                        [$minCents, $maxCents] = [$maxCents, $minCents];
                    }
                }

                $minPrice = $minCents / 100;
                $maxPrice = $maxCents / 100;

                $expectedIds = [];
                foreach ($idCents as $id => $cents) {
                    if ($cents >= $minCents && $cents <= $maxCents) {
                        $expectedIds[] = $id;
                    }
                }

                $filter = new ProductFilter(minPrice: $minPrice, maxPrice: $maxPrice);

                $first = $service->list($filter, 1, self::PER_PAGE);
                $lastPage = $first->lastPage();

                $collectedIds = [];
                for ($p = 1; $p <= $lastPage; $p++) {
                    $pageResult = $service->list($filter, $p, self::PER_PAGE);

                    $this->assertLessThanOrEqual(
                        self::PER_PAGE,
                        $pageResult->count(),
                        'Every page must contain at most '.self::PER_PAGE.' products.'
                    );

                    foreach ($pageResult->items() as $item) {

                        $itemCents = (int) round(((float) $item->price) * 100);

                        $this->assertGreaterThanOrEqual(
                            $minCents,
                            $itemCents,
                            "Returned product {$item->id} price {$item->price} is below the minimum bound."
                        );
                        $this->assertLessThanOrEqual(
                            $maxCents,
                            $itemCents,
                            "Returned product {$item->id} price {$item->price} is above the maximum bound."
                        );

                        $collectedIds[] = $item->id;
                    }
                }

                $this->assertCount(
                    count($collectedIds),
                    array_unique($collectedIds),
                    'No product may appear on more than one page of the filtered result.'
                );

                $expectedSorted = $expectedIds;
                $collectedSorted = $collectedIds;
                sort($expectedSorted);
                sort($collectedSorted);

                $this->assertSame(
                    $expectedSorted,
                    $collectedSorted,
                    'The filtered result must contain exactly the active products whose '
                    .'price is within ['.number_format($minPrice, 2, '.', '').', '
                    .number_format($maxPrice, 2, '.', '').'] inclusive.'
                );
            });
    }
}
