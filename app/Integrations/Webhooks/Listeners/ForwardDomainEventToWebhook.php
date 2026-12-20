<?php

namespace App\Integrations\Webhooks\Listeners;

use App\Domain\Shared\Contracts\DomainEvent;
use App\Integrations\Webhooks\WebhookDispatcher;

/**
 * Listens to every DomainEvent (registered against the interface in
 * AppServiceProvider). Runs synchronously but only writes one row and pushes a
 * queue job, so it is cheap.
 */
final class ForwardDomainEventToWebhook
{
    public function __construct(private readonly WebhookDispatcher $dispatcher) {}

    public function handle(DomainEvent $event): void
    {
        $this->dispatcher->dispatch($event);
    }
}
