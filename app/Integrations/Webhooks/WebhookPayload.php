<?php

namespace App\Integrations\Webhooks;

use App\Domain\Shared\Contracts\DomainEvent;
use DateTimeInterface;
use JsonSerializable;

/**
 * The generic envelope sent to n8n for every domain event.
 *
 * {
 *   "schema_version": 1,
 *   "event_id": "0193...",
 *   "event_name": "user.registered",
 *   "occurred_at": "2026-12-19T15:00:00Z",
 *   "actor": {"type": "user", "id": 1, "name": "...", "email": "..."},
 *   "data": {...},
 *   "recipients": [{"channel": "whatsapp", "address": "+923001234567", "name": "..."}],
 *   "meta": {"source": "School API", "environment": "local"}
 * }
 */
final readonly class WebhookPayload implements JsonSerializable
{
    public const SCHEMA_VERSION = 1;

    public const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /**
     * @param  array<string, mixed>|null  $actor
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $recipients
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $eventId,
        public string $eventName,
        public string $occurredAt,
        public ?array $actor,
        public array $data,
        public array $recipients = [],
        public array $meta = [],
    ) {}

    public static function fromEvent(DomainEvent $event): self
    {
        return new self(
            eventId: $event->eventId(),
            eventName: $event::name(),
            occurredAt: $event->occurredAt()->format(DateTimeInterface::RFC3339),
            actor: $event->actor(),
            data: $event->data(),
            recipients: $event->recipients(),
            meta: [
                'source' => config('app.name'),
                'environment' => config('app.env'),
            ],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'event_id' => $this->eventId,
            'event_name' => $this->eventName,
            'occurred_at' => $this->occurredAt,
            'actor' => $this->actor,
            // Cast to object so an empty array is still sent as {} not [].
            'data' => (object) $this->data,
            'recipients' => array_values($this->recipients),
            'meta' => (object) $this->meta,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** The exact bytes that get signed and sent. */
    public function toJson(): string
    {
        return json_encode($this->toArray(), self::JSON_FLAGS);
    }
}
