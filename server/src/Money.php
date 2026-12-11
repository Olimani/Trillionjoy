<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

final class Money
{
    /** 30000000 kobo -> "₦300,000"; kobo shown only when not zero. */
    public static function naira(int $kobo): string
    {
        $s = '₦' . number_format(intdiv($kobo, 100));
        $k = $kobo % 100;
        return $k === 0 ? $s : $s . '.' . sprintf('%02d', $k);
    }
}
