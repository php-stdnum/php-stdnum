<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

/**
 * A bounded, human-readable stand-in for a value that may be hostile in size —
 * the one place the library truncates caller input: the `$value` an
 * `Invalid*Exception` carries.
 *
 * Exception messages omit input. For exceptions retaining the supplied value,
 * {@see label()} bounds the size of the separately accessible field.
 *
 * A value no longer than {@see InputBound::MAX_INPUT_LENGTH} — every value that
 * cleared the input bound, i.e. the ordinary short identifier — is returned
 * verbatim. Only an over-length value (which only reaches an exception through the
 * bound guard's own rejection, or a direct hostile call) is collapsed to its first
 * and last few bytes plus its length: `99999999…99999999 (len 10485760)`.
 *
 * @internal
 */
final class Redact
{
    /** Bytes kept from each end of an over-length value. */
    private const KEEP = 8;

    /**
     * A length-bounded label for a possibly-hostile value: verbatim when it is no
     * longer than the input bound, otherwise `<head>…<tail> (len N)`.
     */
    public static function label(#[\SensitiveParameter] string $value): string
    {
        $len = strlen($value);
        if ($len <= InputBound::MAX_INPUT_LENGTH) {
            return $value;
        }

        return substr($value, 0, self::KEEP).'…'.substr($value, -self::KEEP)." (len {$len})";
    }
}
