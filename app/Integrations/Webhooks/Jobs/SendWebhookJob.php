<?php

namespace App\Integrations\Webhooks\Jobs;

use App\Integrations\Webhooks\Exceptions\WebhookDeliveryFailed;
use App\Integrations\Webhooks\WebhookSigner;
use App\Models\WebhookDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Delivers one WebhookDelivery to the configured URL.
 *
 * - Signs the exact body with HMAC SHA-256 (X-Signature-256 + X-Webhook-Timestamp).
 * - Sends X-Idempotency-Key = event_id, identical on every retry, so the
 *   receiver can de-duplicate.
 * - Retries network errors, 5xx, 408 and 429 with backoff; any other 4xx is a
 *   permanent failure (bad signature, bad URL) and is not retried.
 */
class SendWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries;

    public int $timeout;

    public function __construct(public int $deliveryId)
    {
        $this->tries = (int) config('webhooks.tries', 5);
        // Worker-level timeout must exceed the HTTP timeout.
        $this->timeout = (int) config('webhooks.timeout', 10) + 15;

        $this->onConnection(config('webhooks.queue_connection'));
        $this->onQueue(config('webhooks.queue', 'webhooks'));
    }

    /** @return list<int> seconds to wait before each retry */
    public function backoff(): array
    {
        return array_map('intval', (array) config('webhooks.backoff', [10, 30, 60, 300]));
    }

    public function handle(): void
    {
        $delivery = WebhookDelivery::find($this->deliveryId);

        if ($delivery === null || $delivery->status === WebhookDelivery::STATUS_SENT) {
            return; // Deleted or already delivered by an earlier attempt.
        }

        $timestamp = time();
        $signer = new WebhookSigner((string) config('webhooks.secret'));

        $delivery->forceFill([
            'attempts' => $this->attempts(),
            'last_attempted_at' => now(),
        ])->save();

        try {
            $response = Http::timeout((int) config('webhooks.timeout', 10))
                ->connectTimeout((int) config('webhooks.connect_timeout', 5))
                ->withHeaders([
                    'Accept' => 'application/json',
                    'User-Agent' => Str::slug((string) config('app.name')).'-webhooks/1.0',
                    'X-Event-Name' => $delivery->event_name,
                    'X-Event-Id' => $delivery->event_id,
                    'X-Idempotency-Key' => $delivery->event_id,
                    'X-Webhook-Timestamp' => (string) $timestamp,
                    'X-Signature-256' => $signer->sign($delivery->body, $timestamp),
                ])
                ->withBody($delivery->body, 'application/json')
                ->post((string) config('webhooks.url'));
        } catch (ConnectionException $e) {
            $this->recordFailure($delivery, null, 'Connection error: '.$e->getMessage());

            throw $e; // Retry with backoff.
        }

        if ($response->successful()) {
            $delivery->forceFill([
                'status' => WebhookDelivery::STATUS_SENT,
                'last_status_code' => $response->status(),
                'last_error' => null,
                'delivered_at' => now(),
            ])->save();

            return;
        }

        $status = $response->status();
        $error = "HTTP {$status}: ".Str::limit($response->body(), 500);
        $this->recordFailure($delivery, $status, $error);

        $retryable = $status >= 500 || in_array($status, [408, 425, 429], true);

        if (! $retryable) {
            $this->fail(new WebhookDeliveryFailed($error));

            return;
        }

        throw new WebhookDeliveryFailed($error);
    }

    /** Called once all retries are exhausted or after fail(). */
    public function failed(?Throwable $exception): void
    {
        WebhookDelivery::whereKey($this->deliveryId)->update([
            'status' => WebhookDelivery::STATUS_FAILED,
            'last_error' => Str::limit((string) $exception?->getMessage(), 1000),
        ]);
    }

    private function recordFailure(WebhookDelivery $delivery, ?int $status, string $error): void
    {
        $delivery->forceFill([
            'status' => WebhookDelivery::STATUS_RETRYING,
            'last_status_code' => $status,
            'last_error' => Str::limit($error, 1000),
        ])->save();
    }
}
