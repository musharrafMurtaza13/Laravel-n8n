<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminWebhookDeliveriesTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/admin/webhook-deliveries';

    private function actingAsAdmin(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        Sanctum::actingAs($admin);
    }

    private function delivery(string $status, ?string $error = null): WebhookDelivery
    {
        $delivery = WebhookDelivery::create([
            'event_id' => (string) Str::uuid(),
            'event_name' => 'user.registered',
            'actor_type' => 'user',
            'actor_id' => '999',
            'body' => json_encode(['actor' => ['name' => 'Ayesha', 'email' => 'ayesha@example.com']]),
            'status' => $status,
        ]);
        $delivery->forceFill(['last_error' => $error])->save();

        return $delivery;
    }

    public function test_guests_and_normal_users_are_refused(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson(self::URL)
            ->assertForbidden()
            ->assertJsonPath('message', 'Admins only.');
    }

    public function test_admin_sees_all_deliveries_and_counts(): void
    {
        $this->actingAsAdmin();
        foreach (['sent', 'sent', 'pending', 'retrying'] as $status) {
            $this->delivery($status);
        }
        $this->delivery('failed', 'HTTP 404: not found');

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('summary', [
                'total' => 5, 'pending' => 1, 'retrying' => 1, 'sent' => 2, 'failed' => 1,
            ])
            ->assertJsonPath('data.0.status', 'failed') // newest first
            ->assertJsonPath('data.0.last_error', 'HTTP 404: not found')
            ->assertJsonPath('data.0.actor_email', 'ayesha@example.com')
            ->assertJsonMissingPath('data.0.body');
    }

    public function test_status_filter_keeps_overall_counts(): void
    {
        $this->actingAsAdmin();
        $this->delivery('sent');
        $this->delivery('failed');

        $this->getJson(self::URL.'?status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('summary.total', 2);

        $this->getJson(self::URL.'?status=nonsense')->assertUnprocessable();
    }

    public function test_results_are_paginated(): void
    {
        $this->actingAsAdmin();
        for ($i = 0; $i < 5; $i++) {
            $this->delivery('sent');
        }

        $this->getJson(self::URL.'?per_page=2&page=3')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.total', 5);
    }

    public function test_registration_cannot_create_an_admin(): void
    {
        Queue::fake();

        $this->postJson('/api/auth/register', [
            'name' => 'Sneaky', 'email' => 'sneaky@example.com', 'is_admin' => true,
            'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->assertJsonPath('user.is_admin', false);

        $this->assertFalse(User::sole()->is_admin);
    }

    public function test_command_gives_and_removes_admin_access(): void
    {
        $user = User::factory()->create(['email' => 'a@example.com']);

        $this->artisan('user:make-admin', ['email' => 'A@example.com'])->assertSuccessful();
        $this->assertTrue($user->fresh()->is_admin);

        $this->artisan('user:make-admin', ['email' => 'a@example.com', '--remove' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->is_admin);

        $this->artisan('user:make-admin', ['email' => 'ghost@example.com'])->assertFailed();
    }
}
