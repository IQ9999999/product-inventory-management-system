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

class ProductSoftDeleteTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private const PER_PAGE = 15;

    private static int $skuSequence = 0;

    public function test_soft_delete_retains_the_record_and_excludes_it_from_default_queries(): void
    {

        $categoryId = Category::factory()->create()->id;

        $service = app(ProductService::class);
        $cache = app(ProductCacheService::class);

        $this
            ->forAll(

                Set::integers()->between(1, 40),

                Set::integers()->between(0, 39),
            )
            ->take(100)
            ->then(function (int $datasetSize, int $deleteSeed) use ($categoryId, $service, $cache): void {

                Product::query()->forceDelete();
                $cache->flush();

                $ids = [];
                for ($i = 0; $i < $datasetSize; $i++) {
                    $product = Product::factory()->create([
                        'category_id'    => $categoryId,
                        'price'          => number_format(($i + 1) * 1.25, 2, '.', ''),
                        'stock_quantity' => $i,
                        'sku'            => 'PROP10-'.(++self::$skuSequence),
                    ]);
                    $ids[] = $product->id;
                }

                $deleteIndex = $deleteSeed % $datasetSize;
                $deletedId = $ids[$deleteIndex];
                $survivingIds = array_values(array_filter(
                    $ids,
                    fn (int $id): bool => $id !== $deletedId,
                ));

                $this->assertNotNull(
                    Product::find($deletedId),
                    'The target product must be active before deletion.'
                );

                $service->delete(Product::findOrFail($deletedId));

                $trashed = Product::withTrashed()->find($deletedId);
                $this->assertNotNull(
                    $trashed,
                    'A soft-deleted product must be retained and visible to a trashed query.'
                );
                $this->assertNotNull(
                    $trashed->deleted_at,
                    'Soft delete must set a non-null deleted_at timestamp.'
                );

                $this->assertNull(
                    Product::find($deletedId),
                    'The default scope must exclude a soft-deleted product (single retrieval).'
                );

                $total = $survivingIds === [] ? 0 : count($survivingIds);
                $expectedLastPage = $total === 0 ? 1 : (int) ceil($total / self::PER_PAGE);

                $listedIds = [];
                for ($p = 1; $p <= $expectedLastPage; $p++) {
                    $pageResult = $service->list(new ProductFilter(), $p, self::PER_PAGE);

                    foreach ($pageResult->items() as $item) {
                        $listedIds[] = $item->id;
                    }
                }

                $this->assertNotContains(
                    $deletedId,
                    $listedIds,
                    'A soft-deleted product must be excluded from the default product list.'
                );

                $expectedSorted = $survivingIds;
                $listedSorted = $listedIds;
                sort($expectedSorted);
                sort($listedSorted);
                $this->assertSame(
                    $expectedSorted,
                    $listedSorted,
                    'Every surviving active product must remain in the default list exactly once.'
                );

                $page = $service->list(new ProductFilter(), 1, self::PER_PAGE);
                $this->assertSame(
                    $total,
                    $page->total(),
                    'List pagination total must exclude the soft-deleted product.'
                );
            });
    }
}
