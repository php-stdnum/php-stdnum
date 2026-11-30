<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Postal\Internal;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;
use Stdnum\Postal\PostalFormat;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;

/** @internal Numeric postal profiles share byte guards and fixed-position punctuation. */
final class NumericPostalCode
{
    /**
     * @param  class-string<InvalidNumberException>  $exception
     */
    public static function digits(
        #[\SensitiveParameter] string $value,
        int $width,
        string $exception,
        ?int $split = null,
        string $separator = '-',
    ): string {
        if (InputBound::exceeds($value)) {
            throw $exception::inputTooLarge($value);
        }
        $digits = $value;
        if ($split !== null && strlen($value) === $width + 1 && $value[$split] === $separator) {
            $digits = substr($value, 0, $split).substr($value, $split + 1);
        }
        if (preg_match('/\A[0-9]+\z/D', $digits) !== 1) {
            throw new $exception($value, GenericInvalidReason::InvalidFormat, 'Postal code requires ASCII digits in its compact or official presentation.');
        }
        if (strlen($digits) !== $width) {
            throw new $exception($value, GenericInvalidReason::InvalidLength, sprintf('Postal code requires exactly %d digits.', $width));
        }

        return $digits;
    }

    public static function format(
        #[\SensitiveParameter] string $value,
        PostalFormat $format,
        ?int $split = null,
        string $separator = '-',
    ): string {
        return match ($format) {
            PostalFormat::Raw => $value,
            PostalFormat::Masked => Mask::window($value),
            PostalFormat::Separated => $split === null ? $value : substr($value, 0, $split).$separator.substr($value, $split),
        };
    }
}
