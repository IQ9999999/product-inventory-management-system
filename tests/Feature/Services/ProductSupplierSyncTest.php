<?php

namespace Tests\Feature\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class ProductSupplierSyncTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private const POOL_SIZE = 6;

    private static int $skuSequence = 0;

    private array $supplierPool = [];

    private int $categoryId;

    public function test_supplier_synchronization_yields_exact_target_set_and_is_idempotent(): void
    {
        $this->categoryId = Category::factory()->create()->id;

        $this->supplierPool = Supplier::factory()
            ->count(self::POOL_SIZE)
            ->create()
            ->pluck('id')
            ->all();

        $service = app(ProductService::class);

        $maxMask = (1 << self::POOL_SIZE) - 1;

        $this
            ->forAll(

                Set::integers()->between(0, $maxMask),

                Set::integers()->between(0, $maxMask),
            )
            ->take(120)
            ->then(function (int $initialMask, int $targetMask) use ($service): void {
                $initialIds = $this->subsetForMask($initialMask);
                $targetIds = $this->subsetForMask($targetMask);

                $product = Product::factory()->create([
                    'category_id' => $this->categoryId,
                    'sku' => 'PROP12-' . (++self::$skuSequence),
                ]);
                $product->suppliers()->sync($initialIds);

                $service->update($product, [], $targetIds);

                $this->assertSame(
                    $this->sortedUnique($targetIds),
                    $this->currentSupplierIds($product->id),
                    'After syncing, the supplier set must equal exactly the target set '
                    . '(order-independent). initialMask=' . $initialMask
                    . ', targetMask=' . $targetMask . '.'
                );

                $pivotBefore = $this->pivotRows($product->id);

                $service->update($product, [], $targetIds);

                $this->assertSame(
                    $this->sortedUnique($targetIds),
                    $this->currentSupplierIds($product->id),
                    'A second sync with the same target must leave the supplier set unchanged.'
                );

                $this->assertEquals(
                    $pivotBefore,
                    $this->pivotRows($product->id),
                    'A second sync with the same target must not churn pivot rows '
                    . '(no spurious detach/reattach).'
                );
            });
    }

    private function subsetForMask(int $mask): array
    {
        $ids = [];
        foreach ($this->supplierPool as $index => $supplierId) {
            if (($mask & (1 << $index)) !== 0) {
                $ids[] = $supplierId;
            }
        }

        return $ids;
    }

    private function currentSupplierIds(int $productId): array
    {
        $ids = Product::query()
            ->findOrFail($productId)
            ->suppliers()
            ->pluck('suppliers.id')
            ->all();

        return $this->sortedUnique($ids);
    }

    private function pivotRows(int $productId): array
    {
        $rows = DB::table('product_supplier')
            ->where('product_id', $productId)
            ->orderBy('supplier_id')
            ->pluck('created_at', 'supplier_id')
            ->all();

        return $rows;
    }

    private function sortedUnique(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }
}
