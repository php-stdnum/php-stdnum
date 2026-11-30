<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL\Pesel\Enum;

/**
 * Presentation formats for {@see \Stdnum\PL\Pesel\Pesel::format()}.
 *
 * `Raw` is the canonical 11-digit string; `Masked` hides the identifying middle
 * digits; `Separated` groups the fields as YY MM DD ZZZ X K.
 */
enum PeselFormat
{
    case Raw;
    case Masked;
    case Separated;
}
