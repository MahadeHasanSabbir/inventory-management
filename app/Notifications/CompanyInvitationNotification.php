<?php

namespace App\Notifications;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CompanyInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Company $company,
        public readonly User $inviter,
        #[\SensitiveParameter] public readonly string $token,
        public readonly CompanyRole $role,
    ) {
        // Written in the company's default language: the invitee may not have an account yet.
        $this->locale($company->default_locale);
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('team.invitation_mail.subject', ['company' => $this->company->name]))
            ->line(__('team.invitation_mail.intro', [
                'inviter' => $this->inviter->name,
                'company' => $this->company->name,
                'role' => $this->role->getLabel(),
            ]))
            ->action(__('team.invitation_mail.action'), route('filament.app.invitations.accept', ['token' => $this->token]))
            ->line(__('team.invitation_mail.expiry', ['days' => CompanyInvitation::VALID_DAYS]))
            ->line(__('team.invitation_mail.ignore'));
    }
}
