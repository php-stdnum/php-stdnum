<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

/** Native presentation of {@see Atin}; Masked hides every digit. */
enum AtinFormat
{
    case Raw;
    case Masked;
    case Separated;
}
