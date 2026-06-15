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

class ProductCategoryFilterTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private const PER_PAGE = 15;

    private static int $skuSequence = 0;

    public function test_category_filter_returns_only_matching_products(): void
    {
        $service = app(ProductService::class);
        $cache = app(ProductCacheService::class);

        $this
            ->forAll(

                Set::integers()->between(2, 5),

                Set::sequence(Set::integers()->between(0, 20))
                    ->between(2, 5),

                Set::integers()->between(0, 100),
            )
            ->take(100)
            ->then(function (int $categoryCount, array $perCategoryCounts, int $pickSeed) use ($service, $cache): void {

                Product::query()->forceDelete();
                Category::query()->delete();
                $cache->flush();

                $categoryIds = [];
                for ($c = 0; $c < $categoryCount; $c++) {
                    $categoryIds[] = Category::factory()->create()->id;
                }

                $idsByCategory = [];
                foreach ($categoryIds as $index => $categoryId) {
                    $idsByCategory[$categoryId] = [];
                    $count = $perCategoryCounts[$index] ?? 0;

                    for ($i = 0; $i < $count; $i++) {
                        $product = Product::factory()->create([
                            'category_id'    => $categoryId,
                            'price'          => number_format(($i + 1) * 1.25, 2, '.', ''),
                            'stock_quantity' => $i,
                            'sku'            => 'PROP5-'.(++self::$skuSequence),
                        ]);
                        $idsByCategory[$categoryId][] = $product->id;
                    }
                }

                $selectedCategoryId = $categoryIds[$pickSeed % count($categoryIds)];

                $expectedIds = $idsByCategory[$selectedCategoryId];
                $expectedTotal = count($expectedIds);
                $expectedLastPage = $expectedTotal === 0 ? 1 : (int) ceil($expectedTotal / self::PER_PAGE);

                $filter = new ProductFilter(categoryId: $selectedCategoryId);

                $firstPage = $service->list($filter, 1, self::PER_PAGE);
                $this->assertSame(
                    $expectedTotal,
                    $firstPage->total(),
                    'Filtered total must equal the count of active products in the selected category.'
                );

                $collectedIds = [];
                for ($p = 1; $p <= $expectedLastPage; $p++) {
                    $pageResult = $service->list($filter, $p, self::PER_PAGE);

                    foreach ($pageResult->items() as $item) {
                        $this->assertSame(
                            $selectedCategoryId,
                            $item->category_id,
                            'Every product in the filtered result must belong to the selected category.'
                        );
                        $collectedIds[] = $item->id;
                    }
                }

                $this->assertCount(
                    count($collectedIds),
                    array_unique($collectedIds),
                    'No product may appear on more than one filtered page.'
                );

                $expectedSorted = $expectedIds;
                $collectedSorted = $collectedIds;
                sort($expectedSorted);
                sort($collectedSorted);
                $this->assertSame(
                    $expectedSorted,
                    $collectedSorted,
                    'The filtered result must contain exactly the active products of the selected category.'
                );
            });
    }
}
