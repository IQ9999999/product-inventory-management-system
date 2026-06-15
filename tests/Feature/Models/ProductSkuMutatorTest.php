<?php

namespace Tests\Feature\Models;

use App\Models\Product;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use InvalidArgumentException;
use Tests\TestCase;

class ProductSkuMutatorTest extends TestCase
{
    use BlackBox;

    private const WHITESPACE = [' ', "\t", "\n", "\r"];

    public function test_sku_mutator_normalizes_and_is_idempotent(): void
    {
        self::forAll($this->paddedMixedCaseStrings())
            ->take(100)
            ->then(function (string $input): void {
                $expected = strtoupper(trim($input));

                $product = new Product();
                $product->sku = $input;
                $stored = $product->sku;

                $this->assertSame(
                    $expected,
                    $stored,
                    'SKU should be stored as uppercase(trim(input)).'
                );

                $product->sku = $stored;
                $this->assertSame(
                    $stored,
                    $product->sku,
                    'Applying the SKU mutator to an already-normalized value should be idempotent.'
                );
            });
    }

    public function test_sku_mutator_rejects_null_or_blank_input(): void
    {
        self::forAll($this->blankOrNullStrings())
            ->take(100)
            ->then(function (?string $input): void {
                $product = new Product();

                try {
                    $product->sku = $input;
                    $this->fail(
                        'Expected InvalidArgumentException for blank/null SKU input: '
                        . var_export($input, true)
                    );
                } catch (InvalidArgumentException $e) {

                    $this->assertMatchesRegularExpression('/sku/i', $e->getMessage());
                    $this->assertMatchesRegularExpression('/required/i', $e->getMessage());
                }
            });
    }

    private function paddedMixedCaseStrings(): Set
    {
        $whitespacePiece = Set::of(...self::WHITESPACE);

        $padding = Set::sequence($whitespacePiece)
            ->between(0, 4)
            ->map(static fn (array $pieces): string => implode('', $pieces));

        $characters = [
            ...range('a', 'z'),
            ...range('A', 'Z'),
            ...array_map('strval', range(0, 9)),
            '-',
            '_',
            '.',
            '/',
            '#',
            'é',
            'Ä',
            'ß',
        ];
        $nonWhitespace = Set::of(...$characters);

        $core = Set::sequence($nonWhitespace)
            ->between(1, 15)
            ->map(static fn (array $chars): string => implode('', $chars));

        return Set::tuple($padding, $core, $padding)
            ->map(static fn (array $parts): string => $parts[0] . $parts[1] . $parts[2]);
    }

    private function blankOrNullStrings(): Set
    {
        $whitespacePiece = Set::of(...self::WHITESPACE);

        return Set::sequence($whitespacePiece)
            ->between(0, 6)
            ->map(static fn (array $pieces): string => implode('', $pieces))
            ->nullable();
    }
}
