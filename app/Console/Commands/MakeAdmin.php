<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeAdmin extends Command
{
    protected $signature = 'user:make-admin
        {email : Email address of an existing account}
        {--remove : Take admin access away instead}';

    protected $description = 'Give an existing user access to the admin dashboard';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::firstWhere('email', $email);

        if (! $user) {
            $this->error("No account found with the email {$email}.");

            return self::FAILURE;
        }

        $isAdmin = ! $this->option('remove');
        $user->forceFill(['is_admin' => $isAdmin])->save();

        $this->info($isAdmin ? "{$email} is now an admin." : "{$email} is no longer an admin.");

        return self::SUCCESS;
    }
}
