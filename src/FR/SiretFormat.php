<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR;

enum SiretFormat
{
    case Raw;
    case Masked;
    case Separated;
}
