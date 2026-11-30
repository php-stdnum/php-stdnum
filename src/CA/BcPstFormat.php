<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

enum BcPstFormat
{
    case Raw;
    case Masked;
    case Separated;
}
