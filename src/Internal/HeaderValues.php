<?php

declare(strict_types=1);

namespace Aspose\Imaging\Foss\Internal;

/** @internal */
final class HeaderValues
{
    public static function positive(int|float $value): ?int
    {
        // On 32-bit PHP a difference of two coordinates can overflow into a float.
        return $value > 0 && $value <= 0x7fffffff ? (int) $value : null;
    }
}
