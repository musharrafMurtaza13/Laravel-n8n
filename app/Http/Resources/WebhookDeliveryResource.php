<?php

namespace App\Http\Resources;

use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebhookDelivery */
class WebhookDeliveryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // last_error and the raw body are intentionally not exposed.
        return [
            'event_id' => $this->event_id,
            'event_name' => $this->event_name,
            'status' => $this->status,
            'attempts' => $this->attempts,
            'last_status_code' => $this->last_status_code,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'last_attempted_at' => $this->last_attempted_at?->toIso8601ZuluString(),
            'delivered_at' => $this->delivered_at?->toIso8601ZuluString(),
        ];
    }
}
