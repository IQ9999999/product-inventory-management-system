<?php

namespace Tests\Feature\Resources;

use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class ProductResourceShapeTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private static int $skuSequence = 0;

    public function test_product_resource_includes_category_and_exact_supplier_set(): void
    {
        $this
            ->forAll(

                Set::sequence(Set::of(true, false))->between(0, 8),

                Set::integers()->between(0, 40),

                Set::integers()->between(1, 99999999),
            )
            ->take(100)
            ->then(function (array $attachMask, int $stockQuantity, int $priceCents): void {

                Product::query()->forceDelete();
                Supplier::query()->forceDelete();

                $category = Category::factory()->create();

                $product = Product::factory()->create([
                    'category_id'    => $category->id,
                    'stock_quantity' => $stockQuantity,

                    'price'          => number_format($priceCents / 100, 2, '.', ''),
                    'sku'            => 'PROP11-'.(++self::$skuSequence),
                ]);

                $expectedSupplierIds = [];
                foreach ($attachMask as $shouldAttach) {
                    $supplier = Supplier::factory()->create();
                    if ($shouldAttach) {
                        $expectedSupplierIds[] = $supplier->id;
                    }
                }
                $product->suppliers()->sync($expectedSupplierIds);

                $request = request();

                $rendered = (new ProductResource(
                    $product->load(['category', 'suppliers'])
                ))->toArray($request);

                $this->assertArrayHasKey('category', $rendered, 'Resource must include a category.');
                $categoryArray = $rendered['category']->resolve($request);
                $this->assertSame(
                    $category->id,
                    $categoryArray['id'],
                    "Resource category id must equal the product's category_id."
                );

                $this->assertArrayHasKey('suppliers', $rendered, 'Resource must include suppliers.');
                $suppliersArray = $rendered['suppliers']->resolve($request);
                $this->assertIsArray($suppliersArray, 'suppliers must render as an array.');

                $actualSupplierIds = array_column($suppliersArray, 'id');

                if ($expectedSupplierIds === []) {

                    $this->assertSame(
                        [],
                        $suppliersArray,
                        'suppliers must be an empty array when none are associated.'
                    );
                }

                $expectedSorted = $expectedSupplierIds;
                $actualSorted   = $actualSupplierIds;
                sort($expectedSorted);
                sort($actualSorted);
                $this->assertSame(
                    $expectedSorted,
                    $actualSorted,
                    'Rendered supplier ids must be exactly the attached supplier ids.'
                );
                $this->assertCount(
                    count($expectedSupplierIds),
                    $suppliersArray,
                    'No duplicate or missing suppliers in the rendered set.'
                );

                $this->assertMatchesRegularExpression(
                    '/^\d+\.\d{2}$/',
                    $rendered['price'],
                    'price must be a 2-decimal string.'
                );
                $this->assertContains(
                    $rendered['stock_level'],
                    ['in_stock', 'low_stock', 'out_of_stock'],
                    'stock_level must be one of the three defined states.'
                );
            });
    }
}
