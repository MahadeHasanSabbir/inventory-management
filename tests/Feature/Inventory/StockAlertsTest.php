<?php

use App\Enums\CompanyRole;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Jobs\SendInventoryDigest;
use App\Models\Batch;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\InventoryDigestNotification;
use App\Notifications\LowStockNotification;
use App\Services\Inventory\StockService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    [$this->company, $this->manager] = companyWithMember(CompanyRole::Manager, ['timezone' => 'Asia/Dhaka']);
    $this->cashier = User::factory()->create();
    $this->company->addMember($this->cashier, CompanyRole::Cashier);
    useCompany($this->company);
    $this->stock = app(StockService::class);
    $this->warehouse = Warehouse::factory()->create();
});

it('alerts stock managers once, when stock falls to the reorder point', function () {
    Notification::fake();
    $item = ProductVariant::factory()->create(['reorder_point' => '5']);
    $this->stock->receive($item, $this->warehouse, 10, StockMovementType::Purchase);

    $this->stock->issue($item, $this->warehouse, 4, StockMovementType::Sale); // 6 left: fine
    Notification::assertNothingSent();

    $this->stock->issue($item, $this->warehouse, 1, StockMovementType::Sale); // 5 left: alert
    $this->stock->issue($item, $this->warehouse, 1, StockMovementType::Sale); // 4 left: already alerted

    Notification::assertSentToTimes($this->manager, LowStockNotification::class, 1);
    Notification::assertNotSentTo($this->cashier, LowStockNotification::class);
});

it('writes the alert in the recipient\'s language', function () {
    $this->manager->forceFill(['locale' => 'bn'])->save();
    $item = ProductVariant::factory()
        ->for(Product::factory()->state(['name' => ['en' => 'Tea', 'bn' => 'চা']]))
        ->create(['reorder_point' => '1']);
    $this->stock->receive($item, $this->warehouse, 2, StockMovementType::Purchase);

    $this->stock->issue($item, $this->warehouse, 1, StockMovementType::Sale);

    $data = $this->manager->notifications()->sole()->data;

    expect($data['title'])->toContain('চা');
});

it('emails a digest of low stock and expiring batches', function () {
    Notification::fake();
    $low = ProductVariant::factory()->create(['reorder_point' => '10', 'sku' => 'LOW-1']);
    $this->stock->receive($low, $this->warehouse, 3, StockMovementType::Purchase);

    $rice = ProductVariant::factory()->for(Product::factory()->tracking(TrackingMode::Batch))->create();
    $soon = Batch::factory()->for($rice, 'variant')->expiresOn(now()->addDays(5)->toDateString())->create(['lot_number' => 'SOON']);
    $far = Batch::factory()->for($rice, 'variant')->expiresOn(now()->addYear()->toDateString())->create(['lot_number' => 'FAR']);
    $this->stock->receive($rice, $this->warehouse, 2, StockMovementType::Purchase, batch: $soon);
    $this->stock->receive($rice, $this->warehouse, 2, StockMovementType::Purchase, batch: $far);

    useCompany(null);
    dispatch_sync(new SendInventoryDigest($this->company->id));

    Notification::assertSentTo($this->manager, InventoryDigestNotification::class, function (InventoryDigestNotification $digest) {
        $mail = implode("\n", $digest->toMail($this->manager)->introLines);

        return collect($digest->lowStock)->pluck('sku')->all() === ['LOW-1']
            && collect($digest->expiring)->pluck('lot')->all() === ['SOON']
            && str_contains($mail, 'LOW-1') && str_contains($mail, 'SOON');
    });
    Notification::assertNotSentTo($this->cashier, InventoryDigestNotification::class);
});

it('sends no digest when nothing needs attention', function () {
    Notification::fake();
    useCompany(null);

    dispatch_sync(new SendInventoryDigest($this->company->id));

    Notification::assertNothingSent();
});

it('queues digests at 08:00 in each company\'s own timezone', function () {
    Bus::fake();
    $london = Company::factory()->create(['timezone' => 'Europe/London']);
    useCompany(null);

    // 02:00 UTC is 08:00 in Dhaka (UTC+6) and 02:00 in London (winter).
    Carbon::setTestNow(Carbon::parse('2026-12-07 02:00:00', 'UTC'));

    $this->artisan('inventory:send-digests')->assertSuccessful();

    Bus::assertDispatched(SendInventoryDigest::class, fn ($job) => $job->companyId === $this->company->id);
    Bus::assertNotDispatched(SendInventoryDigest::class, fn ($job) => $job->companyId === $london->id);

    Carbon::setTestNow();
});
