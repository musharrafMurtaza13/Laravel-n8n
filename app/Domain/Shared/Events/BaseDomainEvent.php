<?php

namespace App\Domain\Shared\Events;

use App\Domain\Shared\Contracts\DomainEvent;
use App\Integrations\Webhooks\WebhookPayload;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;

abstract class BaseDomainEvent implements DomainEvent
{
    private readonly string $eventId;

    private readonly CarbonImmutable $occurredAt;

    public function __construct()
    {
        $this->eventId = (string) Str::uuid7();
        $this->occurredAt = CarbonImmutable::now('UTC');
    }

    public function eventId(): string
    {
        return $this->eventId;
    }

    public function occurredAt(): DateTimeInterface
    {
        return $this->occurredAt;
    }

    public function actor(): ?array
    {
        return null;
    }

    public function recipients(): array
    {
        return [];
    }

    public function toWebhookPayload(): WebhookPayload
    {
        return WebhookPayload::fromEvent($this);
    }
}
