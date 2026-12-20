<?php

return [

    /*
    | Outgoing domain-event webhooks (Laravel -> n8n).
    | Every DomainEvent whose name is in "events" is recorded in
    | webhook_deliveries and delivered by SendWebhookJob on the queue.
    */

    'enabled' => (bool) env('WEBHOOKS_ENABLED', true),

    // e.g. https://n8n.example.com/webhook/laravel-events
    'url' => env('WEBHOOK_URL'),

    // Shared HMAC secret; the same value goes into the n8n workflow.
    // Generate with: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    'secret' => env('WEBHOOK_SECRET', ''),

    // Comma-separated event names to forward, or "*" for all.
    'events' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('WEBHOOK_EVENTS', 'user.registered')),
    ))),

    'timeout' => (int) env('WEBHOOK_TIMEOUT', 10),
    'connect_timeout' => (int) env('WEBHOOK_CONNECT_TIMEOUT', 5),

    'tries' => (int) env('WEBHOOK_TRIES', 5),

    // Seconds between attempts (the last value repeats).
    'backoff' => array_map('intval', explode(',', (string) env('WEBHOOK_BACKOFF', '10,30,60,300'))),

    // null = default QUEUE_CONNECTION
    'queue_connection' => env('WEBHOOK_QUEUE_CONNECTION'),
    'queue' => env('WEBHOOK_QUEUE', 'webhooks'),

];
