<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminWebhookDeliveryResource;
use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class WebhookDeliveryController extends Controller
{
    /** Every webhook delivery, newest first, plus counts for the whole table. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(WebhookDelivery::STATUSES)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $deliveries = WebhookDelivery::query()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest('id')
            ->paginate((int) ($filters['per_page'] ?? 15));

        return AdminWebhookDeliveryResource::collection($deliveries)
            ->additional(['summary' => $this->summary()]);
    }

    /** @return array<string, int> */
    private function summary(): array
    {
        $counts = WebhookDelivery::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $summary = ['total' => (int) $counts->sum()];
        foreach (WebhookDelivery::STATUSES as $status) {
            $summary[$status] = (int) ($counts[$status] ?? 0);
        }

        return $summary;
    }
}
