<?php

namespace Tests\Feature\Requests;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class ProductInvalidAssociationTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private static int $skuSequence = 0;

    private array $categoryIds = [];

    private array $supplierIds = [];

    private int $missingCategoryId;

    private int $missingSupplierBase;

    private Product $existingProduct;

    private array $attributeSnapshot;

    private array $pivotSnapshot;

    private int $productCountSnapshot;

    public function test_invalid_associations_are_rejected_and_leave_state_unchanged(): void
    {

        $this->categoryIds = Category::factory()->count(5)->create()->pluck('id')->all();
        $this->supplierIds = Supplier::factory()->count(8)->create()->pluck('id')->all();

        $this->missingCategoryId = ((int) Category::max('id')) + 1_000;
        $this->missingSupplierBase = ((int) Supplier::max('id')) + 1_000;

        $this->existingProduct = Product::factory()->create([
            'category_id' => $this->categoryIds[0],
            'name' => 'Original Name',
            'description' => 'Original description',
            'price' => '123.45',
            'stock_quantity' => 42,
            'sku' => 'EXISTING-PROP3',
        ]);
        $this->existingProduct->suppliers()->sync([
            $this->supplierIds[0],
            $this->supplierIds[1],
        ]);

        $this->attributeSnapshot = $this->attributeSnapshot();
        $this->pivotSnapshot = $this->pivotSnapshot();
        $this->productCountSnapshot = Product::count();

        $this
            ->forAll(

                Set::of('store', 'update'),

                Set::of(true, false),

                Set::of(true, false),

                Set::integers()->between(0, 4),

                Set::integers()->between(1, 3),
            )
            ->take(120)
            ->then(function (
                string $type,
                bool $badCategory,
                bool $badSupplier,
                int $validSupplierCount,
                int $invalidSupplierCount,
            ): void {

                if (! $badCategory && ! $badSupplier) {
                    $badSupplier = true;
                }

                $payload = $this->validBaseline();

                if ($badCategory) {
                    $payload['category_id'] = $this->missingCategoryId;
                }

                if ($badSupplier) {
                    $payload['supplier_ids'] = $this->supplierIdSet(
                        $validSupplierCount,
                        $invalidSupplierCount,
                    );
                }

                $rules = $type === 'store'
                    ? (new StoreProductRequest())->rules()
                    : (new UpdateProductRequest())->rules();

                $validator = Validator::make($payload, $rules);

                $this->assertTrue(
                    $validator->fails(),
                    "Expected validation to fail (type={$type}, badCategory="
                    .var_export($badCategory, true).', badSupplier='
                    .var_export($badSupplier, true).').'
                );

                $errorKeys = $validator->errors()->keys();

                if ($badCategory) {
                    $this->assertContains(
                        'category_id',
                        $errorKeys,
                        'A nonexistent category must produce a category_id error.'
                    );
                } else {
                    $this->assertNotContains(
                        'category_id',
                        $errorKeys,
                        'A valid category must not produce a category_id error.'
                    );
                }

                $supplierErrorKeys = array_filter(
                    $errorKeys,
                    static fn (string $key): bool => str_starts_with($key, 'supplier_ids')
                );

                if ($badSupplier) {
                    $this->assertNotEmpty(
                        $supplierErrorKeys,
                        'A nonexistent supplier id must produce a supplier_ids.* error.'
                    );
                } else {
                    $this->assertEmpty(
                        $supplierErrorKeys,
                        'A fully valid supplier set must not produce a supplier_ids error.'
                    );
                }

                foreach ($errorKeys as $key) {
                    $this->assertTrue(
                        $key === 'category_id' || str_starts_with($key, 'supplier_ids'),
                        "Unexpected validation error on '{$key}'; only association "
                        .'fields should fail.'
                    );
                }

                $this->assertSame(
                    $this->productCountSnapshot,
                    Product::count(),
                    'A rejected request must not change the stored product count.'
                );
                $this->assertSame(
                    $this->attributeSnapshot,
                    $this->attributeSnapshot(),
                    "The existing product's attributes must be unchanged."
                );
                $this->assertSame(
                    $this->pivotSnapshot,
                    $this->pivotSnapshot(),
                    "The existing product's supplier associations must be unchanged."
                );
            });
    }

    private function validBaseline(): array
    {
        return [
            'name' => 'Valid Product',
            'description' => 'A valid description.',
            'price' => 100.00,
            'stock_quantity' => 50,
            'sku' => 'NOASSOC-'.(++self::$skuSequence),
            'category_id' => $this->categoryIds[0],
            'supplier_ids' => [$this->supplierIds[0], $this->supplierIds[1]],
        ];
    }

    private function supplierIdSet(int $validCount, int $invalidCount): array
    {
        $valid = array_slice($this->supplierIds, 0, min($validCount, count($this->supplierIds)));

        $invalid = [];
        for ($i = 0; $i < $invalidCount; $i++) {
            $invalid[] = $this->missingSupplierBase + $i;
        }

        return array_values(array_merge($valid, $invalid));
    }

    private function attributeSnapshot(): array
    {
        $product = Product::query()->findOrFail($this->existingProduct->id);

        return $product->only([
            'id', 'name', 'description', 'price', 'stock_quantity', 'sku', 'category_id',
        ]);
    }

    private function pivotSnapshot(): array
    {
        $ids = Product::query()
            ->findOrFail($this->existingProduct->id)
            ->suppliers()
            ->pluck('suppliers.id')
            ->all();

        sort($ids);

        return $ids;
    }
}
