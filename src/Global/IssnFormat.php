<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum IssnFormat
{
    case Raw;
    case Masked;
    case Separated;
}
