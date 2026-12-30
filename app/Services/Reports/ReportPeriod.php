<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * A range of calendar days, both ends included, in the company's own dates
 * (orders are dated where the company is).
 */
final readonly class ReportPeriod
{
    public CarbonImmutable $from;

    public CarbonImmutable $to;

    public function __construct(CarbonInterface|string $from, CarbonInterface|string $to)
    {
        $this->from = CarbonImmutable::parse($from)->startOfDay();
        $this->to = CarbonImmutable::parse($to)->startOfDay();

        if ($this->from->gt($this->to)) {
            throw new InvalidArgumentException('A report period cannot end before it starts.');
        }
    }

    /**
     * The last $days days up to and including $today.
     */
    public static function lastDays(CarbonInterface|string $today, int $days): self
    {
        $to = CarbonImmutable::parse($today);

        return new self($to->subDays($days - 1), $to);
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    /**
     * The same number of days just before this period.
     */
    public function previous(): self
    {
        return new self($this->from->subDays($this->days()), $this->from->subDay());
    }

    /**
     * The same dates a year earlier.
     */
    public function yearEarlier(): self
    {
        return new self($this->from->subYearNoOverflow(), $this->to->subYearNoOverflow());
    }

    /**
     * Every date in the period (Y-m-d), oldest first.
     *
     * @return list<string>
     */
    public function dates(): array
    {
        $dates = [];

        for ($day = $this->from; $day->lte($this->to); $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return $dates;
    }
}
