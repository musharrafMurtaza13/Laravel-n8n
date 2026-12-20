<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Outbox / audit row for one outgoing webhook.
 *
 * @property int $id
 * @property string $event_id
 * @property string $event_name
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property string $body
 * @property string $status
 * @property int $attempts
 * @property int|null $last_status_code
 * @property string|null $last_error
 */
class WebhookDelivery extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_RETRYING = 'retrying';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUSES = [
        self::STATUS_PENDING, self::STATUS_RETRYING, self::STATUS_SENT, self::STATUS_FAILED,
    ];

    protected $fillable = [
        'event_id', 'event_name', 'actor_type', 'actor_id', 'body', 'status',
    ];

    protected $hidden = ['body', 'last_error'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'last_status_code' => 'integer',
            'last_attempted_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return json_decode($this->body, true) ?? [];
    }
}
