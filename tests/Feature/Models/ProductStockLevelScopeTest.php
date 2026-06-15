<?php

namespace Tests\Feature\Models;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class ProductStockLevelScopeTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private static int $skuSequence = 0;

    public function test_stock_level_scope_partitions_products_correctly(): void
    {

        $categoryId = Category::factory()->create()->id;

        $this
            ->forAll(

                Set::integers()->between(1, 50),

                Set::sequence(Set::integers()->between(0, 120))->between(1, 8),
            )
            ->take(100)
            ->then(function (int $threshold, array $quantities) use ($categoryId): void {

                Product::query()->forceDelete();

                config(['inventory.low_stock_threshold' => $threshold]);

                $allQuantities = array_merge(
                    [0, 1, $threshold, $threshold + 1],
                    $quantities,
                );

                $quantityById = [];
                foreach ($allQuantities as $quantity) {
                    $product = Product::factory()->create([
                        'category_id' => $categoryId,
                        'stock_quantity' => $quantity,
                        'sku' => 'PROP7-'.(++self::$skuSequence),
                    ]);
                    $quantityById[$product->id] = $quantity;
                }

                $inStock = Product::stockLevel('in_stock')->pluck('id')->all();
                $lowStock = Product::stockLevel('low_stock')->pluck('id')->all();
                $outOfStock = Product::stockLevel('out_of_stock')->pluck('id')->all();
                $allIds = array_keys($quantityById);

                $this->assertEmpty(
                    array_intersect($inStock, $lowStock),
                    'in_stock and low_stock scopes must be disjoint.'
                );
                $this->assertEmpty(
                    array_intersect($inStock, $outOfStock),
                    'in_stock and out_of_stock scopes must be disjoint.'
                );
                $this->assertEmpty(
                    array_intersect($lowStock, $outOfStock),
                    'low_stock and out_of_stock scopes must be disjoint.'
                );

                $union = array_merge($inStock, $lowStock, $outOfStock);
                sort($union);
                $expectedAll = $allIds;
                sort($expectedAll);
                $this->assertSame(
                    $expectedAll,
                    $union,
                    'The three scopes together must cover every product exactly once.'
                );

                foreach ($quantityById as $id => $quantity) {
                    $expectedState = $this->expectedState($quantity, $threshold);

                    $this->assertSame(
                        $expectedState === 'in_stock',
                        in_array($id, $inStock, true),
                        "Product (qty={$quantity}, threshold={$threshold}) in_stock membership mismatch."
                    );
                    $this->assertSame(
                        $expectedState === 'low_stock',
                        in_array($id, $lowStock, true),
                        "Product (qty={$quantity}, threshold={$threshold}) low_stock membership mismatch."
                    );
                    $this->assertSame(
                        $expectedState === 'out_of_stock',
                        in_array($id, $outOfStock, true),
                        "Product (qty={$quantity}, threshold={$threshold}) out_of_stock membership mismatch."
                    );
                }
            });
    }

    private function expectedState(int $quantity, int $threshold): string
    {
        if ($quantity === 0) {
            return 'out_of_stock';
        }

        if ($quantity <= $threshold) {
            return 'low_stock';
        }

        return 'in_stock';
    }
}
