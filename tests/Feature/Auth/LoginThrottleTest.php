<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'throttle-target@example.com';

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear(strtolower(self::EMAIL).'|127.0.0.1');
    }

    public function test_sixth_bad_login_is_blocked_with_429_and_retry_after(): void
    {

        User::factory()->create([
            'email' => self::EMAIL,
            'password' => Hash::make('correct-password'),
        ]);

        $maxAttempts = (int) config('inventory.login_max_attempts');

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $response = $this->postJson('/api/login', [
                'email' => self::EMAIL,
                'password' => 'wrong-password',
            ]);

            $response->assertStatus(401);
        }

        $blocked = $this->postJson('/api/login', [
            'email' => self::EMAIL,
            'password' => 'wrong-password',
        ]);

        $blocked->assertStatus(429);
        $blocked->assertHeader('Retry-After');
        $blocked->assertJsonStructure(['message']);
    }

    public function test_correct_credentials_are_also_blocked_once_the_limiter_trips(): void
    {

        User::factory()->create([
            'email' => self::EMAIL,
            'password' => Hash::make('correct-password'),
        ]);

        $maxAttempts = (int) config('inventory.login_max_attempts');

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $this->postJson('/api/login', [
                'email' => self::EMAIL,
                'password' => 'wrong-password',
            ])->assertStatus(401);
        }

        $blocked = $this->postJson('/api/login', [
            'email' => self::EMAIL,
            'password' => 'correct-password',
        ]);

        $blocked->assertStatus(429);
        $blocked->assertHeader('Retry-After');
    }
}
