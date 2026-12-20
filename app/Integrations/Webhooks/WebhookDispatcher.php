<?php

namespace App\Integrations\Webhooks;

use App\Domain\Shared\Contracts\DomainEvent;
use App\Integrations\Webhooks\Jobs\SendWebhookJob;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Log;

/**
 * Records an outgoing webhook and queues its delivery.
 *
 * The HTTP call never happens inside the request that raised the event, so
 * auth latency is unaffected and n8n downtime cannot break registration.
 */
final class WebhookDispatcher
{
    public function dispatch(DomainEvent $event): ?WebhookDelivery
    {
        if (! $this->shouldForward($event::name())) {
            return null;
        }

        $payload = $event->toWebhookPayload();
        $actor = $payload->actor;

        $delivery = WebhookDelivery::create([
            'event_id' => $payload->eventId,
            'event_name' => $payload->eventName,
            'actor_type' => $actor['type'] ?? null,
            'actor_id' => isset($actor['id']) ? (string) $actor['id'] : null,
            'body' => $payload->toJson(),
            'status' => WebhookDelivery::STATUS_PENDING,
        ]);

        SendWebhookJob::dispatch($delivery->id)->afterCommit();

        return $delivery;
    }

    public function shouldForward(string $eventName): bool
    {
        if (! config('webhooks.enabled') || blank(config('webhooks.url'))) {
            Log::debug('Webhook skipped: webhooks disabled or WEBHOOK_URL empty.', ['event' => $eventName]);

            return false;
        }

        $allowed = config('webhooks.events', []);

        return in_array('*', $allowed, true) || in_array($eventName, $allowed, true);
    }
}
