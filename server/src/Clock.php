<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/** Current time in UTC. Tests can fix the time with Clock::set(). */
final class Clock
{
    private static ?\DateTimeImmutable $fixed = null;

    public static function now(): \DateTimeImmutable
    {
        return self::$fixed ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public static function set(?\DateTimeImmutable $t): void
    {
        self::$fixed = $t?->setTimezone(new \DateTimeZone('UTC'));
    }

    public static function lagos(): \DateTimeImmutable
    {
        return self::now()->setTimezone(new \DateTimeZone('Africa/Lagos'));
    }
}
