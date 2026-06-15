<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Product;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class ProductFormattedPriceTest extends TestCase
{
    use BlackBox;

    public function test_formatted_price_has_exactly_two_decimals_and_matches_stored_value(): void
    {

        $exactCents = Set::integers()
            ->between(0, 99_999_999_999)
            ->map(static fn (int $cents): float => $cents / 100);

        $needsRounding = Set::integers()
            ->between(0, 99_999_999_998)
            ->map(static fn (int $cents): float => ($cents / 100) + 0.005);

        $boundaries = Set::of(0.0, 999_999_999.99);

        $prices = Set::either($exactCents, $needsRounding, $boundaries);

        $this->forAll($prices)
            ->take(100)
            ->then(function (float $price): void {
                $product = new Product();
                $product->price = $price;

                $formatted = $product->formatted_price;

                $this->assertIsString($formatted);
                $this->assertMatchesRegularExpression(
                    '/^\d+\.\d{2}$/',
                    $formatted,
                    sprintf('formatted_price "%s" for price %s is not in ^\d+\.\d{2}$ form', $formatted, $price),
                );

                $this->assertEqualsWithDelta(
                    (float) $product->price,
                    (float) $formatted,
                    0.005,
                    sprintf('formatted_price "%s" does not equal stored price "%s"', $formatted, $product->price),
                );
            });
    }
}
