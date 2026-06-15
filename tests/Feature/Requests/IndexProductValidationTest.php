<?php

namespace Tests\Feature\Requests;

use App\Http\Requests\IndexProductRequest;
use Illuminate\Validation\ValidationException;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class IndexProductValidationTest extends TestCase
{
    use BlackBox;

    private const VALID_STOCK_LEVELS = ['in_stock', 'low_stock', 'out_of_stock'];

    public function test_invalid_filter_parameters_are_rejected(): void
    {

        $letters = Set::of(
            'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm',
            'n', 'o', 'p', 'q', 'r', 's', 't', 'u', 'v', 'w', 'x', 'y', 'z',
            'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M',
        );
        $words = Set::strings()->madeOf($letters)->between(1, 16);

        $nonNumericMin = $words->map(static fn (string $v): array => [
            'params' => ['min_price' => $v],
            'key' => 'min_price',
            'label' => 'non-numeric min_price',
        ]);

        $nonNumericMax = $words->map(static fn (string $v): array => [
            'params' => ['max_price' => $v],
            'key' => 'max_price',
            'label' => 'non-numeric max_price',
        ]);

        $invalidStockLevel = $words
            ->filter(static fn (string $v): bool => !\in_array($v, self::VALID_STOCK_LEVELS, true))
            ->map(static fn (string $v): array => [
                'params' => ['stock_level' => $v],
                'key' => 'stock_level',
                'label' => 'invalid stock_level',
            ]);

        $outOfOrderRange = Set::compose(
            static function (int $a, int $b): array {
                $low = \min($a, $b);
                $high = \max($a, $b) + 1;

                return [
                    'params' => [
                        'min_price' => \sprintf('%.2f', $high / 100),
                        'max_price' => \sprintf('%.2f', $low / 100),
                    ],
                    'key' => 'max_price',
                    'label' => 'max_price < min_price',
                ];
            },
            Set::integers()->between(0, 99_999_999_998),
            Set::integers()->between(0, 99_999_999_998),
        );

        $this
            ->forAll(Set::either(
                $nonNumericMin,
                $nonNumericMax,
                $invalidStockLevel,
                $outOfOrderRange,
            ))
            ->take(100)
            ->then(function (array $case): void {

                $params = $case['params'];
                $expectedKey = $case['key'];

                $request = $this->resolveRequest($params);

                try {
                    $request->validateResolved();

                    $this->fail(\sprintf(
                        'Expected ValidationException for %s (%s), but validation passed.',
                        $case['label'],
                        \http_build_query($params),
                    ));
                } catch (ValidationException $e) {
                    $errors = $e->errors();

                    $this->assertArrayHasKey(
                        $expectedKey,
                        $errors,
                        \sprintf(
                            'Error bag for %s (%s) must identify "%s". Got: %s',
                            $case['label'],
                            \http_build_query($params),
                            $expectedKey,
                            \json_encode($errors),
                        ),
                    );

                    $this->assertSame(422, $e->status);
                }
            });
    }

    public function test_valid_filter_parameters_pass(): void
    {
        $validCases = [
            'no filters' => [],
            'price range in order' => ['min_price' => '10.00', 'max_price' => '20.00'],
            'lone min_price' => ['min_price' => '5.50'],
            'lone max_price' => ['max_price' => '500.00'],
            'equal bounds' => ['min_price' => '15.00', 'max_price' => '15.00'],
            'valid stock_level' => ['stock_level' => 'low_stock'],
            'valid page' => ['page' => '3'],
            'boundary prices' => ['min_price' => '0.00', 'max_price' => '999999999.99'],
        ];

        foreach ($validCases as $label => $params) {
            $request = $this->resolveRequest($params);

            try {
                $request->validateResolved();
                $this->addToAssertionCount(1);
            } catch (ValidationException $e) {
                $this->fail(\sprintf(
                    'Valid case "%s" (%s) unexpectedly failed validation: %s',
                    $label,
                    \http_build_query($params),
                    \json_encode($e->errors()),
                ));
            }
        }
    }

    private function resolveRequest(array $params): IndexProductRequest
    {
        $uri = '/api/products?'.\http_build_query($params);

        $request = IndexProductRequest::create(
            $uri,
            'GET',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );

        $request->setContainer($this->app);
        $request->setRedirector($this->app->make('redirect'));

        return $request;
    }
}
