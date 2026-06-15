<?php

namespace Tests\Feature\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class ProductPartialUpdateTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private const UPDATABLE = ['name', 'description', 'price', 'stock_quantity', 'sku', 'category_id'];

    private static int $skuSequence = 0;

    public function test_partial_update_preserves_omitted_attributes(): void
    {

        $categoryIds = Category::factory()->count(4)->create()->pluck('id')->all();

        $supplierIds = Supplier::factory()->count(5)->create()->pluck('id')->all();

        $service = app(ProductService::class);

        $this
            ->forAll(

                Set::of(true, false),
                Set::of(true, false),
                Set::of(true, false),
                Set::of(true, false),
                Set::of(true, false),
                Set::of(true, false),

                Set::integers()->between(1, 1_000_000),
                Set::integers()->between(1, 1_000_000),
                Set::integers()->between(1, 99_999_999_999),
                Set::integers()->between(0, 2_147_483_647),
                Set::integers()->between(0, 3),
            )
            ->take(100)
            ->then(function (
                bool $includeName,
                bool $includeDescription,
                bool $includePrice,
                bool $includeStock,
                bool $includeSku,
                bool $includeCategory,
                int $nameSeed,
                int $descSeed,
                int $priceCents,
                int $stockQuantity,
                int $categoryIndex,
            ) use ($categoryIds, $supplierIds, $service): void {

                $originalSku = 'PROP9-ORIG-'.(++self::$skuSequence);
                $original = Product::factory()->create([
                    'name'           => 'Original Name '.self::$skuSequence,
                    'description'    => 'Original description '.self::$skuSequence,
                    'price'          => '100.00',
                    'stock_quantity' => 7,
                    'sku'            => $originalSku,
                    'category_id'    => $categoryIds[0],
                ]);

                $originalSupplierSet = [$supplierIds[0], $supplierIds[1]];
                $original->suppliers()->sync($originalSupplierSet);

                $stored = Product::query()->findOrFail($original->id);
                $originalValues = [
                    'name'           => $stored->name,
                    'description'    => $stored->description,
                    'price'          => $stored->price,
                    'stock_quantity' => $stored->stock_quantity,
                    'sku'            => $stored->sku,
                    'category_id'    => $stored->category_id,
                ];
                $originalSuppliersSorted = $this->attachedSupplierIds($original->id);

                $include = [
                    'name'           => $includeName,
                    'description'    => $includeDescription,
                    'price'          => $includePrice,
                    'stock_quantity' => $includeStock,
                    'sku'            => $includeSku,
                    'category_id'    => $includeCategory,
                ];

                if (! in_array(true, $include, true)) {
                    $include['name'] = true;
                }

                $newPrice = $this->centsToDecimalString($priceCents);

                $newSkuRaw = '  prop9-upd-'.(++self::$skuSequence).'  ';
                $newSkuStored = strtoupper(trim($newSkuRaw));
                $newCategoryId = $categoryIds[$categoryIndex];

                $newValues = [
                    'name'           => 'Updated Name '.$nameSeed,
                    'description'    => 'Updated description '.$descSeed,
                    'price'          => $newPrice,
                    'stock_quantity' => $stockQuantity,
                    'sku'            => $newSkuRaw,
                    'category_id'    => $newCategoryId,
                ];

                $expectedStored = [
                    'name'           => $newValues['name'],
                    'description'    => $newValues['description'],
                    'price'          => $newPrice,
                    'stock_quantity' => $stockQuantity,
                    'sku'            => $newSkuStored,
                    'category_id'    => $newCategoryId,
                ];

                $payload = [];
                foreach (self::UPDATABLE as $attr) {
                    if ($include[$attr]) {
                        $payload[$attr] = $newValues[$attr];
                    }
                }

                $service->update($original, $payload, null);

                $reloaded = Product::query()->findOrFail($original->id);

                foreach (self::UPDATABLE as $attr) {
                    if ($include[$attr]) {
                        $this->assertSame(
                            $expectedStored[$attr],
                            $reloaded->{$attr},
                            "Included attribute '{$attr}' must take its new value."
                        );
                    } else {
                        $this->assertSame(
                            $originalValues[$attr],
                            $reloaded->{$attr},
                            "Omitted attribute '{$attr}' must retain its original value."
                        );
                    }
                }

                $this->assertSame(
                    $originalSuppliersSorted,
                    $this->attachedSupplierIds($original->id),
                    'Supplier associations must be unchanged when supplierIds is null.'
                );
            });
    }

    private function attachedSupplierIds(int $productId): array
    {
        $ids = Product::query()
            ->findOrFail($productId)
            ->suppliers()
            ->pluck('suppliers.id')
            ->all();

        sort($ids);

        return $ids;
    }

    private function centsToDecimalString(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
