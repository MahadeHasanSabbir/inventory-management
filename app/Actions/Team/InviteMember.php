<?php

namespace App\Actions\Team;

use App\Billing\PlanLimits;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Notifications\CompanyInvitationNotification;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class InviteMember
{
    /**
     * Invite an email address to a company, or re-send a pending invitation with a new token.
     */
    public function __invoke(Company $company, User $inviter, string $email, CompanyRole $role): CompanyInvitation
    {
        $email = Str::lower(trim($email));

        if (! $inviter->hasCompanyPermission($company, 'members.invite')) {
            throw new TeamActionException(__('team.errors.not_allowed'));
        }

        if ($role === CompanyRole::Owner) {
            throw new TeamActionException(__('team.errors.cannot_invite_owner'));
        }

        if ($company->users()->where('email', $email)->exists()) {
            throw new TeamActionException(__('team.errors.already_member'));
        }

        // Re-sending a pending invitation takes no new seat.
        $pending = app(CurrentCompany::class)->runAs($company, fn (): bool => CompanyInvitation::query()
            ->where('email', $email)->whereNull('accepted_at')->where('expires_at', '>', now())->exists());

        if (! $pending) {
            PlanLimits::ensureCanAdd($company, 'users');
        }

        return app(CurrentCompany::class)->runAs($company, function () use ($company, $inviter, $email, $role) {
            $invitation = CompanyInvitation::query()->firstOrNew(['email' => $email]);
            $invitation->fill(['role' => $role, 'invited_by' => $inviter->id]);
            $invitation->accepted_at = null;

            $token = $invitation->refreshToken();
            $invitation->save();

            Notification::route('mail', $email)
                ->notify(new CompanyInvitationNotification($company, $inviter, $token, $role));

            return $invitation;
        });
    }
}
