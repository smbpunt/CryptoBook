<?php

namespace App\Tests\Shared\Resolver;

use App\Shared\Resolver\TodayResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class TodayResolverTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function moments(): iterable
    {
        yield 'midday' => ['2026-03-10 12:00 UTC', '2026-03-10'];
        yield 'after midnight in Paris, winter time' => ['2026-03-10 23:30 UTC', '2026-03-11'];
        yield 'before midnight in Paris, summer time' => ['2026-07-10 21:59 UTC', '2026-07-10'];
        yield 'midnight in Paris, summer time' => ['2026-07-10 22:00 UTC', '2026-07-11'];
    }

    #[DataProvider('moments')]
    public function testTodayIsTheParisDateAtMidnightUtc(string $now, string $today): void
    {
        $resolver = new TodayResolver(new MockClock($now));

        self::assertEquals(new \DateTimeImmutable($today.' 00:00', new \DateTimeZone('UTC')), $resolver->today());
    }
}
