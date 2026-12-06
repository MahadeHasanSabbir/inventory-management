<?php

use App\Actions\Team\AcceptInvitation;
use App\Actions\Team\InviteMember;
use App\Actions\Team\TeamActionException;
use App\Enums\CompanyRole;
use App\Filament\App\Pages\AcceptInvitation as AcceptInvitationPage;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Notifications\CompanyInvitationNotification;
use Filament\Facades\Filament;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    [$this->company, $this->owner] = companyWithMember(CompanyRole::Owner);
});

/**
 * Invite someone and return the plain token from the sent email.
 */
function inviteAndCaptureToken($company, $inviter, string $email, CompanyRole $role = CompanyRole::Staff): string
{
    app(InviteMember::class)($company, $inviter, $email, $role);

    $token = null;
    Notification::assertSentTo(
        new AnonymousNotifiable,
        CompanyInvitationNotification::class,
        function (CompanyInvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$token) {
            $token = $notification->token;

            return $notifiable->routes['mail'] === Str::lower($email);
        },
    );

    return $token;
}

it('emails an invitation and stores only a hash of the token', function () {
    $token = inviteAndCaptureToken($this->company, $this->owner, 'New@Example.com');

    $invitation = CompanyInvitation::withoutCompanyScope()->sole();

    expect($invitation->email)->toBe('new@example.com')
        ->and($invitation->company_id)->toBe($this->company->id)
        ->and($invitation->token_hash)->toBe(hash('sha256', $token))
        ->and($invitation->token_hash)->not->toBe($token);
});

it('replaces the token when an invitation is resent', function () {
    $first = inviteAndCaptureToken($this->company, $this->owner, 'new@example.com');
    Notification::fake();
    $second = inviteAndCaptureToken($this->company, $this->owner, 'new@example.com');

    expect(CompanyInvitation::findByToken($first))->toBeNull()
        ->and(CompanyInvitation::findByToken($second))->not->toBeNull()
        ->and(CompanyInvitation::withoutCompanyScope()->count())->toBe(1);
});

it('does not let anyone invite an owner', function () {
    app(InviteMember::class)($this->company, $this->owner, 'x@example.com', CompanyRole::Owner);
})->throws(TeamActionException::class);

it('does not let roles without members.invite send invitations', function () {
    $manager = User::factory()->create();
    $this->company->addMember($manager, CompanyRole::Manager);

    app(InviteMember::class)($this->company, $manager, 'x@example.com', CompanyRole::Staff);
})->throws(TeamActionException::class);

it('refuses to invite an existing member', function () {
    app(InviteMember::class)($this->company, $this->owner, $this->owner->email, CompanyRole::Staff);
})->throws(TeamActionException::class);

it('adds the invited user with the invited role', function () {
    $token = inviteAndCaptureToken($this->company, $this->owner, 'cashier@example.com', CompanyRole::Cashier);
    $user = User::factory()->unverified()->create(['email' => 'cashier@example.com']);

    app(AcceptInvitation::class)(CompanyInvitation::findByToken($token), $user);

    expect($user->roleIn($this->company))->toBe(CompanyRole::Cashier)
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(CompanyInvitation::findByToken($token)->accepted_at)->not->toBeNull();
});

it('only accepts the invitation for the invited email', function () {
    $token = inviteAndCaptureToken($this->company, $this->owner, 'invited@example.com');
    $someoneElse = User::factory()->create(['email' => 'other@example.com']);

    app(AcceptInvitation::class)(CompanyInvitation::findByToken($token), $someoneElse);
})->throws(TeamActionException::class);

it('rejects expired invitations', function () {
    useCompany($this->company);
    $invitation = CompanyInvitation::factory()->expired()->create(['email' => 'late@example.com']);
    useCompany(null);

    app(AcceptInvitation::class)($invitation, User::factory()->create(['email' => 'late@example.com']));
})->throws(TeamActionException::class);

it('cannot be accepted twice', function () {
    $token = inviteAndCaptureToken($this->company, $this->owner, 'twice@example.com');
    $user = User::factory()->create(['email' => 'twice@example.com']);
    $invitation = CompanyInvitation::findByToken($token);

    app(AcceptInvitation::class)($invitation, $user);
    app(AcceptInvitation::class)($invitation->fresh(), $user);
})->throws(TeamActionException::class);

it('accepts through the invitation page and opens the company', function () {
    $token = inviteAndCaptureToken($this->company, $this->owner, 'page@example.com');
    $user = User::factory()->create(['email' => 'page@example.com']);

    $this->actingAs($user);
    Filament::setCurrentPanel('app');

    Livewire::test(AcceptInvitationPage::class, ['token' => $token])
        ->assertSee($this->company->name)
        ->callAction('accept')
        ->assertRedirect(Filament::getUrl($this->company));

    expect($user->belongsToCompany($this->company))->toBeTrue();
});

it('sends guests opening an invitation to log in first', function () {
    $token = inviteAndCaptureToken($this->company, $this->owner, 'guest@example.com');

    $this->get("/app/invitations/{$token}")->assertRedirect('/app/login');
});
