<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

/** Native presentation of {@see Itin}; Masked reveals only the two endpoints. */
enum ItinFormat
{
    case Raw;
    case Masked;
    case Separated;
}
