<?php

namespace Tests\Feature\Caching;

use App\Models\Category;
use App\Models\Product;
use App\Services\ProductFilter;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductCacheTest extends TestCase
{
    use RefreshDatabase;

    private ProductService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ProductService::class);
    }

    private function countProductQueries(array $log): int
    {
        return collect($log)
            ->filter(fn (array $entry): bool => str_contains(
                strtolower((string) ($entry['query'] ?? '')),
                'from `products`'
            ))
            ->count();
    }

    public function test_identical_request_is_served_from_cache_without_querying_the_database(): void
    {
        $category = Category::factory()->create();
        Product::factory()->count(3)->create(['category_id' => $category->id]);

        $filter = new ProductFilter(categoryId: $category->id);

        DB::enableQueryLog();
        $first = $this->service->list($filter, 1, 15);
        $firstLog = DB::getQueryLog();

        $this->assertGreaterThan(
            0,
            $this->countProductQueries($firstLog),
            'The first (cache-priming) list() must query the products table.'
        );
        $this->assertSame(3, $first->total());

        DB::flushQueryLog();
        $second = $this->service->list($filter, 1, 15);
        $secondLog = DB::getQueryLog();

        $this->assertSame(
            0,
            $this->countProductQueries($secondLog),
            'A second identical list() must be served from cache with zero product SELECTs.'
        );

        $this->assertSame($first->total(), $second->total());
        $this->assertSame(
            collect($first->items())->pluck('id')->all(),
            collect($second->items())->pluck('id')->all()
        );

        DB::disableQueryLog();
    }

    public function test_create_invalidates_cached_list(): void
    {
        $category = Category::factory()->create();
        Product::factory()->count(2)->create(['category_id' => $category->id]);

        $filter = new ProductFilter(categoryId: $category->id);

        $before = $this->service->list($filter, 1, 15);
        $this->assertSame(2, $before->total());

        $created = $this->service->create([
            'name' => 'Freshly Created Product',
            'description' => 'Added after the list was cached.',
            'price' => '12.34',
            'stock_quantity' => 5,
            'sku' => 'CACHE-CREATE-001',
            'category_id' => $category->id,
        ]);

        $after = $this->service->list($filter, 1, 15);

        $this->assertSame(3, $after->total(), 'Cached list must be invalidated so the new total shows.');
        $this->assertContains(
            $created->id,
            collect($after->items())->pluck('id')->all(),
            'The newly created product must appear after cache invalidation.'
        );
    }

    public function test_update_invalidates_cached_list(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Original Name',
        ]);

        $filter = new ProductFilter(categoryId: $category->id);

        $before = $this->service->list($filter, 1, 15);
        $this->assertSame('Original Name', $before->items()[0]->name);

        $this->service->update($product, ['name' => 'Updated Name']);

        $after = $this->service->list($filter, 1, 15);
        $updated = collect($after->items())->firstWhere('id', $product->id);

        $this->assertSame(
            'Updated Name',
            $updated->name,
            'Cached list must be invalidated so the updated value shows.'
        );
    }

    public function test_delete_invalidates_cached_list(): void
    {
        $category = Category::factory()->create();
        $products = Product::factory()->count(3)->create(['category_id' => $category->id]);
        $victim = $products->first();

        $filter = new ProductFilter(categoryId: $category->id);

        $before = $this->service->list($filter, 1, 15);
        $this->assertSame(3, $before->total());
        $this->assertContains($victim->id, collect($before->items())->pluck('id')->all());

        $this->service->delete($victim);

        $after = $this->service->list($filter, 1, 15);

        $this->assertSame(2, $after->total(), 'Cached list must be invalidated so the deleted product is gone.');
        $this->assertNotContains(
            $victim->id,
            collect($after->items())->pluck('id')->all(),
            'The soft-deleted product must not appear after cache invalidation.'
        );
    }

    public function test_expired_entry_is_repopulated_from_the_database(): void
    {
        $ttl = (int) config('inventory.cache_ttl', 300);

        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Stale Name',
        ]);

        $filter = new ProductFilter(categoryId: $category->id);

        $primed = $this->service->list($filter, 1, 15);
        $this->assertSame('Stale Name', $primed->items()[0]->name);

        DB::table('products')->where('id', $product->id)->update(['name' => 'Fresh Name']);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $withinTtl = $this->service->list($filter, 1, 15);
        $withinTtlLog = DB::getQueryLog();

        $this->assertSame(
            0,
            $this->countProductQueries($withinTtlLog),
            'While the TTL is valid, list() must be served from cache (no product SELECTs).'
        );
        $this->assertSame(
            'Stale Name',
            $withinTtl->items()[0]->name,
            'Within the TTL the cached (stale) value must be returned.'
        );

        $this->travel($ttl + 1)->seconds();

        DB::flushQueryLog();
        $afterExpiry = $this->service->list($filter, 1, 15);
        $afterExpiryLog = DB::getQueryLog();

        $this->assertGreaterThan(
            0,
            $this->countProductQueries($afterExpiryLog),
            'After the TTL elapses, the next request must re-query the products table.'
        );
        $this->assertSame(
            'Fresh Name',
            $afterExpiry->items()[0]->name,
            'After expiry the database is re-queried and the fresh value is returned.'
        );

        DB::flushQueryLog();
        $repopulated = $this->service->list($filter, 1, 15);
        $repopulatedLog = DB::getQueryLog();

        $this->assertSame(
            0,
            $this->countProductQueries($repopulatedLog),
            'After expiry the cache must be repopulated so the next request is a cache hit.'
        );
        $this->assertSame('Fresh Name', $repopulated->items()[0]->name);

        DB::disableQueryLog();
    }
}
