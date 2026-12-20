<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WebhookDeliveryResource;
use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WebhookDeliveryController extends Controller
{
    /** Recent webhook deliveries caused by the current user (for the dashboard). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $limit = min(max((int) $request->integer('limit', 5), 1), 20);

        $deliveries = WebhookDelivery::query()
            ->where('actor_type', 'user')
            ->where('actor_id', (string) $request->user()->getKey())
            ->latest('id')
            ->limit($limit)
            ->get();

        return WebhookDeliveryResource::collection($deliveries);
    }
}
