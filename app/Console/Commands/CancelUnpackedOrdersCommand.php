<?php

namespace App\Console\Commands;

use App\Actions\Sales\CancelUnpackedShopOrder;
use App\Enums\DeliveryStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\ShopPaymentMethod;
use App\Models\Company;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\Storefront;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('shop:cancel-unpacked')]
#[Description('Cancel online cash orders that were not packed in the days their shop allows')]
class CancelUnpackedOrdersCommand extends Command
{
    /** Per run, so one shop can't keep the others' orders waiting. */
    private const int LIMIT_PER_COMPANY = 100;

    public function handle(CurrentCompany $current, CancelUnpackedShopOrder $cancel): int
    {
        $cancelled = 0;

        foreach (Storefront::withoutCompanyScope()->whereNotNull('cod_cancel_days')->get() as $shop) {
            $before = now()->subDays((int) $shop->cod_cancel_days);
            $due = SalesOrderDelivery::withoutCompanyScope()
                ->where('company_id', $shop->company_id)
                ->where('status', DeliveryStatus::Pending)
                ->where('payment_method', ShopPaymentMethod::CashOnDelivery)
                ->where('created_at', '<=', $before)
                ->where(fn ($query) => $query->whereNull('changed_at')->orWhere('changed_at', '<=', $before))
                ->whereIn('sales_order_id', SalesOrder::withoutCompanyScope()
                    ->select('id')
                    ->where('company_id', $shop->company_id)
                    ->where('status', SalesOrderStatus::Confirmed)
                    ->where('paid_total', 0))
                ->oldest('id')
                ->limit(self::LIMIT_PER_COMPANY)
                ->pluck('sales_order_id');

            foreach ($due as $id) {
                // One order's trouble must not keep the others waiting.
                try {
                    $cancelled += (int) $current->runAs(
                        Company::query()->findOrFail($shop->company_id),
                        fn (): bool => $cancel(SalesOrder::query()->findOrFail($id)),
                    );
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        $this->info("Cancelled {$cancelled} unpacked order(s).");

        return self::SUCCESS;
    }
}
