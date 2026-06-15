<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductRetrievalTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_show_returns_product_with_category_and_suppliers(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $category = Category::factory()->create();
        $suppliers = Supplier::factory()->count(2)->create();

        $product = Product::factory()->create(['category_id' => $category->id]);
        $product->suppliers()->sync($suppliers->pluck('id')->all());

        $response = $this->getJson("/api/products/{$product->id}");

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.sku', $product->sku)
            ->assertJsonPath('data.category.id', $category->id);

        $this->assertIsArray($response->json('data.category'));
        $this->assertNotNull($response->json('data.category'));

        $returnedSupplierIds = collect($response->json('data.suppliers'))
            ->pluck('id')
            ->sort()
            ->values()
            ->all();
        $expectedSupplierIds = $suppliers->pluck('id')->sort()->values()->all();

        $this->assertSame($expectedSupplierIds, $returnedSupplierIds);
    }

    public function test_authenticated_show_returns_empty_suppliers_array_when_none_associated(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $product = Product::factory()->create();

        $response = $this->getJson("/api/products/{$product->id}");

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $product->id);

        $this->assertSame([], $response->json('data.suppliers'));
        $this->assertNotNull($response->json('data.category'));
    }

    public function test_show_nonexistent_id_returns_404_with_message(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/products/999999999');

        $response
            ->assertNotFound()
            ->assertJsonStructure(['message']);

        $this->assertNull($response->json('data'));
    }

    public function test_show_soft_deleted_product_returns_404(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $product = Product::factory()->create();
        $deletedId = $product->id;
        $product->delete();

        $response = $this->getJson("/api/products/{$deletedId}");

        $response
            ->assertNotFound()
            ->assertJsonStructure(['message']);

        $this->assertNull($response->json('data'));
    }

    public function test_show_malformed_id_returns_404(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/products/abc');

        $response->assertNotFound();
    }
}
