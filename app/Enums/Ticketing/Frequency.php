<?php

namespace App\Enums\Ticketing;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

enum Frequency: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function describe(int $interval): string
    {
        $unit = match ($this) {
            self::Daily => 'day',
            self::Weekly => 'week',
            self::Monthly => 'month',
            self::Yearly => 'year',
        };

        return $interval === 1 ? "Every $unit" : "Every $interval {$unit}s";
    }

    /**
     * First occurrence strictly after $after. Always counted from the start date,
     * so a schedule that starts on the 31st returns to the 31st after February.
     */
    public function nextAfter(CarbonInterface $start, int $interval, CarbonInterface $after): CarbonImmutable
    {
        $start = CarbonImmutable::parse($start->toDateString());
        $after = CarbonImmutable::parse($after->toDateString());
        $interval = max(1, $interval);

        if ($start->gt($after)) {
            return $start;
        }

        if ($this === self::Daily || $this === self::Weekly) {
            $step = $interval * ($this === self::Weekly ? 7 : 1);

            return $start->addDays((intdiv((int) $start->diffInDays($after), $step) + 1) * $step);
        }

        $step = $interval * ($this === self::Yearly ? 12 : 1);
        for ($n = 1; ($date = $start->addMonthsNoOverflow($n * $step))->lte($after); $n++);

        return $date;
    }
}
