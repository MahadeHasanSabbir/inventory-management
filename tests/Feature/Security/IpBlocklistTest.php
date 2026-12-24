<?php

use App\Enums\CompanyRole;
use App\Enums\IpBlockReason;
use App\Enums\LoginEventType;
use App\Events\LoginLockedOut;
use App\Filament\Admin\Resources\BlockedIps\Pages\ManageBlockedIps;
use App\Filament\Admin\Resources\LoginEvents\Pages\ListLoginEvents;
use App\Models\BlockedIp;
use App\Models\LoginEvent;
use App\Models\User;
use App\Support\Security\IpBlocklist;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

const ATTACKER = '45.33.32.156';

/**
 * Send the next requests from this address.
 */
function from(string $ip): void
{
    test()->withServerVariables(['REMOTE_ADDR' => $ip]);
}

function strikeOut(IpBlockReason $reason, string $ip = ATTACKER): void
{
    foreach (range(1, config("security.ip_block.attempts.{$reason->value}")) as $attempt) {
        IpBlocklist::strike($reason, $ip);
    }
}

describe('manual blocks', function () {
    it('refuses everyone from the address, signed in or with a valid token', function () {
        [$company, $owner] = companyWithMember(CompanyRole::Owner);
        $token = apiToken($company);
        IpBlocklist::block(ATTACKER, now()->addDay());

        from(ATTACKER);
        $this->get('/')->assertForbidden()->assertSee(__('security.blocked_ips.refused'));
        $this->actingAs($owner)->get("/app/{$company->slug}")->assertForbidden();
        api($token)->getJson('/api/v1/categories')->assertForbidden()->assertJsonPath('error.code', 'ip_blocked');

        from('45.33.32.157');
        $this->get('/')->assertOk();
    });

    it('covers ranges, and ends on time or when lifted', function () {
        $block = IpBlocklist::block('45.33.32.0/24', now()->addHour());

        from(ATTACKER);
        $this->get('/')->assertForbidden();

        $block->delete();
        $this->get('/')->assertOk();

        IpBlocklist::block(ATTACKER, now()->addHour());
        $this->get('/')->assertForbidden();
        $this->travel(61)->minutes();
        $this->get('/')->assertOk();
    });

    it('never blocks the addresses on the safe list', function () {
        config(['security.ip_block.never' => ['45.33.32.0/24']]);
        IpBlocklist::block(ATTACKER);
        strikeOut(IpBlockReason::Login);

        from(ATTACKER);
        $this->get('/')->assertOk();
        expect(BlockedIp::query()->count())->toBe(1);
    });
});

describe('automatic blocks', function () {
    it('refuses guests, but not people who are signed in', function () {
        [$company, $owner] = companyWithMember(CompanyRole::Owner);
        strikeOut(IpBlockReason::Login);

        $block = BlockedIp::query()->sole();
        expect($block->reason)->toBe(IpBlockReason::Login)
            ->and($block->blocked_until->isFuture())->toBeTrue();

        from(ATTACKER);
        $this->get('/app/login')->assertForbidden();
        $this->get('/')->assertForbidden();
        $this->actingAs($owner)->get("/app/{$company->slug}")->assertOk();
    });

    it('lets customers come back from the payment page, who have no session there', function () {
        strikeOut(IpBlockReason::Login);

        from(ATTACKER);
        $this->get('/billing/sslcommerz/return/cancel')->assertRedirect('/');
    });

    it('waits for the last attempt, within the window', function () {
        config(['security.ip_block.attempts.login' => 3]);

        IpBlocklist::strike(IpBlockReason::Login, ATTACKER);
        IpBlocklist::strike(IpBlockReason::Login, ATTACKER);
        $this->travel(11)->minutes();
        IpBlocklist::strike(IpBlockReason::Login, ATTACKER);
        IpBlocklist::strike(IpBlockReason::Login, ATTACKER);
        expect(BlockedIp::query()->exists())->toBeFalse();

        IpBlocklist::strike(IpBlockReason::Login, ATTACKER);
        expect(BlockedIp::query()->exists())->toBeTrue();
    });

    it('never blocks private addresses, where our own proxy is', function (string $ip) {
        strikeOut(IpBlockReason::Login, $ip);

        expect(BlockedIp::query()->exists())->toBeFalse();
    })->with(['127.0.0.1', '10.0.0.5', '192.168.1.1', '::1']);

    it('blocks the whole network of an IPv6 attacker', function () {
        strikeOut(IpBlockReason::Login, '2a01:4f8:1:2::a');

        expect(BlockedIp::query()->sole()->address)->toBe('2a01:4f8:1:2::/64')
            ->and(IpBlocklist::isBlocked('2a01:4f8:1:2:ffff::b', guest: true))->toBeTrue()
            ->and(IpBlocklist::isBlocked('2a01:4f8:1:3::a', guest: true))->toBeFalse();
    });

    it('does not replace a block that is still on', function () {
        IpBlocklist::block(ATTACKER, null, 'Known attacker');
        strikeOut(IpBlockReason::Login);

        expect(BlockedIp::query()->sole()->reason)->toBe(IpBlockReason::Manual);
    });

    it('can be turned off', function () {
        config(['security.ip_block.automatic' => false]);
        strikeOut(IpBlockReason::Login);

        expect(BlockedIp::query()->exists())->toBeFalse();
    });

    it('counts failed and locked out sign-ins', function () {
        config(['security.ip_block.attempts.login' => 2]);
        request()->server->set('REMOTE_ADDR', ATTACKER);

        auth()->attempt(['email' => 'nobody@example.com', 'password' => 'wrong']);
        expect(BlockedIp::query()->exists())->toBeFalse();
        LoginLockedOut::dispatch('nobody@example.com');

        expect(BlockedIp::query()->sole()->address)->toBe(ATTACKER);
    });

    it('blocks vulnerability scanners', function () {
        from(ATTACKER);

        foreach (['.env', 'wp-login.php', '.git/config', 'admin/.env', 'phpmyadmin/index.php'] as $path) {
            $this->get('/'.$path)->assertNotFound();
        }

        expect(BlockedIp::query()->sole()->reason)->toBe(IpBlockReason::Probe);
        $this->get('/')->assertForbidden();
    });
});

