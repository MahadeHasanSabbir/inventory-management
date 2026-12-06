<?php

use App\Models\Company;
use App\Models\ExchangeRate;
use App\Support\Money\CurrencyConverter;
use App\Support\Money\MissingExchangeRate;
use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->company = Company::factory()->bangladesh()->create();
    useCompany($this->company);
    $this->converter = app(CurrencyConverter::class);
});

it('uses a rate of one for the base currency', function () {
    expect((string) $this->converter->rate('BDT'))->toBe('1')
        ->and($this->converter->toBase(Money::of(10, 'BDT')))->toEqual(Money::of(10, 'BDT'));
});

it('uses the latest rate on or before the date', function () {
    ExchangeRate::factory()->create(['currency' => 'USD', 'rate' => '110', 'effective_on' => '2026-01-01']);
    ExchangeRate::factory()->create(['currency' => 'USD', 'rate' => '120', 'effective_on' => '2026-06-01']);

    expect((string) $this->converter->rate('USD', Carbon::parse('2026-03-15')))->toBe('110.0000000000')
        ->and((string) $this->converter->rate('USD', Carbon::parse('2026-06-01')))->toBe('120.0000000000');
});

it('converts to and from the base currency, rounding half up', function () {
    ExchangeRate::factory()->create(['currency' => 'USD', 'rate' => '121.555', 'effective_on' => '2026-01-01']);
    $on = Carbon::parse('2026-02-01');

    expect($this->converter->toBase(Money::of('10.00', 'USD'), $on))->toEqual(Money::of('1215.55', 'BDT'))
        ->and($this->converter->fromBase(Money::of('1215.55', 'BDT'), 'USD', $on))->toEqual(Money::of('10.00', 'USD'));
});

it('converts with a fixed document rate', function () {
    expect($this->converter->toBase(Money::of(2, 'EUR'), rate: '130.25'))->toEqual(Money::of('260.50', 'BDT'));
});

it('fails clearly when no rate exists', function () {
    ExchangeRate::factory()->create(['currency' => 'USD', 'rate' => '110', 'effective_on' => '2026-06-01']);

    $this->converter->rate('USD', Carbon::parse('2026-05-31'));
})->throws(MissingExchangeRate::class);

it('never uses another company\'s rates', function () {
    useCompany(Company::factory()->create());
    ExchangeRate::factory()->create(['currency' => 'EUR', 'rate' => '1.2', 'effective_on' => '2026-01-01']);

    useCompany($this->company);

    $this->converter->rate('EUR', Carbon::parse('2026-02-01'));
})->throws(MissingExchangeRate::class);

it('formats money for the current language with western digits', function () {
    app()->setLocale('bn');

    expect(MoneyFormatter::format(Money::of('1234.5', 'BDT')))->toBe('1,234.50৳');

    app()->setLocale('en');

    expect(MoneyFormatter::format(Money::of('1234.5', 'USD')))->toBe('$1,234.50');
});
