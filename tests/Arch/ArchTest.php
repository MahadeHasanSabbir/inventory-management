<?php

use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;

arch('tenant models are scoped to a company')
    ->expect('App\Models')
    ->classes()
    ->toUseTrait(BelongsToCompany::class)
    ->ignoring([
        // Platform-level models; access is checked through membership instead.
        Company::class,
        User::class,
    ]);

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('actions do not depend on Filament')
    ->expect('App\Actions')
    ->not->toUse('Filament');
