<?php

namespace Tests\Feature\Requests;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class ProductValidationTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private static int $skuSequence = 0;

    private int $categoryId;

    private const ABSENT_CASES = ['name_absent', 'sku_absent'];

    private const FIELD_FOR_CASE = [
        'name_absent' => 'name',
        'name_long' => 'name',
        'description_long' => 'description',
        'price_low' => 'price',
        'price_high' => 'price',
        'stock_noninteger' => 'stock_quantity',
        'stock_negative' => 'stock_quantity',
        'stock_overflow' => 'stock_quantity',
        'sku_absent' => 'sku',
        'sku_long' => 'sku',
    ];

    public function test_field_bound_validation_rejects_invalid_create_and_update_payloads(): void
    {

        $this->categoryId = Category::factory()->create()->id;

        Product::factory()->count(5)->create(['category_id' => $this->categoryId]);
        $initialCount = Product::count();
        $snapshot = $this->snapshot();

        $this
            ->forAll(

                Set::of(...array_keys(self::FIELD_FOR_CASE)),

                Set::of('store', 'update'),

                Set::integers()->between(1, 255),

                Set::integers()->between(0, 5000),
            )
            ->take(120)
            ->then(function (string $case, string $type, int $nameLen, int $descLen) use ($initialCount, $snapshot): void {

                if (in_array($case, self::ABSENT_CASES, true)) {
                    $type = 'store';
                }

                $payload = $this->validBaseline($nameLen, $descLen);
                $payload = $this->applyMutation($payload, $case);

                $rules = $type === 'store'
                    ? (new StoreProductRequest())->rules()
                    : (new UpdateProductRequest())->rules();

                $validator = Validator::make($payload, $rules);

                $expectedField = self::FIELD_FOR_CASE[$case];

                $this->assertTrue(
                    $validator->fails(),
                    "Expected validation to fail for case '{$case}' ({$type})."
                );

                $this->assertSame(
                    [$expectedField],
                    $validator->errors()->keys(),
                    "Case '{$case}' ({$type}) must report only the '{$expectedField}' field."
                );

                $this->assertSame(
                    $initialCount,
                    Product::count(),
                    'Validation must not change the number of stored products.'
                );
                $this->assertSame(
                    $snapshot,
                    $this->snapshot(),
                    'Validation must not change any stored product attributes.'
                );
            });
    }

    private function validBaseline(int $nameLen, int $descLen): array
    {
        return [
            'name' => str_repeat('a', max(1, min(255, $nameLen))),
            'description' => $descLen === 0
                ? null
                : str_repeat('d', min(5000, $descLen)),
            'price' => 100.00,
            'stock_quantity' => 50,
            'sku' => 'VALIDSKU-'.(++self::$skuSequence),
            'category_id' => $this->categoryId,
        ];
    }

    private function applyMutation(array $payload, string $case): array
    {
        switch ($case) {
            case 'name_absent':
                unset($payload['name']);
                break;
            case 'name_long':
                $payload['name'] = str_repeat('a', 256);
                break;
            case 'description_long':
                $payload['description'] = str_repeat('d', 5001);
                break;
            case 'price_low':
                $payload['price'] = 0;
                break;
            case 'price_high':
                $payload['price'] = 1000000000000;
                break;
            case 'stock_noninteger':
                $payload['stock_quantity'] = 'not-an-integer';
                break;
            case 'stock_negative':
                $payload['stock_quantity'] = -1;
                break;
            case 'stock_overflow':
                $payload['stock_quantity'] = 2147483648;
                break;
            case 'sku_absent':
                unset($payload['sku']);
                break;
            case 'sku_long':
                $payload['sku'] = str_repeat('A', 101);
                break;
        }

        return $payload;
    }

    private function snapshot(): array
    {
        return Product::query()
            ->orderBy('id')
            ->get(['id', 'name', 'description', 'price', 'stock_quantity', 'sku', 'category_id'])
            ->map(fn (Product $p) => $p->only(['id', 'name', 'description', 'price', 'stock_quantity', 'sku', 'category_id']))
            ->all();
    }
}
