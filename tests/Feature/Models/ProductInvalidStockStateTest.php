<?php

namespace Tests\Feature\Models;

use App\Models\Product;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use InvalidArgumentException;
use Tests\TestCase;

class ProductInvalidStockStateTest extends TestCase
{
    use BlackBox;

    private const VALID_STATES = ['in_stock', 'low_stock', 'out_of_stock'];

    public function test_invalid_stock_state_arguments_raise_an_error(): void
    {
        $validStates = self::VALID_STATES;

        $edgeCases = Set::of(
            '',
            ' ',
            '   ',
            "\t",
            "\n",
            'IN_STOCK',
            'LOW_STOCK',
            'OUT_OF_STOCK',
            'In_Stock',
            'Out_Of_Stock',
            ' in_stock',
            'in_stock ',
            ' in_stock ',
            'in stock',
            'in-stock',
            'instock',
            'out of stock',
            'outofstock',
            'low',
            'stock',
            'unknown',
            'null',
            'true',
            'false',
            '0',
            '1',
            '123',
            '-1',
            '3.14',
            'IN_STOCK ',
        );

        $randomStrings = Set::strings()
            ->between(0, 64)
            ->filter(static fn (string $state): bool => !\in_array($state, $validStates, true));

        self::forAll(Set::either($edgeCases, $randomStrings))
            ->take(100)
            ->then(function (string $state) use ($validStates): void {
                $this->assertNotContains(
                    $state,
                    $validStates,
                    'Generated state must be outside the valid set.'
                );

                try {
                    Product::stockLevel($state);

                    $this->fail(\sprintf(
                        'Expected InvalidArgumentException for invalid stock state %s, but none was thrown.',
                        \var_export($state, true),
                    ));
                } catch (InvalidArgumentException $e) {
                    $this->assertStringContainsString('Invalid stock state', $e->getMessage());
                }
            });
    }
}
