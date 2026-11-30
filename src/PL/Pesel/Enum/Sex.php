<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL\Pesel\Enum;

/**
 * The sex recorded in a PESEL, encoded in the parity of digit 10
 * (odd → male, even → female).
 */
enum Sex: string
{
    case Male = 'M';
    case Female = 'F';
}
