<?php

use App\Enums\CompanyRole;
use App\Filament\Auth\EditProfile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    config(['session.driver' => 'database']);
    [$this->company, $this->user] = companyWithMember(CompanyRole::Staff);
    $this->actingAs($this->user);
    inAppPanel($this->company);

    $session = fn (string $id, string $agent) => [
        'id' => $id, 'user_id' => $this->user->id, 'ip_address' => '10.0.0.9',
        'user_agent' => $agent, 'payload' => '', 'last_activity' => now()->subHour()->timestamp,
    ];

    DB::table('sessions')->insert([
        $session('other-phone', 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36'),
        $session('other-laptop', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Gecko/20100101 Firefox/133.0'),
    ]);
});

it('lists the browsers the user is signed in on', function () {
    Livewire::test(EditProfile::class)
        ->assertSee('Chrome on Android')
        ->assertSee('Firefox on Windows');
});

it('signs out the other browsers after checking the password', function () {
    Livewire::test(EditProfile::class)
        ->callAction('logoutOtherSessions', ['password' => 'wrong'])
        ->assertHasActionErrors(['password']);

    expect(DB::table('sessions')->count())->toBe(2);

    Livewire::test(EditProfile::class)
        ->callAction('logoutOtherSessions', ['password' => 'password'])
        ->assertHasNoActionErrors()
        ->assertNotified();

    expect(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(0);
});
