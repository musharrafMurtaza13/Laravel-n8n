<?php

namespace App\Domain\Shared\Contracts;

use App\Integrations\Webhooks\WebhookPayload;
use DateTimeInterface;

/**
 * A business fact that happened in the system ("user.registered",
 * "assignment.published", "fee_voucher.generated", ...).
 *
 * Any event implementing this interface is automatically forwarded to the
 * configured webhook target (n8n) by ForwardDomainEventToWebhook.
 */
interface DomainEvent
{
    /** Stable, dotted, past-tense name, e.g. "user.registered". */
    public static function name(): string;

    /** Unique id of this occurrence (also used as the idempotency key). */
    public function eventId(): string;

    public function occurredAt(): DateTimeInterface;

    /**
     * Who caused the event, or null for system events.
     *
     * @return array{type: string, id: int|string|null, name?: string|null, email?: string|null}|null
     */
    public function actor(): ?array;

    /**
     * Event-specific data. Keep it small and free of secrets.
     *
     * @return array<string, mixed>
     */
    public function data(): array;

    /**
     * Who should be notified downstream (e.g. a parent's WhatsApp number for a
     * fee voucher). Empty means "use the automation's default recipient".
     *
     * @return list<array{channel: string, address: string, name?: string|null, locale?: string|null}>
     */
    public function recipients(): array;

    public function toWebhookPayload(): WebhookPayload;
}
