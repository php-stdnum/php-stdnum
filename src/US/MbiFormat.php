<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

enum MbiFormat
{
    case Raw;
    case Masked;
    case Separated;
}
