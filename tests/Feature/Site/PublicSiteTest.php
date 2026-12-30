<?php

use App\Enums\LeadStatus;
use App\Filament\Admin\Resources\Leads\Pages\ListLeads;
use App\Models\Lead;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('renders every public page, in both languages', function (string $locale, string $headline) {
    $this->withSession(['locale' => $locale]);

    $this->get('/')->assertOk()->assertSee($headline)->assertSee(route('filament.app.auth.register'));
    $this->get('/pricing')->assertOk();
    $this->get('/contact')->assertOk();
})->with([
    ['en', 'Know what you have'],
    ['bn', 'কী আছে, কোথায় আছে'],
]);

it('shows plan prices in the chosen currency, defaulting by language', function () {
    $this->get('/pricing?currency=USD')->assertOk()->assertSee('$19')->assertSee('$99');
    $this->get('/pricing?currency=BDT')->assertOk()->assertDontSee('$19');
    $this->get('/pricing?currency=EUR')->assertOk()->assertSee('$19');
    $this->withSession(['locale' => 'bn'])->get('/pricing')->assertOk()->assertDontSee('$19');
});

it('saves contact messages as leads', function () {
    $this->post('/contact', [
        'name' => 'Karim',
        'email' => 'karim@example.com',
        'company_name' => 'Karim Pharma',
        'message' => 'We have three branches and want a demo.',
    ])->assertRedirect('/contact')->assertSessionHas('status');

    $lead = Lead::query()->sole();

    expect($lead->email)->toBe('karim@example.com')
        ->and($lead->status)->toBe(LeadStatus::New)
        ->and($lead->locale)->toBe('en');
});

it('refuses incomplete messages and bots that fill in the hidden field', function () {
    $this->post('/contact', ['name' => 'Karim', 'email' => 'not-an-email', 'message' => 'short'])
        ->assertSessionHasErrors(['email', 'message']);

    $this->post('/contact', ['name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'Buy cheap things now!!', 'website' => 'http://spam.test'])
        ->assertSessionHasErrors('website');

    expect(Lead::query()->count())->toBe(0);
});

it('limits how often one visitor can send messages', function () {
    $message = ['name' => 'Karim', 'email' => 'karim@example.com', 'message' => 'We have three branches and want a demo.'];

    foreach (range(1, 5) as $attempt) {
        $this->post('/contact', $message)->assertRedirect();
    }

    $this->post('/contact', $message)->assertTooManyRequests();
});

it('lets platform admins work through leads', function () {
    $lead = Lead::query()->create(['name' => 'Karim', 'email' => 'karim@example.com', 'message' => 'Demo please', 'locale' => 'bn']);
    $admin = User::factory()->superAdmin()->create(['has_email_authentication' => true]);

    $this->actingAs($admin)->get('/admin/leads')->assertOk()->assertSee('Karim');

    Filament::setCurrentPanel('admin');
    Livewire::test(ListLeads::class)->callTableAction('mark_contacted', $lead);

    expect($lead->fresh()->status)->toBe(LeadStatus::Contacted);
});
