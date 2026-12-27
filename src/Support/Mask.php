<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

/**
 * Mask a selected window without changing the length of the value. Fully mask
 * short values when the requested visible portion would disclose every character.
 *
 * @internal
 */
final class Mask
{
    /** The character every masked position becomes. */
    public const MASK_CHARACTER = '*';

    /**
     * Mask `$length` characters of `$value` starting at `$offset`, revealing the
     * rest, and return a string of the SAME LENGTH as the input.
     *
     * Keeping the same length lets formatters reinsert separators at fixed offsets.
     *
     * **The invariant, and the whole point of this class:** if the requested window
     * would leave no character masked — because the value is shorter than the
     * reveal, or the caller computed a non-positive width — the value is masked
     * **entirely**. Returning the input, or most of it, under the name "Masked" is
     * not an option this primitive offers (docs/development/architecture.md#privacy-and-disclosure).
     *
     * @param int  $offset first character to mask (clamped to the value)
     * @param ?int $length how many to mask; null masks to the end of the value
     */
    public static function window(#[\SensitiveParameter] string $value, int $offset = 0, ?int $length = null): string
    {
        $size = strlen($value);
        $offset = max(0, min($offset, $size));
        $length = $length ?? ($size - $offset);
        $length = max(0, min($length, $size - $offset));

        if ($length < 1) {
            // Nothing would be masked. That is the degenerate case: redact the
            // whole value rather than hand back the input under a masking name.
            return str_repeat(self::MASK_CHARACTER, $size);
        }

        return substr($value, 0, $offset)
            .str_repeat(self::MASK_CHARACTER, $length)
            .substr($value, $offset + $length);
    }

    /**
     * Reveal the last `$trailing` characters and mask everything before them.
     *
     * For a type whose canonical value varies in width, such as {@see \Stdnum\LT\Vat}
     * or a payment card number. A value that is not longer than `$trailing` is masked
     * entirely.
     */
    public static function revealTrailing(#[\SensitiveParameter] string $value, int $trailing): string
    {
        return self::window($value, 0, strlen($value) - max(0, $trailing));
    }
}
