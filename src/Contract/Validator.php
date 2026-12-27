<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

/**
 * A validated identifier and its text.
 *
 * Every registered type is a `final readonly` value object. Its constructor checks
 * the whole number and throws {@see \Stdnum\InvalidNumberException} with a typed
 * {@see InvalidReason}. The concrete class defines `parse()`, `tryParse()`,
 * `isValid()` and `check()`, because their options differ between types. See
 * docs/reference/api.md#validation.
 *
 * {@see \Stdnum\Semantic\PersonalRequirements} also accepts a class of your own.
 * The registry, detection and the framework adapters accept only registered types.
 */
interface Validator
{
    /**
     * The validated number in its stored form.
     */
    public function value(): string;

    /**
     * The canonical representation: separators and surrounding whitespace
     * stripped. Identity for fixed-width numbers that carry no separators.
     */
    public function compact(): string;
}
