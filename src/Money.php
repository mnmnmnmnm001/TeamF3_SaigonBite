<?php
declare(strict_types=1);

namespace SaigonBite;

final class Money
{
    /** Exact 2-decimal string for a DECIMAL(12,2) column. */
    public static function dec(float|int|string $x): string
    {
        return number_format(round((float) $x, 2), 2, '.', '');
    }

    /** Display in VND without decimals: 163,500 */
    public static function vnd(float|int|string $x): string
    {
        return number_format((float) $x, 0, '.', ',');
    }
}
