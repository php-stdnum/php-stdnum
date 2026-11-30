<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Postal;

enum PostalFormat
{
    case Raw;
    case Masked;
    case Separated;
}
