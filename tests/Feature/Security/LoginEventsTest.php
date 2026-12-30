<?php

use App\Enums\LoginEventType;
use App\Filament\Auth\Login;
use App\Models\LoginEvent;
use App\Models\User;
use App\Support\Security\LoginThrottle;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->user = User::factory()->create(['email' => 'sam@example.com']);
    LoginThrottle::clear('sam@example.com');
});

function attemptLogin(string $email, string $password): void
{
    // Filament's own limit is per IP; vary it so only the email lockout counts.
    request()->server->set('REMOTE_ADDR', '10.0.0.'.random_int(1, 250));

    Livewire::test(Login::class)
        ->fillForm(['email' => $email, 'password' => $password])
        ->call('authenticate');
}

it('records sign-ins and failed attempts with the address and browser', function () {
    attemptLogin('sam@example.com', 'wrong-password');
    attemptLogin('sam@example.com', 'password');

    $events = LoginEvent::query()->orderBy('id')->get();

    expect($events->pluck('event')->all())->toBe([LoginEventType::Failed, LoginEventType::Login])
        ->and($events->pluck('user_id')->unique()->all())->toBe([$this->user->id])
        ->and($events->first()->email)->toBe('sam@example.com')
        ->and($events->first()->ip_address)->not->toBeNull();
});

it('records attempts on unknown emails without a user', function () {
    attemptLogin('nobody@example.com', 'secret');

    $event = LoginEvent::query()->sole();

    expect($event->event)->toBe(LoginEventType::Failed)
        ->and($event->user_id)->toBeNull()
        ->and($event->email)->toBe('nobody@example.com');
});

it('locks an email out after too many failures from anywhere, even with the right password', function () {
    config(['security.lockout.max_attempts' => 3]);

    foreach (range(1, 3) as $attempt) {
        attemptLogin('sam@example.com', 'wrong-password');
    }

    attemptLogin('sam@example.com', 'password');

    expect(auth()->check())->toBeFalse()
        ->and(LoginEvent::query()->where('event', LoginEventType::Lockout)->where('email', 'sam@example.com')->exists())->toBeTrue()
        ->and(LoginEvent::query()->where('event', LoginEventType::Login)->exists())->toBeFalse();
});

it('clears the failure count after a successful sign-in', function () {
    config(['security.lockout.max_attempts' => 3]);

    attemptLogin('sam@example.com', 'wrong-password');
    attemptLogin('sam@example.com', 'wrong-password');
    attemptLogin('sam@example.com', 'password');
    auth()->logout();
    attemptLogin('sam@example.com', 'wrong-password');
    attemptLogin('sam@example.com', 'password');

    expect(auth()->check())->toBeTrue();
});

it('records sign-outs', function () {
    $this->actingAs($this->user);
    auth()->logout();

    expect(LoginEvent::query()->sole()->event)->toBe(LoginEventType::Logout);
});

it('shows the sign-in log to platform admins only', function () {
    $admin = User::factory()->superAdmin()->create(['has_email_authentication' => true]);
    LoginEvent::query()->create(['user_id' => $this->user->id, 'email' => 'sam@example.com', 'event' => LoginEventType::Failed, 'ip_address' => '10.1.2.3']);

    $this->actingAs($admin)->get('/admin/login-events')->assertOk()->assertSee('10.1.2.3');
    $this->actingAs($this->user)->get('/admin/login-events')->assertForbidden();
});

it('prunes old sign-in records', function () {
    $old = LoginEvent::query()->create(['email' => 'a@example.com', 'event' => LoginEventType::Failed]);
    $old->forceFill(['created_at' => now()->subDays(200)])->save();
    LoginEvent::query()->create(['email' => 'b@example.com', 'event' => LoginEventType::Failed]);

    $this->artisan('model:prune', ['--model' => [LoginEvent::class]])->assertSuccessful();

    expect(LoginEvent::query()->pluck('email')->all())->toBe(['b@example.com']);
});
