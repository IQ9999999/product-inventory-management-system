<?php

namespace Tests\Feature\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_populates_required_volumes_with_valid_references(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThanOrEqual(5, Category::count(), 'Expected at least 5 categories.');
        $this->assertGreaterThanOrEqual(10, Supplier::count(), 'Expected at least 10 suppliers.');
        $this->assertGreaterThanOrEqual(20, Product::count(), 'Expected at least 20 products.');

        $validCategoryIds = Category::pluck('id')->all();
        $validSupplierIds = Supplier::pluck('id')->all();

        Product::with('suppliers')->get()->each(function (Product $product) use ($validCategoryIds, $validSupplierIds): void {
            $this->assertNotNull(
                $product->category_id,
                "Product #{$product->id} must have a non-null category_id."
            );
            $this->assertContains(
                $product->category_id,
                $validCategoryIds,
                "Product #{$product->id} references a category that does not exist."
            );

            $this->assertGreaterThanOrEqual(
                1,
                $product->suppliers->count(),
                "Product #{$product->id} must be associated with at least one supplier."
            );

            foreach ($product->suppliers as $supplier) {
                $this->assertContains(
                    $supplier->id,
                    $validSupplierIds,
                    "Product #{$product->id} references a supplier that does not exist."
                );
            }
        });
    }

    public function test_seeding_products_without_categories_aborts_with_no_partial_inserts(): void
    {

        Supplier::factory()->count(3)->create();

        $this->assertSame(0, Category::count(), 'Precondition: no categories should exist.');
        $this->assertSame(0, Product::count(), 'Precondition: no products should exist.');

        $seeder = $this->productSeeder();

        try {
            $seeder->seedProductsForTest();
            $this->fail('Expected a RuntimeException when seeding products without categories.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsStringIgnoringCase(
                'categor',
                $e->getMessage(),
                'The error should describe the missing category reference.'
            );
        }

        $this->assertSame(
            0,
            Product::count(),
            'Aborted seeding must leave no partial product rows.'
        );
    }

    public function test_seeding_products_without_suppliers_aborts_with_no_partial_inserts(): void
    {

        Category::factory()->count(3)->create();

        $this->assertSame(0, Supplier::count(), 'Precondition: no suppliers should exist.');
        $this->assertSame(0, Product::count(), 'Precondition: no products should exist.');

        $seeder = $this->productSeeder();

        try {
            $seeder->seedProductsForTest();
            $this->fail('Expected a RuntimeException when seeding products without suppliers.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsStringIgnoringCase(
                'supplier',
                $e->getMessage(),
                'The error should describe the missing supplier reference.'
            );
        }

        $this->assertSame(
            0,
            Product::count(),
            'Aborted seeding must leave no partial product rows.'
        );
    }

    private function productSeeder(): DatabaseSeeder
    {
        return new class extends DatabaseSeeder
        {
            public function seedProductsForTest(): void
            {
                $this->seedProducts();
            }
        };
    }
}
