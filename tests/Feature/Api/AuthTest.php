<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-battery-staple';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['login-success@example.com', 'login-failure@example.com'] as $email) {
            RateLimiter::clear(strtolower($email).'|127.0.0.1');
        }
    }

    public function test_login_with_valid_credentials_returns_200_with_bearer_token(): void
    {
        User::factory()->create([
            'email'    => 'login-success@example.com',
            'password' => Hash::make(self::PASSWORD),
        ]);

        $response = $this->postJson('/api/login', [
            'email'    => 'login-success@example.com',
            'password' => self::PASSWORD,
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['token', 'token_type']);
        $response->assertJsonPath('token_type', 'Bearer');

        $token = $response->json('token');
        $this->assertIsString($token);
        $this->assertNotEmpty($token);
    }

    public function test_login_with_invalid_credentials_returns_401_without_token(): void
    {
        User::factory()->create([
            'email'    => 'login-failure@example.com',
            'password' => Hash::make(self::PASSWORD),
        ]);

        $response = $this->postJson('/api/login', [
            'email'    => 'login-failure@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(401);
        $response->assertJsonStructure(['message']);

        $this->assertNull($response->json('token'));

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_logout_revokes_token_and_subsequent_request_is_unauthorized(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make(self::PASSWORD),
        ]);

        $token = $user->createToken('api-token')->plainTextToken;

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $logout = $this->withToken($token)->postJson('/api/logout');
        $logout->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $afterLogout = $this->withToken($token)->getJson('/api/products');
        $afterLogout->assertStatus(401);
        $afterLogout->assertJsonStructure(['message']);
    }

    public function test_protected_endpoint_without_token_returns_401_and_mutates_no_data(): void
    {
        $response = $this->getJson('/api/products');

        $response->assertStatus(401);
        $response->assertJsonStructure(['message']);

        $this->assertSame(0, Product::count());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
