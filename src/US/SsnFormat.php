<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

/** Native presentation of {@see Ssn}; Masked hides every digit. */
enum SsnFormat
{
    case Raw;
    case Masked;
    case Separated;
}
