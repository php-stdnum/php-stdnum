<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

/**
 * Presentation capability: render the number for display.
 *
 * Distinct from {@see Validator::compact()} (canonicalization). Concrete types
 * add an optional, number-specific format enum argument (e.g. Raw / Masked /
 * Separated). Select the type’s masked format for display. Registered values
 * expose their canonical text through string conversion and JSON.
 */
interface Formattable
{
    public function format(): string;
}
