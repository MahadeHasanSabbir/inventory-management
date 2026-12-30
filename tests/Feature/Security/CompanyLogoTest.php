<?php

use App\Enums\CompanyRole;
use App\Filament\App\Pages\Tenancy\EditCompanyProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    [$this->company, $this->owner] = companyWithMember(CompanyRole::Owner);
    $this->actingAs($this->owner);
    inAppPanel($this->company);
});

it('saves a photo as the logo and keeps it on the next save', function () {
    Livewire::test(EditCompanyProfile::class)
        ->fillForm(['logo_path' => UploadedFile::fake()->image('logo.png')])
        ->call('save')
        ->assertHasNoFormErrors();
    $path = $this->company->fresh()->logo_path;
    expect($path)->toStartWith('company-logos/');

    Livewire::test(EditCompanyProfile::class)->call('save')->assertHasNoFormErrors();
    expect($this->company->fresh()->logo_path)->toBe($path);
});

it('refuses SVG logos and paths sent by the browser', function () {
    Livewire::test(EditCompanyProfile::class)
        ->fillForm(['logo_path' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')->mimeType('image/svg+xml')])
        ->call('save')
        ->assertHasFormErrors(['logo_path']);

    Storage::disk('public')->put('company-logos/theirs.png', 'x');
    Livewire::test(EditCompanyProfile::class)
        ->set('data.logo_path', ['x' => 'company-logos/theirs.png'])
        ->call('save')
        ->assertHasFormErrors(['logo_path']);

    expect($this->company->fresh()->logo_path)->toBeNull();
});
