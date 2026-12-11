<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Order references: TJ-YYMMDD-XXXXX, the date in Lagos time and 5 characters drawn with random_int()
 * from an alphabet without look-alike characters (no 0/O, 1/I). The database's UNIQUE index is the
 * final guarantee; OrderService retries with a new reference on the rare collision.
 */
final class ReferenceGenerator
{
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    public const PATTERN = '/^TJ-\d{6}-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{5}$/';

    /** @var (\Closure(int,int):int)|null */
    private ?\Closure $random;

    /** @param (callable(int,int):int)|null $random for tests only */
    public function __construct(?callable $random = null)
    {
        $this->random = $random === null ? null : \Closure::fromCallable($random);
    }

    public function generate(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $s = '';
        for ($i = 0; $i < 5; $i++) {
            $n = $this->random !== null ? ($this->random)(0, $max) : random_int(0, $max);
            $s .= self::ALPHABET[$n];
        }
        return 'TJ-' . Clock::lagos()->format('ymd') . '-' . $s;
    }
}
