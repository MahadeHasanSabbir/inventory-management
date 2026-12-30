<?php

namespace App\Console\Commands;

use App\Actions\Sales\ExpireShopOrder;
use App\Enums\ShopPaymentStatus;
use App\Models\Company;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\ShopPayment;
use App\Services\Shop\ShopPayments;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Also looks for payments whose notice never arrived: hourly for a day, so
 * money for an order that was cancelled meanwhile doesn't go unnoticed.
 */
#[Signature('shop:expire-orders')]
#[Description('Cancel online orders that were not paid in time, and look for payments we were not told about')]
class ExpireShopOrdersCommand extends Command
{
    /** Per run, so one shop can't keep the others' orders waiting. */
    private const int LIMIT_PER_COMPANY = 50;

    /** Well within the time the scheduler keeps a second run away. */
    private const int MAX_MINUTES = 5;

    public function handle(CurrentCompany $current, ExpireShopOrder $expire, ShopPayments $payments): int
    {
        $cancelled = 0;
        $until = now()->addMinutes(self::MAX_MINUTES);

        $due = SalesOrderDelivery::withoutCompanyScope()
            ->where('payment_expires_at', '<=', now())
            ->oldest('payment_expires_at')
            ->groupLimit(self::LIMIT_PER_COMPANY, 'company_id')
            ->get();

        foreach ($this->inTurn($due, $until) as $delivery) {
            $this->attempt($current, $delivery->company_id, function () use ($expire, $delivery, &$cancelled): void {
                $cancelled += (int) $expire(SalesOrder::query()->findOrFail($delivery->sales_order_id));
            });
        }

        $silent = ShopPayment::withoutCompanyScope()
            ->where('status', ShopPaymentStatus::Pending)
            ->whereBetween('created_at', [now()->subDay(), now()->subHour()])
            ->where(fn ($query) => $query->whereNull('checked_at')->orWhere('checked_at', '<=', now()->subHour()))
            ->oldest('id')
            ->groupLimit(self::LIMIT_PER_COMPANY, 'company_id')
            ->get();

        foreach ($this->inTurn($silent, $until) as $payment) {
            $this->attempt($current, $payment->company_id, fn () => $payments->checkPayment($payment));
        }

        $this->info("Cancelled {$cancelled} unpaid order(s).");

        return self::SUCCESS;
    }

    /**
     * Company by company until the time is up, starting with another one each
     * time: when a run ends early, it isn't always the same ones that wait.
     *
     * @template T of SalesOrderDelivery|ShopPayment
     *
     * @param  Collection<int, T>  $records
     * @return iterable<T>
     */
    private function inTurn(Collection $records, CarbonInterface $until): iterable
    {
        return $records->groupBy('company_id')->shuffle()->flatten(1)->lazy()->takeUntilTimeout($until);
    }

    /**
     * One order's trouble must not keep the others waiting.
     *
     * @param  Closure(): mixed  $work
     */
    private function attempt(CurrentCompany $current, int $companyId, Closure $work): void
    {
        try {
            $current->runAs(Company::query()->findOrFail($companyId), $work);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
