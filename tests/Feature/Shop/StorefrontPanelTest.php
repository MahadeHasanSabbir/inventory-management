<?php

use App\Enums\CompanyRole;
use App\Enums\ShopCouponType;
use App\Enums\ShopPageType;
use App\Enums\WebhookEvent;
use App\Filament\App\Pages\ManageStorefront;
use App\Filament\App\Resources\DeliveryZones\Pages\ManageDeliveryZones;
use App\Filament\App\Resources\ShopBanners\Pages\ManageShopBanners;
use App\Filament\App\Resources\ShopCoupons\Pages\ManageShopCoupons;
use App\Filament\App\Resources\ShopPages\Pages\CreateShopPage;
use App\Filament\App\Resources\ShopPages\Pages\EditShopPage;
use App\Filament\App\Resources\ShopPages\Pages\ListShopPages;
use App\Models\Activity;
use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\ShopBanner;
use App\Models\ShopCoupon;
use App\Models\ShopPage;
use App\Models\Storefront;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Shop\BdPhone;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    [$this->company, $this->user] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT', 'phone' => '01711000000', 'timezone' => 'Asia/Dhaka']);
    onPlan($this->company, 'business');
    $this->actingAs($this->user);
    inAppPanel($this->company);
});

it('sets up the shop, starting from the company\'s details', function () {
    $this->actingAs($owner = User::factory()->create());
    $this->company->addMember($owner, CompanyRole::Owner);

    Livewire::test(ManageStorefront::class)
        ->assertSchemaStateSet(['name' => $this->company->name, 'phone' => '01711000000', 'is_open' => false])
        ->fillForm([
            'is_open' => true,
            'url' => 'http://127.0.0.1:8100',
            'tagline' => ['en' => 'Good tea', 'bn' => 'ভালো চা'],
            'whatsapp' => '01711000000',
            'sslcommerz_enabled' => true,
            'sslcommerz_store_id' => 'store',
            'sslcommerz_store_password' => 'secret-1',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $shop = Storefront::query()->sole();
    expect($shop->is_open)->toBeTrue()
        ->and($shop->tagline)->toBe('Good tea')
        ->and($shop->sslcommerz_store_password)->toBe('secret-1')
        ->and($shop->paymentMethods())->toBe(['cod', 'sslcommerz']);
});

it('keeps the payment password when left empty, and never sends it to the browser', function () {
    Storefront::query()->create(['name' => 'Shop', 'sslcommerz_enabled' => true, 'sslcommerz_store_id' => 'store', 'sslcommerz_store_password' => 'secret-1']);

    Livewire::test(ManageStorefront::class)
        ->assertDontSee('secret-1')
        ->fillForm(['name' => 'New name'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Storefront::query()->sole())->name->toBe('New name')->sslcommerz_store_password->toBe('secret-1');
});

it('leaves where the money goes to the owner and admins', function () {
    $shop = Storefront::query()->create(['name' => 'Shop', 'url' => 'https://shop.example', 'sslcommerz_enabled' => true, 'sslcommerz_sandbox' => false, 'sslcommerz_store_id' => 'store', 'sslcommerz_store_password' => 'secret-1']);
    $mine = ['url' => 'https://mine.example', 'sslcommerz_enabled' => false, 'sslcommerz_sandbox' => true, 'sslcommerz_store_id' => 'mine', 'sslcommerz_store_password' => 'mine'];
    $theirs = $shop->refresh()->only(array_keys($mine));
    $save = fn () => Livewire::test(ManageStorefront::class)->set(array_combine(array_map(fn (string $field): string => 'data.'.$field, array_keys($mine)), $mine))->set('data.name', 'Renamed')->call('save')->assertHasNoFormErrors();

    $save();
    expect($shop->refresh()->only(array_keys($mine)))->toBe($theirs)->and($shop->name)->toBe('Renamed');

    $this->travel(1)->minutes();
    $this->company->addMember($admin = User::factory()->create(), CompanyRole::Admin);
    $this->actingAs($admin);
    $save();
    expect($shop->refresh()->only(array_keys($mine)))->toBe($mine);

    // The trail says that the password changed, not to what.
    $log = Activity::query()->latest('id')->firstOrFail()->toJson();
    expect($log)->toContain('sslcommerz_password_changed_at')->not->toContain('sslcommerz_store_password');
});

it('refuses unusable shop settings', function (string $field, string $value) {
    $this->company->addMember($owner = User::factory()->create(), CompanyRole::Owner);
    $this->actingAs($owner);

    Livewire::test(ManageStorefront::class)->fillForm([$field => $value])->call('save')->assertHasFormErrors([$field]);
})->with([
    ['url', 'http://shop.example.com'],
    ['url', 'https://shop.example.com/path'],
    ['url', 'https://user@shop.example.com'],
    ['facebook_url', 'javascript:alert(1)'],
    ['primary_color', 'red;}'],
    ['ga4_id', "G-1');alert(1)"],
    ['meta_pixel_id', 'abc'],
    ['whatsapp', '12345'],
]);

it('adds banners, areas, coupons and pages', function () {
    Livewire::test(ManageShopBanners::class)
        ->callAction('create', ['title' => ['en' => 'Eid'], 'link' => '/category/tea', 'starts_at' => '2026-12-24 10:00'])
        ->assertHasNoFormErrors();
    Livewire::test(ManageDeliveryZones::class)
        ->callAction('create', ['name' => ['en' => 'Dhaka'], 'charge' => '60', 'free_from' => ''])
        ->assertHasNoFormErrors();
    Livewire::test(ManageShopCoupons::class)
        ->callAction('create', ['code' => 'eid10', 'type' => ShopCouponType::Percent, 'percent' => '10'])
        ->assertHasNoFormErrors();
    Livewire::test(CreateShopPage::class)
        ->fillForm(['type' => ShopPageType::Post, 'title' => ['en' => 'How to brew'], 'body' => ['en' => '<h2>Tea</h2><p>Hot <strong>water</strong>.</p>'], 'published_at' => '2026-12-24 10:00'])
        ->call('create')
        ->assertHasNoFormErrors();

    // Entered in the company's time zone.
    expect(ShopBanner::query()->sole()->starts_at->toIso8601String())->toBe('2026-12-24T04:00:00+00:00')
        ->and(DeliveryZone::query()->sole()->free_from)->toBeNull()
        ->and(ShopCoupon::query()->sole()->code)->toBe('EID10')
        ->and(ShopPage::query()->sole())->slug->toBe('how-to-brew')->body->toBe('<h2>Tea</h2><p>Hot <strong>water</strong>.</p>');
});

it('edits a page without losing its text', function () {
    $page = ShopPage::query()->create(['title' => ['en' => 'About', 'bn' => 'আমাদের কথা'], 'body' => ['en' => '<p>One <a href="/product/tea">tea</a></p>', 'bn' => '<p>এক</p>']]);

    Livewire::test(EditShopPage::class, ['record' => $page->getRouteKey()])
        ->fillForm(['title' => ['en' => 'About us', 'bn' => 'আমাদের কথা']])
        ->call('save')
        ->assertHasNoFormErrors();

    $body = $page->refresh()->getTranslations('body');
    expect($body['en'])->toContain('href="/product/tea"', '>tea</a>')->and($body['bn'])->toBe('<p>এক</p>');
});

it('refuses links that leave the shop unsafely', function (string $link) {
    Livewire::test(ManageShopBanners::class)
        ->callAction('create', ['title' => ['en' => 'Eid'], 'link' => $link])
        ->assertHasFormErrors(['link']);
})->with(['javascript:alert(1)', '//evil.example', '/\\evil.example', 'http://example.com', 'category/tea']);

it('refuses a coupon code already in use, whatever its case', function () {
    ShopCoupon::query()->create(['code' => 'EID10', 'percent' => '10']);

    Livewire::test(ManageShopCoupons::class)
        ->callAction('create', ['code' => 'eid10', 'type' => ShopCouponType::Percent, 'percent' => '10'])
        ->assertHasFormErrors(['code']);
});

it('lets only managers and above change the shop', function (CompanyRole $role, bool $sees, bool $changes) {
    $member = User::factory()->create();
    $this->company->addMember($member, $role);
    $this->actingAs($member);

    expect(ManageStorefront::canAccess())->toBe($changes)
        ->and($member->can('viewAny', ShopPage::class))->toBe($sees)
        ->and($member->can('create', ShopCoupon::class))->toBe($changes);
    Livewire::test(ListShopPages::class)->assertStatus($sees ? 200 : 403);
    Livewire::test(ManageStorefront::class)->assertStatus($changes ? 200 : 403);
})->with([
    [CompanyRole::Owner, true, true],
    [CompanyRole::Admin, true, true],
    [CompanyRole::Viewer, true, false],
    [CompanyRole::Staff, false, false],
    [CompanyRole::Cashier, false, false],
]);

it('reorders banners and tells the shop, but not for viewers', function () {
    Queue::fake();
    WebhookEndpoint::query()->create(['url' => 'https://shop.example/hook', 'events' => [WebhookEvent::ShopUpdated->value]]);
    [$first, $second] = [ShopBanner::query()->create(['title' => ['en' => 'A'], 'position' => 1]), ShopBanner::query()->create(['title' => ['en' => 'B'], 'position' => 2])];
    WebhookDelivery::query()->delete();
    $order = fn (): array => ShopBanner::query()->orderBy('position')->pluck('id')->all();
    $reorder = fn () => Livewire::test(ManageShopBanners::class)->call('reorderTable', [(string) $second->id, (string) $first->id]);

    $viewer = User::factory()->create();
    $this->company->addMember($viewer, CompanyRole::Viewer);
    $this->actingAs($viewer);
    $reorder();
    expect($order())->toBe([$first->id, $second->id])->and(WebhookDelivery::query()->count())->toBe(0);

    $this->actingAs($this->user);
    $reorder();
    expect($order())->toBe([$second->id, $first->id])->and(WebhookDelivery::query()->count())->toBe(1);
});

it('is only there on plans with the API', function () {
    onPlan($this->company, 'starter');

    Livewire::test(ManageStorefront::class)->assertForbidden();
    Livewire::test(ManageDeliveryZones::class)->assertForbidden();
});

it('tells the shop what to read again', function () {
    Queue::fake();
    WebhookEndpoint::query()->create(['url' => 'https://shop.example/hook', 'events' => [WebhookEvent::ShopUpdated->value]]);
    $areas = function (Closure $change): array {
        WebhookDelivery::query()->delete();
        $change();

        return WebhookDelivery::query()->get()->pluck('payload.data.areas')->all();
    };

    $zone = null;
    expect($areas(fn () => Storefront::query()->create(['name' => 'Shop'])))->toBe([['shop']])
        ->and($areas(function () use (&$zone) {
            $zone = DeliveryZone::query()->create(['name' => ['en' => 'Dhaka'], 'charge' => '60']);
        }))->toBe([['shop']])
        ->and($areas(fn () => $zone->update(['charge' => '70'])))->toBe([['shop']])
        ->and($areas(fn () => $zone->update(['charge' => '70'])))->toBe([])
        ->and($areas(fn () => $zone->delete()))->toBe([['shop']])
        ->and($areas(fn () => ShopPage::query()->create(['title' => ['en' => 'About']])))->toBe([['shop', 'pages']])
        ->and($areas(fn () => Category::factory()->create()))->toBe([['categories']]);
});

it('reads a Bangladeshi mobile number however it is written', function (string $written, ?string $phone) {
    expect(BdPhone::normalise($written))->toBe($phone);
})->with([
    ['01711000000', '+8801711000000'],
    ['+880 1711-000000', '+8801711000000'],
    ['8801711000000', '+8801711000000'],
    ['008801711000000', '+8801711000000'],
    ['০১৭১১০০০০০০', '+8801711000000'],
    ['01211000000', null],
    ['0171100000', null],
    ['+1 555 123 4567', null],
    ['01711000000x', null],
]);
