<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_delete_soft_deletes_product_and_returns_204(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'sku' => 'DEL-TEST-0001',
        ]);

        $response = $this->deleteJson("/api/products/{$product->id}");

        $response->assertNoContent();

        $this->assertSoftDeleted('products', ['id' => $product->id]);
    }

    public function test_soft_deleted_product_is_excluded_from_list_and_returns_404_on_show(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $category = Category::factory()->create();

        $deleted = Product::factory()->create([
            'category_id' => $category->id,
            'sku' => 'DEL-TEST-0002',
        ]);
        $survivor = Product::factory()->create([
            'category_id' => $category->id,
            'sku' => 'DEL-TEST-0003',
        ]);

        $this->deleteJson("/api/products/{$deleted->id}")->assertNoContent();

        $this->assertSoftDeleted('products', ['id' => $deleted->id]);
        $this->assertNotNull(Product::withTrashed()->find($deleted->id));

        $listResponse = $this->getJson('/api/products');
        $listResponse->assertOk();

        $listedIds = collect($listResponse->json('data'))->pluck('id')->all();
        $this->assertNotContains($deleted->id, $listedIds);
        $this->assertContains($survivor->id, $listedIds);

        $this->getJson("/api/products/{$deleted->id}")->assertNotFound();
    }
}
