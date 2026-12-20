<?php

namespace Tests\Feature;

use App\Integrations\Webhooks\Exceptions\WebhookDeliveryFailed;
use App\Integrations\Webhooks\Jobs\SendWebhookJob;
use App\Integrations\Webhooks\WebhookSigner;
use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebhookDispatchTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-secret-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'webhooks.enabled' => true,
            'webhooks.url' => 'https://n8n.test/webhook/laravel-events',
            'webhooks.secret' => self::SECRET,
            'webhooks.events' => ['user.registered'],
            'webhooks.queue' => 'webhooks', // do not depend on the local .env
        ]);
    }

    private function register(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Ayesha Khan', 'email' => 'ayesha@example.com',
            'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated();
    }

    public function test_registration_queues_webhook_without_calling_http(): void
    {
        Queue::fake();
        Http::fake();

        $this->register();

        Queue::assertPushedOn('webhooks', SendWebhookJob::class);
        Http::assertNothingSent();

        $delivery = WebhookDelivery::sole();
        $this->assertSame('user.registered', $delivery->event_name);
        $this->assertSame('pending', $delivery->status);

        $payload = $delivery->payload();
        $this->assertSame(1, $payload['schema_version']);
        $this->assertSame($delivery->event_id, $payload['event_id']);
        $this->assertSame('ayesha@example.com', $payload['actor']['email']);
        $this->assertSame('Ayesha Khan', $payload['data']['user']['name']);
        $this->assertSame([], $payload['recipients']);
        $this->assertArrayHasKey('occurred_at', $payload);
    }

    public function test_login_event_not_forwarded_unless_enabled(): void
    {
        Queue::fake();
        User::factory()->create(['email' => 'a@example.com', 'password' => 'secret-pass']);

        $this->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => 'secret-pass'])->assertOk();
        $this->assertDatabaseCount('webhook_deliveries', 0);

        config(['webhooks.events' => ['user.registered', 'user.logged_in']]);
        $this->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => 'secret-pass'])->assertOk();
        $this->assertDatabaseHas('webhook_deliveries', ['event_name' => 'user.logged_in']);
    }

    public function test_job_sends_signed_request_and_marks_sent(): void
    {
        Http::fake(['n8n.test/*' => Http::response(['ok' => true], 202)]);

        $this->register(); // queue is sync in tests, so the job runs now

        $delivery = WebhookDelivery::sole();
        $this->assertSame('sent', $delivery->status);
        $this->assertSame(202, $delivery->last_status_code);
        $this->assertNotNull($delivery->delivered_at);

        Http::assertSent(function (Request $request) use ($delivery) {
            $ts = (int) $request->header('X-Webhook-Timestamp')[0];
            $sig = $request->header('X-Signature-256')[0];

            return $request->url() === 'https://n8n.test/webhook/laravel-events'
                && $request->body() === $delivery->body
                && $request->header('X-Idempotency-Key')[0] === $delivery->event_id
                && $request->header('X-Event-Name')[0] === 'user.registered'
                && (new WebhookSigner(self::SECRET))->verify($request->body(), $ts, $sig);
        });
    }

    public function test_server_error_is_retried_and_client_error_is_permanent(): void
    {
        Queue::fake();
        $this->register();
        $delivery = WebhookDelivery::sole();

        Http::fake(['n8n.test/*' => Http::sequence()
            ->push('down', 503)
            ->push('bad signature', 401)]);

        try {
            (new SendWebhookJob($delivery->id))->handle();
            $this->fail('Expected exception for retry');
        } catch (WebhookDeliveryFailed) {
        }
        $this->assertSame('retrying', $delivery->fresh()->status);
        $this->assertSame(503, $delivery->fresh()->last_status_code);

        $job = (new SendWebhookJob($delivery->id))->withFakeQueueInteractions();
        $job->handle();
        $job->assertFailed();
    }

    public function test_failed_callback_marks_delivery_failed(): void
    {
        Queue::fake();
        $this->register();
        $delivery = WebhookDelivery::sole();

        (new SendWebhookJob($delivery->id))->failed(new \RuntimeException('gave up'));

        $this->assertSame('failed', $delivery->fresh()->status);
    }

    public function test_signer_rejects_tampering_and_old_timestamps(): void
    {
        $signer = new WebhookSigner(self::SECRET);
        $now = time();
        $sig = $signer->sign('{"a":1}', $now);

        $this->assertTrue($signer->verify('{"a":1}', $now, $sig));
        $this->assertFalse($signer->verify('{"a":2}', $now, $sig));
        $this->assertFalse($signer->verify('{"a":1}', $now - 600, $signer->sign('{"a":1}', $now - 600)));
    }

    public function test_dashboard_endpoint_lists_only_own_deliveries(): void
    {
        Queue::fake();
        $this->register();
        $token = User::sole()->createToken('t')->plainTextToken;

        WebhookDelivery::create([
            'event_id' => (string) Str::uuid(), 'event_name' => 'user.registered',
            'actor_type' => 'user', 'actor_id' => '999', 'body' => '{}', 'status' => 'sent',
        ]);

        $this->withToken($token)->getJson('/api/webhook-deliveries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event_name', 'user.registered')
            ->assertJsonMissingPath('data.0.body');
    }

    public function test_nothing_recorded_when_url_missing(): void
    {
        Queue::fake();
        config(['webhooks.url' => null]);
        $this->register();
        $this->assertDatabaseCount('webhook_deliveries', 0);
    }
}
