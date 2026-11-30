<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

/** Native presentation of {@see Ssn}; Masked reveals only the two endpoints. */
enum SsnFormat
{
    case Raw;
    case Masked;
    case Separated;
}
