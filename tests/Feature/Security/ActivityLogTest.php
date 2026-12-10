<?php

use App\Enums\CompanyRole;
use App\Filament\App\Resources\ActivityLog\Pages\ListActivities;
use App\Models\Activity;
use App\Models\Company;
use App\Models\Customer;
use App\Models\WebhookEndpoint;
use Livewire\Livewire;

beforeEach(function () {
    [$this->company, $this->owner] = companyWithMember(CompanyRole::Owner);
    useCompany($this->company);
});

it('records who created, changed and deleted a record, with only what changed', function () {
    $this->actingAs($this->owner);

    $customer = Customer::factory()->create(['name' => 'Rahim Stores', 'email' => 'rahim@example.com']);
    $customer->update(['name' => 'Rahim Traders']);
    $customer->delete();

    $entries = Activity::query()->where('subject_type', Customer::class)->orderBy('id')->get();

    expect($entries->pluck('event')->all())->toBe(['created', 'updated', 'deleted'])
        ->and($entries->pluck('company_id')->unique()->all())->toBe([$this->company->id])
        ->and($entries->pluck('causer_id')->unique()->all())->toBe([$this->owner->id])
        ->and($entries[1]->changeRows())->toBe(['name' => ['old' => 'Rahim Stores', 'new' => 'Rahim Traders']]);
});

it('never logs secrets', function () {
    WebhookEndpoint::query()->create(['url' => 'https://shop.example.com/hooks', 'events' => ['stock.changed']]);

    $logged = Activity::query()->where('subject_type', WebhookEndpoint::class)->sole()->changeRows();

    expect($logged)->toHaveKey('url')->not->toHaveKey('secret');
});

it('files a new company under itself, even when registered from inside another', function () {
    $other = Company::factory()->create(['name' => 'Second Shop']);

    expect(Activity::withoutCompanyScope()->where('subject_type', Company::class)->where('subject_id', $other->id)->value('company_id'))
        ->toBe($other->id);
});

it('keeps each company\'s activity apart', function () {
    Customer::factory()->create(['name' => 'Ours']);
    [$other] = companyWithMember();
    asCompany($other, fn () => Customer::factory()->create(['name' => 'Theirs']));

    $names = Activity::query()->where('subject_type', Customer::class)->get()
        ->map(fn (Activity $activity) => $activity->changeRows()['name']['new']);

    expect($names->all())->toBe(['Ours']);
});

it('shows the activity log to owners but not staff', function () {
    $this->actingAs($this->owner);
    inAppPanel($this->company);
    Customer::factory()->create(['name' => 'Rahim Stores']);

    Livewire::test(ListActivities::class)
        ->assertOk()
        ->assertCanSeeTableRecords(Activity::query()->where('subject_type', Customer::class)->get());

    $this->actingAs(memberWith($this->company, CompanyRole::Staff))
        ->get("/app/{$this->company->slug}/activity-log")
        ->assertForbidden();
});

it('prunes old entries across companies', function () {
    Customer::factory()->create();
    Activity::query()->update(['created_at' => now()->subDays(400)]);
    useCompany(null);

    $this->artisan('model:prune', ['--model' => [Activity::class]])->assertSuccessful();

    expect(Activity::withoutCompanyScope()->count())->toBe(0);
});
