<?php

namespace App\Support\Time;

use App\Models\Company;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

class CompanyTime
{
    public static function timezone(): string
    {
        return Company::current()?->timezone ?? config('app.timezone', 'Asia/Makassar');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    public static function parse(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, self::timezone());
    }

    public static function fromUtc(Carbon|CarbonImmutable|\DateTimeInterface|string|null $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->setTimezone(self::timezone());
    }

    public static function toUtc(Carbon|CarbonImmutable|\DateTimeInterface|string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value)->setTimezone('UTC');
    }

    public static function date(Carbon|CarbonImmutable|\DateTimeInterface|string $value): string
    {
        return self::fromUtc($value)?->toDateString() ?? '';
    }

    public static function format(Carbon|CarbonImmutable|\DateTimeInterface|string|null $value, string $format = 'd M Y H:i'): string
    {
        return self::fromUtc($value)?->translatedFormat($format) ?? '—';
    }

    /**
     * Build a company-timezone datetime for a date (Y-m-d) and a time (H:i:s).
     */
    public static function at(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $date.' '.$time, self::timezone());
    }

    public static function rangeToUtc(string $fromDate, string $toDate): array
    {
        return [
            self::at($fromDate, '00:00:00')->setTimezone('UTC'),
            self::at($toDate, '23:59:59')->setTimezone('UTC'),
        ];
    }

    public static function diffMinutes(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) $from->diffInMinutes($to, false);
    }
}
