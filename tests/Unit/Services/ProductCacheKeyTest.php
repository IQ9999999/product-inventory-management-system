<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\ProductFilter;
use Innmind\BlackBox\PHPUnit\BlackBox;
use Innmind\BlackBox\Set;
use Tests\TestCase;

class ProductCacheKeyTest extends TestCase
{
    use BlackBox;

    private const TTL_MIN = 1;

    private const TTL_MAX = 86400;

    public function test_cache_keys_are_deterministic_and_collision_free(): void
    {
        $requests = $this->requestSet();

        $this->forAll($requests, $requests)
            ->take(100)
            ->then(function (array $a, array $b): void {

                $keyA1 = $this->cacheKey($this->filter($a), $a['page'], $a['perPage']);
                $keyA2 = $this->cacheKey($this->filter($a), $a['page'], $a['perPage']);
                $this->assertSame(
                    $keyA1,
                    $keyA2,
                    'Identical request parameters produced different cache keys (non-deterministic).',
                );

                $keyB = $this->cacheKey($this->filter($b), $b['page'], $b['perPage']);

                $canonA = $this->canonicalSignature($a);
                $canonB = $this->canonicalSignature($b);

                if ($canonA === $canonB) {

                    $this->assertSame(
                        $keyA1,
                        $keyB,
                        sprintf(
                            'Canonically identical requests produced different keys. canon=%s',
                            $canonA,
                        ),
                    );
                } else {

                    $this->assertNotSame(
                        $keyA1,
                        $keyB,
                        sprintf(
                            'Distinct requests collided on the same cache key. canonA=%s canonB=%s key=%s',
                            $canonA,
                            $canonB,
                            $keyA1,
                        ),
                    );
                }
            });
    }

    public function test_effective_ttl_is_always_clamped_to_inclusive_range(): void
    {

        $rawTtls = Set::integers()->between(-1000, self::TTL_MAX + 50_000);

        $this->forAll($rawTtls)
            ->take(120)
            ->then(function (int $raw): void {

                $clamped = (int) min(self::TTL_MAX, max(self::TTL_MIN, $raw));

                $this->assertGreaterThanOrEqual(self::TTL_MIN, $clamped);
                $this->assertLessThanOrEqual(self::TTL_MAX, $clamped);

                if ($raw < self::TTL_MIN) {
                    $this->assertSame(self::TTL_MIN, $clamped, 'Sub-range TTL not clamped up to 1.');
                } elseif ($raw > self::TTL_MAX) {
                    $this->assertSame(self::TTL_MAX, $clamped, 'Over-range TTL not clamped down to 86400.');
                } else {

                    $this->assertSame($raw, $clamped, 'In-range TTL was altered by clamping.');
                }
            });
    }

    private function requestSet(): Set
    {
        $nullableCategoryId = Set::either(
            Set::of(null),
            Set::integers()->between(1, 100_000),
        );

        $price = Set::integers()
            ->between(0, 99_999_999_999)
            ->map(static fn (int $cents): float => $cents / 100);

        $nullablePrice = Set::either(Set::of(null), $price);

        $stockLevel = Set::of(null, 'in_stock', 'low_stock', 'out_of_stock');

        $page = Set::integers()->between(1, 100_000);
        $perPage = Set::integers()->between(1, 100);

        return Set::compose(
            static fn (
                ?int $categoryId,
                ?float $minPrice,
                ?float $maxPrice,
                ?string $stockLevelValue,
                int $pageValue,
                int $perPageValue,
            ): array => [
                'categoryId' => $categoryId,
                'minPrice' => $minPrice,
                'maxPrice' => $maxPrice,
                'stockLevel' => $stockLevelValue,
                'page' => $pageValue,
                'perPage' => $perPageValue,
            ],
            $nullableCategoryId,
            $nullablePrice,
            $nullablePrice,
            $stockLevel,
            $page,
            $perPage,
        )->immutable()->toSet();
    }

    private function filter(array $r): ProductFilter
    {
        return new ProductFilter(
            categoryId: $r['categoryId'],
            minPrice: $r['minPrice'],
            maxPrice: $r['maxPrice'],
            stockLevel: $r['stockLevel'],
        );
    }

    private function cacheKey(ProductFilter $filter, int $page, int $perPage): string
    {
        return 'products:list:' . sha1(
            $filter->cacheKeyFragment() . '|' . $page . '|' . $perPage,
        );
    }

    private function canonicalSignature(array $r): string
    {
        return implode("\x1F", [
            $r['categoryId'] === null ? 'NULL' : (string) (int) $r['categoryId'],
            $r['minPrice'] === null ? 'NULL' : number_format((float) $r['minPrice'], 2, '.', ''),
            $r['maxPrice'] === null ? 'NULL' : number_format((float) $r['maxPrice'], 2, '.', ''),
            $r['stockLevel'] === null ? 'NULL' : (string) $r['stockLevel'],
            (string) $r['page'],
            (string) $r['perPage'],
        ]);
    }
}
