<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function actAsUser(): void
    {
        Sanctum::actingAs(User::factory()->create());
    }

    public function test_valid_partial_update_returns_200_and_persists_change(): void
    {
        $this->actAsUser();

        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id'    => $category->id,
            'name'           => 'Original Name',
            'price'          => '19.99',
            'stock_quantity' => 42,
            'sku'            => 'ORIGINAL-SKU-001',
        ]);

        $payload = [
            'name'  => 'Updated Name',
            'price' => '29.95',
        ];

        $response = $this->patchJson("/api/products/{$product->id}", $payload);

        $response->assertStatus(200);
        $response->assertJsonPath('data.id', $product->id);
        $response->assertJsonPath('data.name', 'Updated Name');

        $response->assertJsonPath('data.price', '29.95');

        $response->assertJsonPath('data.stock_quantity', 42);
        $response->assertJsonPath('data.sku', 'ORIGINAL-SKU-001');

        $this->assertDatabaseHas('products', [
            'id'             => $product->id,
            'name'           => 'Updated Name',
            'price'          => '29.95',
            'stock_quantity' => 42,
            'sku'            => 'ORIGINAL-SKU-001',
        ]);
    }

    public function test_price_below_minimum_returns_422_and_leaves_row_unchanged(): void
    {
        $this->actAsUser();

        $product = Product::factory()->create([
            'name'  => 'Keep Me',
            'price' => '49.99',
        ]);

        $response = $this->patchJson("/api/products/{$product->id}", [
            'price' => '0.00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('price');

        $this->assertDatabaseHas('products', [
            'id'    => $product->id,
            'name'  => 'Keep Me',
            'price' => '49.99',
        ]);
    }

    public function test_negative_stock_quantity_returns_422_and_leaves_row_unchanged(): void
    {
        $this->actAsUser();

        $product = Product::factory()->create([
            'stock_quantity' => 17,
            'price'          => '10.00',
        ]);

        $response = $this->patchJson("/api/products/{$product->id}", [
            'stock_quantity' => -5,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('stock_quantity');

        $this->assertDatabaseHas('products', [
            'id'             => $product->id,
            'stock_quantity' => 17,
        ]);
    }

    public function test_duplicate_sku_returns_422_and_leaves_row_unchanged(): void
    {
        $this->actAsUser();

        $other = Product::factory()->create([
            'sku' => 'TAKEN-SKU-999',
        ]);

        $product = Product::factory()->create([
            'sku' => 'MINE-SKU-001',
        ]);

        $response = $this->patchJson("/api/products/{$product->id}", [

            'sku' => 'taken-sku-999',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('sku');

        $this->assertDatabaseHas('products', [
            'id'  => $product->id,
            'sku' => 'MINE-SKU-001',
        ]);

        $this->assertDatabaseHas('products', [
            'id'  => $other->id,
            'sku' => 'TAKEN-SKU-999',
        ]);
    }
}
