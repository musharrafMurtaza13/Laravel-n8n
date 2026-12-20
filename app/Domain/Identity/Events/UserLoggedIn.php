<?php

namespace App\Domain\Identity\Events;

use App\Domain\Shared\Events\BaseDomainEvent;
use App\Models\User;

final class UserLoggedIn extends BaseDomainEvent
{
    public function __construct(public readonly User $user)
    {
        parent::__construct();
    }

    public static function name(): string
    {
        return 'user.logged_in';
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
            ],
        ];
    }
}
