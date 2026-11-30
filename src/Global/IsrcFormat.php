<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum IsrcFormat
{
    case Raw;
    case Masked;
    case Separated;
}
