<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum Iso6346Format
{
    case Raw;
    case Masked;
    case Separated;
}
