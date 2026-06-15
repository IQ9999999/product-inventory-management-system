<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductFilteringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_category_filter_returns_only_that_categorys_products(): void
    {
        $target = Category::factory()->create();
        $other = Category::factory()->create();

        Product::factory()->count(3)->create(['category_id' => $target->id, 'price' => '12.00']);
        Product::factory()->count(2)->create(['category_id' => $other->id, 'price' => '12.00']);

        $response = $this->getJson('/api/products?category_id='.$target->id);

        $response->assertOk();

        $data = $response->json('data');
        $this->assertCount(3, $data, 'Only the target category products should be returned.');
        $this->assertSame(3, $response->json('meta.total'));

        foreach ($data as $product) {
            $this->assertSame(
                $target->id,
                $product['category']['id'],
                'Every returned product must belong to the filtered category.'
            );
        }
    }

    public function test_price_range_filter_returns_only_in_range_products(): void
    {
        $category = Category::factory()->create();

        Product::factory()->create(['category_id' => $category->id, 'price' => '5.00']);
        $low = Product::factory()->create(['category_id' => $category->id, 'price' => '10.00']);
        $mid = Product::factory()->create(['category_id' => $category->id, 'price' => '25.00']);
        $high = Product::factory()->create(['category_id' => $category->id, 'price' => '50.00']);
        Product::factory()->create(['category_id' => $category->id, 'price' => '100.00']);

        $response = $this->getJson('/api/products?min_price=10.00&max_price=50.00');

        $response->assertOk();

        $data = $response->json('data');
        $this->assertSame(3, $response->json('meta.total'), 'Three products fall within [10.00, 50.00].');

        $returnedIds = array_column($data, 'id');
        sort($returnedIds);
        $expectedIds = [$low->id, $mid->id, $high->id];
        sort($expectedIds);
        $this->assertSame($expectedIds, $returnedIds, 'Only the in-range products must be returned.');

        foreach ($data as $product) {
            $price = (float) $product['price'];
            $this->assertGreaterThanOrEqual(10.00, $price);
            $this->assertLessThanOrEqual(50.00, $price);
        }
    }

    public function test_stock_level_filter_returns_only_low_stock_products(): void
    {
        $category = Category::factory()->create();

        Product::factory()->create(['category_id' => $category->id, 'price' => '12.00', 'stock_quantity' => 0]);

        $lowA = Product::factory()->create(['category_id' => $category->id, 'price' => '12.00', 'stock_quantity' => 5]);
        $lowB = Product::factory()->create(['category_id' => $category->id, 'price' => '12.00', 'stock_quantity' => 10]);

        Product::factory()->create(['category_id' => $category->id, 'price' => '12.00', 'stock_quantity' => 20]);
        Product::factory()->create(['category_id' => $category->id, 'price' => '12.00', 'stock_quantity' => 50]);

        $response = $this->getJson('/api/products?stock_level=low_stock');

        $response->assertOk();

        $data = $response->json('data');
        $this->assertSame(2, $response->json('meta.total'), 'Two products are low_stock (qty 5 and 10).');

        $returnedIds = array_column($data, 'id');
        sort($returnedIds);
        $expectedIds = [$lowA->id, $lowB->id];
        sort($expectedIds);
        $this->assertSame($expectedIds, $returnedIds, 'Only low_stock products must be returned.');

        foreach ($data as $product) {
            $this->assertGreaterThan(0, $product['stock_quantity']);
            $this->assertLessThanOrEqual(10, $product['stock_quantity']);
            $this->assertSame('low_stock', $product['stock_level']);
        }
    }

    public function test_filter_matching_nothing_returns_empty_data_and_zero_total(): void
    {
        $category = Category::factory()->create();

        Product::factory()->count(4)->create(['category_id' => $category->id, 'price' => '20.00']);

        $response = $this->getJson('/api/products?min_price=999999.00&max_price=999999999.99');

        $response->assertOk();

        $this->assertSame([], $response->json('data'), 'No products should match the filter.');
        $this->assertSame(0, $response->json('meta.total'), 'meta.total must be 0 for an empty result (Req 3.9).');
        $this->assertSame(1, $response->json('meta.current_page'));
        $this->assertSame(1, $response->json('meta.last_page'));
    }

    public function test_response_has_data_and_pagination_meta_shape(): void
    {
        $category = Category::factory()->create();
        Product::factory()->count(2)->create(['category_id' => $category->id, 'price' => '20.00']);

        $response = $this->getJson('/api/products');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    ['id', 'name', 'price', 'stock_quantity', 'sku', 'stock_level', 'category'],
                ],
                'meta' => [
                    'current_page',
                    'last_page',
                    'total',
                ],
            ]);

        $this->assertSame(2, $response->json('meta.total'));
    }
}