describe('API tokens', function () {
    it('limits requests with a bad token per address, never those with a good one', function () {
        config(['security.api_failed_tokens_per_minute' => 2]);
        [$company] = companyWithMember(CompanyRole::Owner);
        $token = apiToken($company);

        from(ATTACKER);
        api('1|wrong')->getJson('/api/v1/categories')->assertUnauthorized();
        api('1|wrong')->getJson('/api/v1/categories')->assertUnauthorized();
        api('1|wrong')->getJson('/api/v1/categories')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'too_many_requests');

        api($token)->getJson('/api/v1/categories')->assertOk();

        from('45.33.32.157');
        api('1|wrong')->getJson('/api/v1/categories')->assertUnauthorized();
    });

    it('blocks an address that keeps guessing, but lets its valid tokens through', function () {
        config(['security.ip_block.attempts.api' => 2]);
        [$company] = companyWithMember(CompanyRole::Owner);
        $token = apiToken($company);

        from(ATTACKER);
        api('1|wrong')->getJson('/api/v1/categories')->assertUnauthorized();
        api('1|wrong')->getJson('/api/v1/categories')->assertForbidden()->assertJsonPath('error.code', 'ip_blocked');
        api($token)->getJson('/api/v1/categories')->assertOk();

        expect(BlockedIp::query()->sole()->reason)->toBe(IpBlockReason::Api);
    });
});

describe('admin panel', function () {
    it('blocks and unblocks an address', function () {
        $admin = inAdminPanel();

        $page = Livewire::test(ManageBlockedIps::class)
            ->callAction(CreateAction::class, ['address' => ATTACKER, 'hours' => 0, 'note' => 'Spam'])
            ->assertHasNoFormErrors();

        $block = BlockedIp::query()->sole();
        expect($block->blocked_until)->toBeNull()
            ->and($block->reason)->toBe(IpBlockReason::Manual)
            ->and($block->blocked_by)->toBe($admin->id);

        $page->assertCanSeeTableRecords([$block])->callAction(TestAction::make(DeleteAction::class)->table($block));
        expect(IpBlocklist::isBlocked(ATTACKER, guest: true))->toBeFalse();
    });

    it('refuses bad input, very wide ranges and your own address', function (string $address) {
        inAdminPanel();

        Livewire::test(ManageBlockedIps::class)
            ->callAction(CreateAction::class, ['address' => $address, 'hours' => 24])
            ->assertHasFormErrors(['address']);
    })->with(['nonsense', '45.33.32.0/99', '45.33.32.0/x', '45.0.0.0/8', '2a01::/16', '127.0.0.1', '127.0.0.0/24']);

    it('blocks from the sign-in log', function () {
        inAdminPanel();
        $event = LoginEvent::query()->create(['email' => 'a@example.com', 'event' => LoginEventType::Failed, 'ip_address' => ATTACKER]);

        Livewire::test(ListLoginEvents::class)
            ->callAction(TestAction::make('blockIp')->table($event), ['address' => ATTACKER, 'hours' => 24])
            ->assertHasNoFormErrors();

        expect(IpBlocklist::isBlocked(ATTACKER, guest: true))->toBeTrue();
    });

    it('is for platform admins only', function () {
        $this->actingAs(User::factory()->create())->get('/admin/blocked-ips')->assertForbidden();
    });
});

it('lifts every block on an address from the command line', function () {
    IpBlocklist::block(ATTACKER);
    IpBlocklist::block('45.33.32.0/24');
    IpBlocklist::block('8.8.8.8');

    $this->artisan('app:unblock-ip', ['ip' => ATTACKER])->assertSuccessful();
    $this->artisan('app:unblock-ip', ['ip' => 'nonsense'])->assertFailed();

    expect(BlockedIp::query()->pluck('address')->all())->toBe(['8.8.8.8']);
});

it('prunes blocks that ended long ago', function () {
    IpBlocklist::block(ATTACKER, now()->subDays(31));
    IpBlocklist::block('8.8.8.8');

    $this->artisan('model:prune', ['--model' => [BlockedIp::class]])->assertSuccessful();

    expect(BlockedIp::query()->pluck('address')->all())->toBe(['8.8.8.8']);
});
