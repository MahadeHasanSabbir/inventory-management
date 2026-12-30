<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:super-admin {email : Email of an existing user} {--revoke : Remove super-admin access instead}')]
#[Description('Grant or revoke platform (/admin) access for a user')]
class MakeSuperAdminCommand extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->components->error('No user with that email.');

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');
        $user->forceFill(['is_super_admin' => $grant])->save();

        $this->components->info($grant
            ? "{$user->email} can now use /admin. They must set up MFA on first sign-in."
            : "{$user->email} no longer has /admin access.");

        return self::SUCCESS;
    }
}
