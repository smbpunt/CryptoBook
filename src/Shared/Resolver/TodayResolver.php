<?php

namespace App\Shared\Resolver;

use Psr\Clock\ClockInterface;

/**
 * Today for the users, who are in France, while PHP runs in UTC.
 */
final readonly class TodayResolver
{
    public const string TIMEZONE = 'Europe/Paris';

    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    /**
     * The current Paris date, as a DateType stores it: midnight UTC of that date.
     */
    public function today(): \DateTimeImmutable
    {
        $day = $this->clock->now()->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d');

        return new \DateTimeImmutable($day, new \DateTimeZone('UTC'));
    }
}
