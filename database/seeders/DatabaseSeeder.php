<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseSeeder extends Seeder
{

    private const CATEGORY_COUNT = 5;

    private const SUPPLIER_COUNT = 10;

    private const PRODUCT_COUNT = 20;

    public function run(): void
    {

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        Category::factory()->count(self::CATEGORY_COUNT)->create();
        Supplier::factory()->count(self::SUPPLIER_COUNT)->create();

        $this->seedProducts();
    }

    protected function seedProducts(): void
    {

        $categoryIds = Category::query()->pluck('id');
        $supplierIds = Supplier::query()->pluck('id');

        if ($categoryIds->isEmpty()) {
            throw new RuntimeException(
                'Cannot seed products: no categories exist. Every product must reference an existing category. Aborting without inserting any products.'
            );
        }

        if ($supplierIds->isEmpty()) {
            throw new RuntimeException(
                'Cannot seed products: no suppliers exist. Every product must be associated with at least one existing supplier. Aborting without inserting any products.'
            );
        }

        DB::transaction(function () use ($categoryIds, $supplierIds): void {
            for ($i = 0; $i < self::PRODUCT_COUNT; $i++) {
                $categoryId = $categoryIds->random();

                $product = Product::factory()->create([
                    'category_id' => $categoryId,
                ]);

                $attachCount = min($supplierIds->count(), random_int(1, 5));
                $chosen = $supplierIds->random($attachCount);

                $product->suppliers()->attach(
                    $chosen instanceof \Illuminate\Support\Collection ? $chosen->all() : [$chosen]
                );
            }
        });
    }
}
