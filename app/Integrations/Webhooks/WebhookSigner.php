<?php

namespace App\Integrations\Webhooks;

use RuntimeException;

/**
 * HMAC SHA-256 signing, compatible with the n8n "Verify signature" node.
 *
 * signature = hex(HMAC_SHA256(secret, "{timestamp}.{raw_body}"))
 * header    = X-Signature-256: sha256={signature}
 *
 * Including the timestamp lets the receiver reject replays older than a few
 * minutes; the raw body (not a re-encoded copy) is what gets signed.
 */
final class WebhookSigner
{
    public function __construct(private readonly string $secret)
    {
        if ($secret === '') {
            throw new RuntimeException('WEBHOOK_SECRET is not set.');
        }
    }

    public function sign(string $body, int $timestamp): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $this->secret);
    }

    public function verify(string $body, int $timestamp, string $signature, int $toleranceSeconds = 300): bool
    {
        if (abs(time() - $timestamp) > $toleranceSeconds) {
            return false;
        }

        return hash_equals($this->sign($body, $timestamp), $signature);
    }
}
