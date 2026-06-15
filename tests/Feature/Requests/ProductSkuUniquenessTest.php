<?php

namespace Tests\Feature\Requests;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class ProductSkuUniquenessTest extends TestCase
{
    use BlackBox;
    use RefreshDatabase;

    private const SEED_COUNT = 5;

    public function test_sku_uniqueness_is_enforced_and_ignores_the_record_being_updated(): void
    {
        $categoryId = Category::factory()->create()->id;

        $products = [];
        for ($i = 0; $i < self::SEED_COUNT; $i++) {
            $products[] = Product::factory()->create([
                'category_id' => $categoryId,
                'sku' => 'PROP2-SKU-'.$i,
            ]);
        }

        $initialCount = Product::count();
        $snapshot = $this->snapshot();

        $this
            ->forAll(

                Set::of('create_dup', 'update_diff', 'update_own'),

                Set::integers()->between(0, self::SEED_COUNT - 1),

                Set::integers()->between(0, self::SEED_COUNT - 1),

                Set::of('asis', 'lower', 'pad', 'lowerpad'),
            )
            ->take(120)
            ->then(function (string $scenario, int $idxA, int $idxB, string $mode) use ($products, $categoryId, $initialCount, $snapshot): void {
                switch ($scenario) {
                    case 'create_dup':
                        $duplicate = $this->recase($products[$idxA]->sku, $mode);
                        $request = $this->resolveStore(
                            $this->validCreateBaseline($categoryId, $duplicate)
                        );

                        $errors = $this->expectRejection(
                            $request,
                            "create with duplicate SKU '{$duplicate}' (mode {$mode})"
                        );
                        $this->assertArrayHasKey(
                            'sku',
                            $errors,
                            'Create with a duplicate SKU must report a uniqueness error on `sku`.'
                        );

                        $this->assertSame(['sku'], array_keys($errors));
                        break;

                    case 'update_diff':

                        if ($idxB === $idxA) {
                            $idxB = ($idxB + 1) % self::SEED_COUNT;
                        }
                        $productA = $products[$idxA];
                        $otherSku = $this->recase($products[$idxB]->sku, $mode);

                        $request = $this->resolveUpdate(['sku' => $otherSku], $productA);

                        $errors = $this->expectRejection(
                            $request,
                            "update product {$productA->id} to a different product's SKU '{$otherSku}' (mode {$mode})"
                        );
                        $this->assertArrayHasKey(
                            'sku',
                            $errors,
                            "Updating to a different product's SKU must report a uniqueness error on `sku`."
                        );
                        $this->assertSame(['sku'], array_keys($errors));
                        break;

                    case 'update_own':
                        $productA = $products[$idxA];
                        $ownSku = $this->recase($productA->sku, $mode);

                        $request = $this->resolveUpdate(['sku' => $ownSku], $productA);

                        try {
                            $request->validateResolved();
                            $this->addToAssertionCount(1);
                        } catch (ValidationException $e) {
                            $this->fail(sprintf(
                                "Updating product %d with its OWN SKU '%s' (mode %s) must be accepted, "
                                .'but validation failed: %s',
                                $productA->id,
                                $ownSku,
                                $mode,
                                json_encode($e->errors()),
                            ));
                        }
                        break;
                }

                $this->assertSame(
                    $initialCount,
                    Product::count(),
                    'SKU validation must not change the number of stored products.'
                );
                $this->assertSame(
                    $snapshot,
                    $this->snapshot(),
                    'SKU validation must not change any stored product attributes.'
                );
            });
    }

    private function expectRejection(StoreProductRequest|UpdateProductRequest $request, string $label): array
    {
        try {
            $request->validateResolved();
            $this->fail("Expected validation to reject: {$label}.");
        } catch (ValidationException $e) {

            $this->assertSame(422, $e->status, "Rejection for {$label} must be 422-equivalent.");

            return $e->errors();
        }
    }

    private function resolveStore(array $payload): StoreProductRequest
    {
        $request = StoreProductRequest::create(
            '/api/products',
            'POST',
            $payload,
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );

        $request->setContainer($this->app);
        $request->setRedirector($this->app->make('redirect'));

        return $request;
    }

    private function resolveUpdate(array $payload, Product $product): UpdateProductRequest
    {
        $request = UpdateProductRequest::create(
            '/api/products/'.$product->id,
            'PUT',
            $payload,
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );

        $request->setContainer($this->app);
        $request->setRedirector($this->app->make('redirect'));

        $route = new Route(['PUT'], '/api/products/{product}', []);
        $route->bind($request);
        $route->setParameter('product', $product);
        $request->setRouteResolver(fn () => $route);

        return $request;
    }

    private function validCreateBaseline(int $categoryId, string $sku): array
    {
        return [
            'name' => 'Valid Product Name',
            'description' => null,
            'price' => 100.00,
            'stock_quantity' => 50,
            'sku' => $sku,
            'category_id' => $categoryId,
        ];
    }

    private function recase(string $sku, string $mode): string
    {
        return match ($mode) {
            'lower' => strtolower($sku),
            'pad' => '  '.$sku.'  ',
            'lowerpad' => '  '.strtolower($sku).'  ',
            default => $sku,
        };
    }

    private function snapshot(): array
    {
        return Product::query()
            ->orderBy('id')
            ->get(['id', 'name', 'price', 'stock_quantity', 'sku', 'category_id'])
            ->map(fn (Product $p) => $p->only(['id', 'name', 'price', 'stock_quantity', 'sku', 'category_id']))
            ->all();
    }
}
