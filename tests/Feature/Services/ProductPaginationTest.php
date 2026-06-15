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

class ProductPaginationTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private const PER_PAGE = 15;

    private static int $skuSequence = 0;

    public function test_pagination_invariants_hold_across_any_dataset_and_page(): void
    {

        $categoryId = Category::factory()->create()->id;

        $service = app(ProductService::class);
        $cache = app(ProductCacheService::class);

        $this
            ->forAll(

                Set::integers()->between(0, 40),

                Set::integers()->between(1, 6),
            )
            ->take(100)
            ->then(function (int $datasetSize, int $requestedPage) use ($categoryId, $service, $cache): void {

                Product::query()->forceDelete();
                $cache->flush();

                $expectedIds = [];
                for ($i = 0; $i < $datasetSize; $i++) {
                    $product = Product::factory()->create([
                        'category_id'    => $categoryId,
                        'price'          => number_format(($i + 1) * 1.25, 2, '.', ''),
                        'stock_quantity' => $i,
                        'sku'            => 'PROP4-'.(++self::$skuSequence),
                    ]);
                    $expectedIds[] = $product->id;
                }

                $total = $datasetSize;
                $expectedLastPage = $total === 0 ? 1 : (int) ceil($total / self::PER_PAGE);

                $page = $service->list(new ProductFilter(), $requestedPage, self::PER_PAGE);

                $this->assertLessThanOrEqual(
                    self::PER_PAGE,
                    $page->count(),
                    "A page must contain at most ".self::PER_PAGE." products."
                );

                $this->assertSame(
                    $total,
                    $page->total(),
                    'Pagination total must equal the count of active products.'
                );

                $this->assertSame(
                    $expectedLastPage,
                    $page->lastPage(),
                    'last_page must equal max(1, ceil(total / 15)).'
                );

                $this->assertSame(
                    $requestedPage,
                    $page->currentPage(),
                    'current_page must equal the requested page (even beyond last_page).'
                );

                if ($requestedPage > $expectedLastPage) {
                    $this->assertSame(
                        0,
                        $page->count(),
                        'A page requested beyond last_page must contain no products.'
                    );
                }

                $collectedIds = [];
                for ($p = 1; $p <= $expectedLastPage; $p++) {
                    $pageResult = $service->list(new ProductFilter(), $p, self::PER_PAGE);

                    $this->assertLessThanOrEqual(
                        self::PER_PAGE,
                        $pageResult->count(),
                        "Every page must contain at most ".self::PER_PAGE." products."
                    );

                    foreach ($pageResult->items() as $item) {
                        $collectedIds[] = $item->id;
                    }
                }

                $this->assertCount(
                    count($collectedIds),
                    array_unique($collectedIds),
                    'No product may appear on more than one page.'
                );

                $expectedSorted = $expectedIds;
                $collectedSorted = $collectedIds;
                sort($expectedSorted);
                sort($collectedSorted);
                $this->assertSame(
                    $expectedSorted,
                    $collectedSorted,
                    'Concatenating all pages must yield every active product exactly once.'
                );
            });
    }
}
