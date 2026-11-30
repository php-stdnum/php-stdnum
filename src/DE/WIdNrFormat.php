<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DE;

enum WIdNrFormat
{
    case Raw;
    case Separated;
    case Masked;
}
