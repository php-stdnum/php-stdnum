<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

/**
 * Bound the original scalar input before normalization, detection or diagnostic allocation.
 * A refusal reports the byte budget without drawing a conclusion about the identifier.
 *
 * The bound is expressed in bytes (`strlen`), including for Unicode DOI inputs.
 * DOI has no standard length limit: this resource refusal deliberately limits
 * the library's inspected subset and makes no claim of DOI invalidity. URI
 * expansion can exceed the input bound even when the canonical name fits.
 *
 * @internal
 */
final class InputBound
{
    /**
     * The longest caller input any public entry point will inspect before
     * rejecting it on length alone. Shared verbatim with
     * {@see \Stdnum\Detection\Detector} so detection and validation bound identically.
     */
    public const MAX_INPUT_LENGTH = 128;

    /**
     * Whether the original input exceeds the implementation's byte budget — the
     * O(1) guard every entry point runs before allocating a derived copy.
     */
    public static function exceeds(#[\SensitiveParameter] string $value): bool
    {
        return strlen($value) > self::MAX_INPUT_LENGTH;
    }
}
