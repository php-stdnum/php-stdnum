<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH;

/** Raw canonical text, first/last-character masking, or 756.####.####.##. */
enum AhvFormat
{
    case Raw;
    case Masked;
    case Separated;
}
