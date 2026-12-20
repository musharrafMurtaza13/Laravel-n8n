<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_user_can_register_and_receives_token(): void
    {
        $res = $this->postJson('/api/auth/register', [
            'name' => 'Ayesha Khan',
            'email' => '  Ayesha@Example.com ',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ]);

        $res->assertCreated()
            ->assertJsonPath('user.email', 'ayesha@example.com')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token', 'expires_at'])
            ->assertJsonMissingPath('user.password');

        $user = User::firstWhere('email', 'ayesha@example.com');
        $this->assertTrue(Hash::check('secret-pass', $user->password));
    }

    public function test_register_validates_fields(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => '',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_register_duplicate_email_uses_generic_message(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/auth/register', [
            'name' => 'X', 'email' => 'taken@example.com',
            'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'We could not register an account with this email.');
    }

    public function test_login_returns_token_and_me_works(): void
    {
        User::factory()->create(['email' => 'a@example.com', 'password' => Hash::make('secret-pass')]);

        $token = $this->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => 'secret-pass'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()->assertJsonPath('data.email', 'a@example.com');
    }

    public function test_wrong_password_and_unknown_email_get_same_error(): void
    {
        User::factory()->create(['email' => 'a@example.com', 'password' => Hash::make('secret-pass')]);

        $wrong = $this->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => 'nope-nope'])
            ->assertUnprocessable()->json('errors.email.0');
        $unknown = $this->postJson('/api/auth/login', ['email' => 'ghost@example.com', 'password' => 'nope-nope'])
            ->assertUnprocessable()->json('errors.email.0');

        $this->assertSame($wrong, $unknown);
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['email' => 'a@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => 'wrong-pass']);
        }

        $this->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => 'wrong-pass'])
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many attempts. Please try again later.');
    }

    public function test_me_requires_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_logout_revokes_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_cors_allows_frontend_origin(): void
    {
        $this->call('OPTIONS', '/api/auth/login', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:3000',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ])->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
    }
}
