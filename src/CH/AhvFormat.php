<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH;

/** Raw canonical text, one asterisk per digit, or 756.####.####.##. */
enum AhvFormat
{
    case Raw;
    case Masked;
    case Separated;
}
