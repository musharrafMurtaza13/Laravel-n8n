<?php

namespace App\Domain\Identity\Events;

use App\Domain\Shared\Events\BaseDomainEvent;
use App\Models\User;

final class UserRegistered extends BaseDomainEvent
{
    public function __construct(public readonly User $user)
    {
        parent::__construct();
    }

    public static function name(): string
    {
        return 'user.registered';
    }

    public function actor(): ?array
    {
        return [
            'type' => 'user',
            'id' => $this->user->getKey(),
            'name' => $this->user->name,
            'email' => $this->user->email,
        ];
    }

    public function data(): array
    {
        return [
            'user' => [
                'id' => $this->user->getKey(),
                'name' => $this->user->name,
                'email' => $this->user->email,
                'registered_at' => $this->user->created_at?->toIso8601ZuluString(),
            ],
        ];
    }
}
