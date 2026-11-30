<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

/**
 * Optional (Tier-1) marker capability: the number encodes recoverable
 * semantics (e.g. birth date, gender, region) exposed via getters.
 *
 * No methods are declared here: the accessor set and its return types vary per
 * number (`getBirthDate()`, `getGender()`, `getCounty()` / `getRegion()`,
 * `getAge()`, ...). Implement the getters that apply and advertise the
 * capability by implementing this interface.
 */
interface SemanticExtractor
{
}
