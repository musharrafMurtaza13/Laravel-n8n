<?php

namespace App\Http\Resources;

use App\Models\WebhookDelivery;
use Illuminate\Http\Request;

/**
 * Adds the details only admins may see.
 *
 * @mixin WebhookDelivery
 */
class AdminWebhookDeliveryResource extends WebhookDeliveryResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $actor = $this->payload()['actor'] ?? null;

        return [
            ...parent::toArray($request),
            'actor_name' => $actor['name'] ?? null,
            'actor_email' => $actor['email'] ?? null,
            'last_error' => $this->last_error,
        ];
    }
}
