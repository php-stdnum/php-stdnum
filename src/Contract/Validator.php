<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

/**
 * Core (Tier-0) capability of a validated standardized-number value object.
 *
 * Implementations are `final readonly` value objects whose mere existence
 * guarantees validity: the constructor validates end-to-end and throws
 * {@see \Stdnum\InvalidNumberException} (carrying a typed {@see InvalidReason})
 * on any failure. The static entry points `parse()`, `tryParse()`, `isValid()`
 * and check() follow docs/development/testing.md#generated-files-and-fixtures.
 * They are defined on each concrete type because
 * their option lists vary per number type.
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
