<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NL;

enum RsinFormat
{
    case Raw;
    case Separated;
    case Masked;
}
