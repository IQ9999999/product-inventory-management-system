<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_valid_create_returns_201_with_resource_and_persists(): void
    {

        Sanctum::actingAs(User::factory()->create());

        $category = Category::factory()->create();
        $suppliers = Supplier::factory()->count(2)->create();
        $supplierIds = $suppliers->pluck('id')->all();

        $payload = [
            'name'           => 'Wireless Keyboard',
            'description'    => 'A compact mechanical keyboard.',
            'price'          => 129.9,
            'stock_quantity' => 42,
            'sku'            => '  kbd-001  ',
            'category_id'    => $category->id,
            'supplier_ids'   => $supplierIds,
        ];

        $response = $this->postJson('/api/products', $payload);

        $response->assertCreated();

        $response
            ->assertJsonPath('data.name', 'Wireless Keyboard')
            ->assertJsonPath('data.price', '129.90')
            ->assertJsonPath('data.stock_quantity', 42)
            ->assertJsonPath('data.sku', 'KBD-001')
            ->assertJsonPath('data.category.id', $category->id)
            ->assertJsonPath('data.category.name', $category->name)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'description',
                    'price',
                    'stock_quantity',
                    'sku',
                    'stock_level',
                    'category' => ['id', 'name'],
                    'suppliers' => [['id', 'name']],
                    'created_at',
                    'updated_at',
                ],
            ]);

        $productId = $response->json('data.id');
        $this->assertIsInt($productId);
        $this->assertGreaterThan(0, $productId);

        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $response->json('data.price'));

        $returnedSupplierIds = collect($response->json('data.suppliers'))->pluck('id')->sort()->values()->all();
        sort($supplierIds);
        $this->assertSame($supplierIds, $returnedSupplierIds);

        $this->assertDatabaseHas('products', [
            'id'             => $productId,
            'name'           => 'Wireless Keyboard',
            'price'          => '129.90',
            'stock_quantity' => 42,
            'sku'            => 'KBD-001',
            'category_id'    => $category->id,
        ]);

        foreach ($supplierIds as $supplierId) {
            $this->assertDatabaseHas('product_supplier', [
                'product_id'  => $productId,
                'supplier_id' => $supplierId,
            ]);
        }

        $this->assertSame(1, Product::count());
    }
}
