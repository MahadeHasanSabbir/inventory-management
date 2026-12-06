<?php

namespace App\Actions\Team;

use App\Models\CompanyInvitation;
use App\Models\User;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AcceptInvitation
{
    public function __invoke(CompanyInvitation $invitation, User $user): void
    {
        if (! $invitation->isPending()) {
            throw new TeamActionException(__('team.errors.invitation_invalid'));
        }

        if (Str::lower($user->email) !== Str::lower($invitation->email)) {
            throw new TeamActionException(__('team.errors.invitation_other_email', ['email' => $invitation->email]));
        }

        $company = $invitation->company()->firstOrFail();

        if ($company->isSuspended()) {
            throw new TeamActionException(__('team.errors.company_suspended'));
        }

        app(CurrentCompany::class)->runAs($company, function () use ($company, $invitation, $user): void {
            DB::transaction(function () use ($company, $invitation, $user): void {
                $company->addMember($user, $invitation->role);

                $invitation->forceFill(['accepted_at' => now()])->save();

                // The emailed token proves the user controls this address.
                if (! $user->hasVerifiedEmail()) {
                    $user->markEmailAsVerified();
                }

                $user->forceFill(['last_company_id' => $company->id])->save();
            });
        });
    }
}
