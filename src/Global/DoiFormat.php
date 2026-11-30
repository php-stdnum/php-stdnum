<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum DoiFormat
{
    case Raw;
    case Masked;
    case Uri;
}
