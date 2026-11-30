<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL\Internal;

use InvalidArgumentException;
use Stdnum\Algorithm\Weighted;

/** @internal GUS BIR isRegonValid: distinct entity/local-unit MOD11 controls. */
final class RegonChecksum
{
    private const array ENTITY_WEIGHTS = [8, 9, 2, 3, 4, 5, 6, 7];

    private const array LOCAL_UNIT_WEIGHTS = [2, 4, 8, 5, 0, 9, 7, 3, 6, 1, 2, 4, 8];

    /** The caller supplies an eight- or thirteen-digit body, without its control. */
    public static function digit(#[\SensitiveParameter] string $body): string
    {
        if ((strlen($body) !== 8 && strlen($body) !== 13) || ! ctype_digit($body)) {
            throw new InvalidArgumentException('REGON control requires an eight- or thirteen-digit ASCII body.');
        }
        $weights = strlen($body) === 8 ? self::ENTITY_WEIGHTS : self::LOCAL_UNIT_WEIGHTS;
        $remainder = Weighted::sum($body, $weights) % 11;

        return (string) ($remainder === 10 ? 0 : $remainder);
    }
}
