<?php

namespace Tests\Feature\RateLimiting;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private const LIMIT = 3;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inventory.rate_limit' => self::LIMIT]);
        Cache::flush();
    }

    public function test_allowed_requests_expose_headers_then_excess_request_is_throttled(): void
    {
        $limit = (int) config('inventory.rate_limit');
        $this->assertSame(self::LIMIT, $limit);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        for ($i = 1; $i <= $limit; $i++) {
            $response = $this->getJson('/api/products');

            $response->assertStatus(200);
            $response->assertHeader('X-RateLimit-Limit', (string) $limit);
            $response->assertHeader('X-RateLimit-Remaining', (string) ($limit - $i));
        }

        $blocked = $this->getJson('/api/products');

        $blocked->assertStatus(429);
        $blocked->assertHeader('Retry-After');
        $blocked->assertJsonStructure(['message']);
    }
}
